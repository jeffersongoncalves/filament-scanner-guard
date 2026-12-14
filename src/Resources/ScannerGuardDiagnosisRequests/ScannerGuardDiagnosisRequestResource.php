<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardDiagnosisRequests;

use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use JeffersonGoncalves\Filament\ScannerGuard\Concerns\HasPluginNavigationGroup;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentDiagnoses\ScannerGuardAgentDiagnosisResource as Diagnoses;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardDiagnosisRequests\Pages\ListScannerGuardDiagnosisRequests;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardDiagnosisRequests\Pages\ViewScannerGuardDiagnosisRequest;
use JeffersonGoncalves\Filament\ScannerGuard\ScannerGuardPlugin;
use JeffersonGoncalves\Filament\ScannerGuard\Schemas\NetworkSection;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgentDiagnosis;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardDiagnosisRequest;

/**
 * Diagnoses of an IP, one row per request (core 2.11+): who asked, and what
 * each server answered. Replaces the per-server list once the core has it.
 */
class ScannerGuardDiagnosisRequestResource extends Resource
{
    use HasPluginNavigationGroup;

    protected static ?string $model = ScannerGuardDiagnosisRequest::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    public static function canAccess(): bool
    {
        return ScannerGuardPlugin::groupsDiagnoses() && parent::canAccess();
    }

    public static function getCreateAuthorizationResponse(): Response
    {
        return Response::deny();
    }

