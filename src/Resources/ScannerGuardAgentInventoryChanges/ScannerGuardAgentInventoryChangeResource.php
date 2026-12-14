<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentInventoryChanges;

use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use JeffersonGoncalves\Filament\ScannerGuard\Concerns\HasPluginNavigationGroup;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentInventoryChanges\Pages\ListScannerGuardAgentInventoryChanges;
use JeffersonGoncalves\Filament\ScannerGuard\ScannerGuardPlugin;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgentInventoryChange;

/**
 * Read-only audit trail (core 2.23+): each service, site and alias of a server
 * that showed up, changed or went away. Nothing to edit or delete.
 */
class ScannerGuardAgentInventoryChangeResource extends Resource
{
    use HasPluginNavigationGroup;

    protected static ?string $model = ScannerGuardAgentInventoryChange::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    public static function canAccess(): bool
    {
        return ScannerGuardPlugin::logsInventoryChanges() && parent::canAccess();
    }

    public static function getCreateAuthorizationResponse(): Response
    {
        return Response::deny();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('agent:id,source'))
            ->columns([
                TextColumn::make('changed_at')
                    ->label(__('filament-scanner-guard::default.inventory_changes.changed_at'))->translateLabel(false)
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable(),
                TextColumn::make('agent.source')
                    ->label(__('filament-scanner-guard::default.inventory_changes.server'))->translateLabel(false)
                    ->searchable(),
                TextColumn::make('kind')
                    ->label(__('filament-scanner-guard::default.inventory_changes.kind'))->translateLabel(false)
                    ->formatStateUsing(fn (string $state): string => __("filament-scanner-guard::default.inventory_changes.kinds.{$state}"))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('name')
                    ->label(__('filament-scanner-guard::default.inventory_changes.name'))->translateLabel(false)
                    ->fontFamily('mono')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('change')
                    ->label(__('filament-scanner-guard::default.inventory_changes.change'))->translateLabel(false)
                    ->state(fn (ScannerGuardAgentInventoryChange $record): string => static::change($record))
                    ->formatStateUsing(fn (string $state): string => __("filament-scanner-guard::default.inventory_changes.changes.{$state}"))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'added' => 'success',
                        'removed' => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('old_value')
                    ->label(__('filament-scanner-guard::default.inventory_changes.old_value'))->translateLabel(false)
                    ->fontFamily('mono')
                    ->placeholder('—'),
                TextColumn::make('new_value')
                    ->label(__('filament-scanner-guard::default.inventory_changes.new_value'))->translateLabel(false)
                    ->fontFamily('mono')
                    ->placeholder('—'),
            ])
            ->defaultSort('changed_at', 'desc')
            ->filters([
                SelectFilter::make('agent')
                    ->label(__('filament-scanner-guard::default.inventory_changes.server'))->translateLabel(false)->modifyFormFieldUsing(ScannerGuardPlugin::translatedOnce(...))
                    ->relationship('agent', 'source')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('kind')
                    ->label(__('filament-scanner-guard::default.inventory_changes.kind'))->translateLabel(false)->modifyFormFieldUsing(ScannerGuardPlugin::translatedOnce(...))
                    // The container kind comes with core 2.24+.
                    ->options(fn (): array => collect([ScannerGuardAgentInventoryChange::SERVICE, ScannerGuardAgentInventoryChange::SITE, ScannerGuardAgentInventoryChange::ALIAS, ...(defined(ScannerGuardAgentInventoryChange::class.'::CONTAINER') ? ['container'] : [])])
                        ->mapWithKeys(fn (string $kind): array => [$kind => __("filament-scanner-guard::default.inventory_changes.kinds.{$kind}")])
                        ->all()),
            ]);
    }

    /** added (it wasn't there), removed (it's gone) or changed. */
    public static function change(ScannerGuardAgentInventoryChange $record): string
    {
        return match (true) {
            $record->old_value === null => 'added',
            $record->new_value === null => 'removed',
            default => 'changed',
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScannerGuardAgentInventoryChanges::route('/'),
        ];
    }

    public static function getModelLabel(): string
    {
        return __('filament-scanner-guard::default.inventory_changes.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('filament-scanner-guard::default.inventory_changes.plural_label');
    }
}
