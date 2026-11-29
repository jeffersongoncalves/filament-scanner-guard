<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardFindingMutes;

use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use JeffersonGoncalves\Filament\ScannerGuard\Concerns\HasPluginNavigationGroup;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardFindingMutes\Pages\ManageScannerGuardFindingMutes;
use JeffersonGoncalves\Filament\ScannerGuard\ScannerGuardPlugin;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgent;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgentFinding;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardFindingMute;

/**
 * Findings someone decided to live with (core 2.17+): for one server or all,
 * with why, who and until when. They leave on the server's next snapshot, and
 * come back, as news, once the mute expires.
 */
class ScannerGuardFindingMuteResource extends Resource
{
    use HasPluginNavigationGroup;

    protected static ?string $model = ScannerGuardFindingMute::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBellSlash;

    protected static ?string $recordTitleAttribute = 'pattern';

    public static function canAccess(): bool
    {
        return ScannerGuardPlugin::mutesFindings() && parent::canAccess();
    }

    /**
     * The form, also used by the fleet map's mute action.
     *
     * @return list<Field>
     */
    public static function fields(): array
    {
        return [
            Select::make('source')
                ->label(__('filament-scanner-guard::default.finding_mutes.source'))->translateLabel(false)
                ->options(fn (): array => static::sources())
                ->default(ScannerGuardFindingMute::EVERY_SERVER)
                ->required(),
            TextInput::make('pattern')
                ->label(__('filament-scanner-guard::default.finding_mutes.pattern'))->translateLabel(false)
                ->helperText(__('filament-scanner-guard::default.finding_mutes.help.pattern'))
                ->datalist(fn (): array => ScannerGuardAgentFinding::query()->distinct()->orderBy('key')->limit(500)->pluck('key')->all())
                ->required()
                ->maxLength(255)
                ->dehydrateStateUsing(fn (?string $state): string => trim((string) $state)),
            Textarea::make('reason')
                ->label(__('filament-scanner-guard::default.finding_mutes.reason'))->translateLabel(false)
                ->required()
                ->maxLength(1000)
                ->rows(2),
            DateTimePicker::make('expires_at')
                ->label(__('filament-scanner-guard::default.finding_mutes.expires_at'))->translateLabel(false)
                ->helperText(__('filament-scanner-guard::default.finding_mutes.help.expires_at'))
                ->default(fn () => now()->addDays(90))
                ->after('now'),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::fields())->columns(1);
    }

    public static function table(Table $table): Table
    {
        return ScannerGuardPlugin::get()->applyRecordActions($table, [
            EditAction::make()->after(fn (ScannerGuardFindingMute $record) => static::applyNow($record)),
            DeleteAction::make(),
        ])
            ->columns([
                TextColumn::make('source')
                    ->label(__('filament-scanner-guard::default.finding_mutes.source'))->translateLabel(false)
                    ->formatStateUsing(fn (string $state): string => $state === ScannerGuardFindingMute::EVERY_SERVER ? __('filament-scanner-guard::default.finding_mutes.every_server') : $state)
                    ->badge()
                    ->color('info')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('pattern')
                    ->label(__('filament-scanner-guard::default.finding_mutes.pattern'))->translateLabel(false)
                    ->fontFamily('mono')
                    ->searchable(),
                TextColumn::make('reason')
                    ->label(__('filament-scanner-guard::default.finding_mutes.reason'))->translateLabel(false)
                    ->limit(80)
                    ->tooltip(fn (ScannerGuardFindingMute $record): ?string => $record->reason)
                    ->placeholder('—'),
                TextColumn::make('muted_by')
                    ->label(__('filament-scanner-guard::default.finding_mutes.muted_by'))->translateLabel(false)
                    ->placeholder('—'),
                TextColumn::make('expires_at')
                    ->label(__('filament-scanner-guard::default.finding_mutes.expires_at'))->translateLabel(false)
                    ->since()
                    ->dateTimeTooltip()
                    ->color(fn (ScannerGuardFindingMute $record): ?string => $record->isActive() ? null : 'danger')
                    ->placeholder(__('filament-scanner-guard::default.finding_mutes.forever'))
                    ->sortable(),
            ])
            ->defaultSort('expires_at')
            ->filters([
                TernaryFilter::make('active')
                    ->label(__('filament-scanner-guard::default.finding_mutes.active'))->translateLabel(false)->modifyFormFieldUsing(ScannerGuardPlugin::translatedOnce(...))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->scopes('active'),
                        false: fn (Builder $query): Builder => $query->where('expires_at', '<=', now()),
                    ),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ]);
    }

    /**
     * Every server, by source, after "every server".
     *
     * @return array<string, string>
     */
    public static function sources(): array
    {
        $sources = ScannerGuardAgent::query()->orderBy('source')->pluck('source')->all();

        return [ScannerGuardFindingMute::EVERY_SERVER => __('filament-scanner-guard::default.finding_mutes.every_server')]
            + array_combine($sources, $sources);
    }

    /**
     * Takes the findings it mutes off the panel now, not on the servers' next
     * snapshot (which also closes them in the history).
     */
    public static function applyNow(ScannerGuardFindingMute $mute): void
    {
        if (! $mute->isActive()) {
            return;
        }

        ScannerGuardAgentFinding::query()
            ->when($mute->source !== ScannerGuardFindingMute::EVERY_SERVER, fn (Builder $q) => $q->whereHas('agent', fn (Builder $a) => $a->where('source', $mute->source)))
            ->get(['id', 'key'])
            ->filter(fn (ScannerGuardAgentFinding $f): bool => Str::is($mute->pattern, $f->key))
            ->chunk(500)
            ->each(fn ($chunk) => ScannerGuardAgentFinding::query()->whereKey($chunk->modelKeys())->delete());
    }

    /**
     * Who muted it: the signed-in user's name, as the panel shows it.
     */
    public static function mutedBy(): ?string
    {
        $user = Filament::auth()->user();

        return $user === null ? null : Filament::getUserName($user);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageScannerGuardFindingMutes::route('/'),
        ];
    }

    public static function getModelLabel(): string
    {
        return __('filament-scanner-guard::default.finding_mutes.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('filament-scanner-guard::default.finding_mutes.plural_label');
    }
}