    public static function infolist(Schema $schema): Schema
    {
        $record = $schema->getRecord();
        // Reloaded on every render: the page polls while servers have yet to answer.
        $diagnoses = $record instanceof ScannerGuardDiagnosisRequest ? $record->load('diagnoses')->diagnoses->sortBy('source') : collect();

        return $schema
            ->components([
                Section::make()
                    ->schema([
                        TextEntry::make('ip')
                            ->label(__('filament-scanner-guard::default.diagnoses.ip'))->translateLabel(false)
                            ->getStateUsing(fn (ScannerGuardDiagnosisRequest $record): ?string => static::ip($record))
                            ->placeholder('—'),
                        TextEntry::make('requested_by')
                            ->label(__('filament-scanner-guard::default.diagnoses.requested_by'))->translateLabel(false)
                            ->placeholder('—'),
                        TextEntry::make('created_at')
                            ->label(__('filament-scanner-guard::default.diagnoses.requested_at'))->translateLabel(false)
                            ->dateTime(),
                        TextEntry::make('blocked_on')
                            ->label(__('filament-scanner-guard::default.diagnoses.blocked_on'))->translateLabel(false)
                            ->getStateUsing(fn (ScannerGuardDiagnosisRequest $record): array => static::blockedOn($record))
                            ->badge()
                            ->color('danger')
                            ->placeholder('—'),
                    ])
                    ->columns(4),
                NetworkSection::make(fn (ScannerGuardDiagnosisRequest $record): ?string => static::ip($record)),
                // One collapsed section per server, its status and verdict in the header:
                // the whole request reads at a glance, a report opens on demand.
                ...$diagnoses->map(fn (ScannerGuardAgentDiagnosis $diagnosis): Section => Section::make($diagnosis->source)
                    ->description(Diagnoses::statusLabel($diagnosis->status()).(($verdict = Diagnoses::verdict($diagnosis)) !== null ? ' · '.$verdict : ''))
                    ->icon(str_starts_with((string) Diagnoses::verdict($diagnosis), 'BLOCKED') ? Heroicon::OutlinedNoSymbol : Heroicon::OutlinedServer)
                    ->iconColor(str_starts_with((string) Diagnoses::verdict($diagnosis), 'BLOCKED') ? 'danger' : 'gray')
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        // Quotes log lines an attacker may control: escaped before going in the <pre>.
                        TextEntry::make('report_'.$diagnosis->getKey())
                            ->hiddenLabel()
                            ->state(fn (): ?HtmlString => ($report = Diagnoses::decrypted($diagnosis, 'report')) === null
                                ? null
                                : new HtmlString('<pre class="text-xs whitespace-pre-wrap" style="font-family: ui-monospace, monospace">'.e($report).'</pre>'))
                            ->placeholder(__('filament-scanner-guard::default.diagnoses.statuses.'.$diagnosis->status())),
                    ]))
                    ->values()
                    ->all(),
            ])
            ->columns(1);
    }

    public static function table(Table $table): Table
    {
        return ScannerGuardPlugin::get()->applyRecordActions($table, [
            ViewAction::make(),
            DeleteAction::make(),
        ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('diagnoses'))
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('filament-scanner-guard::default.diagnoses.requested_at'))->translateLabel(false)
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable(),
                TextColumn::make('ip')
                    ->label(__('filament-scanner-guard::default.diagnoses.ip'))->translateLabel(false)
                    ->state(fn (ScannerGuardDiagnosisRequest $record): ?string => static::ip($record))
                    ->placeholder('—'),
                TextColumn::make('requested_by')
                    ->label(__('filament-scanner-guard::default.diagnoses.requested_by'))->translateLabel(false)
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label(__('filament-scanner-guard::default.diagnoses.status'))->translateLabel(false)
                    ->state(fn (ScannerGuardDiagnosisRequest $record): string => $record->diagnoses->filter(fn (ScannerGuardAgentDiagnosis $d): bool => $d->status() === 'done')->count().'/'.$record->diagnoses->count())
                    ->badge()
                    ->color(fn (ScannerGuardDiagnosisRequest $record): string => $record->diagnoses->every(fn (ScannerGuardAgentDiagnosis $d): bool => in_array($d->status(), ['done', 'expired'], true)) ? 'success' : 'warning'),
                TextColumn::make('blocked_on')
                    ->label(__('filament-scanner-guard::default.diagnoses.blocked_on'))->translateLabel(false)
                    ->state(fn (ScannerGuardDiagnosisRequest $record): array => static::blockedOn($record))
                    ->badge()
                    ->color('danger')
                    ->placeholder('—'),
                TextColumn::make('capture')
                    ->label(__('filament-scanner-guard::default.diagnoses.capture'))->translateLabel(false)
                    ->suffix('s')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            // ponytail: agents answer within a pull (about a minute); 10s shows it soon enough.
            ->poll('10s')
            ->filters([
                SelectFilter::make('source')
                    ->label(__('filament-scanner-guard::default.diagnoses.source'))->translateLabel(false)->modifyFormFieldUsing(ScannerGuardPlugin::translatedOnce(...))
                    ->options(fn (): array => ScannerGuardAgentDiagnosis::query()->distinct()->orderBy('source')->pluck('source', 'source')->all())
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null)
                        ? $query
                        : $query->whereHas('diagnoses', fn (Builder $q): Builder => $q->where('source', $data['value']))),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ]);
    }

    /**
     * The servers whose verdict says something there blocks the IP.
     *
     * @return list<string>
     */
    public static function blockedOn(ScannerGuardDiagnosisRequest $record): array
    {
        return $record->diagnoses
            ->filter(fn (ScannerGuardAgentDiagnosis $d): bool => str_starts_with((string) Diagnoses::verdict($d), 'BLOCKED'))
            ->pluck('source')
            ->sort()
            ->values()
            ->all();
    }

    /** Null when encrypted with a key this app no longer has (APP_KEY rotated). */
    public static function ip(ScannerGuardDiagnosisRequest $record): ?string
    {
        try {
            return $record->getAttribute('ip');
        } catch (DecryptException) {
            return null;
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScannerGuardDiagnosisRequests::route('/'),
            'view' => ViewScannerGuardDiagnosisRequest::route('/{record}'),
        ];
    }

    public static function getModelLabel(): string
    {
        return __('filament-scanner-guard::default.diagnoses.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('filament-scanner-guard::default.diagnoses.plural_label');
    }
}
