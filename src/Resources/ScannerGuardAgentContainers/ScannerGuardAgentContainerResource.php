<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentContainers;

use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use JeffersonGoncalves\Filament\ScannerGuard\Concerns\HasPluginNavigationGroup;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentContainers\Pages\ListScannerGuardAgentContainers;
use JeffersonGoncalves\Filament\ScannerGuard\ScannerGuardPlugin;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgentContainer;

/**
 * Read-only (core 2.24+, agent 2.23.0+): every Docker container of the fleet,
 * running or not, with its image and version, from each server's latest
 * snapshot. Nothing to edit or delete.
 */
class ScannerGuardAgentContainerResource extends Resource
{
    use HasPluginNavigationGroup;

    protected static ?string $model = ScannerGuardAgentContainer::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    public static function canAccess(): bool
    {
        return ScannerGuardPlugin::storesContainers() && parent::canAccess();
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
                TextColumn::make('agent.source')
                    ->label(__('filament-scanner-guard::default.containers.server'))->translateLabel(false)
                    ->badge()
                    ->color('info')
                    ->searchable(),
                TextColumn::make('name')
                    ->label(__('filament-scanner-guard::default.containers.name'))->translateLabel(false)
                    ->fontFamily('mono')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('image')
                    ->label(__('filament-scanner-guard::default.containers.image'))->translateLabel(false)
                    ->fontFamily('mono')
                    ->searchable()
                    ->sortable()
                    ->placeholder('—'),
                TextColumn::make('version')
                    ->label(__('filament-scanner-guard::default.containers.version'))->translateLabel(false)
                    ->fontFamily('mono')
                    ->badge()
                    ->color('gray')
                    ->placeholder('—'),
                TextColumn::make('state')
                    ->label(__('filament-scanner-guard::default.containers.state'))->translateLabel(false)
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'running' => 'success',
                        'restarting', 'paused' => 'warning',
                        default => 'danger',
                    })
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label(__('filament-scanner-guard::default.containers.status'))->translateLabel(false)
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('ports')
                    ->label(__('filament-scanner-guard::default.containers.ports'))->translateLabel(false)
                    ->fontFamily('mono')
                    ->wrap()
                    // A port docker publishes on 0.0.0.0 / [::] skips ufw: worth a look.
                    ->color(fn (ScannerGuardAgentContainer $record): ?string => $record->publishesOnEveryAddress() ? 'danger' : null)
                    ->tooltip(fn (ScannerGuardAgentContainer $record): ?string => $record->publishesOnEveryAddress() ? __('filament-scanner-guard::default.containers.public_ports') : null)
                    ->placeholder('—'),
                TextColumn::make('project')
                    ->label(__('filament-scanner-guard::default.containers.project'))->translateLabel(false)
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('agent')
                    ->label(__('filament-scanner-guard::default.containers.server'))->translateLabel(false)->modifyFormFieldUsing(ScannerGuardPlugin::translatedOnce(...))
                    ->relationship('agent', 'source')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('state')
                    ->label(__('filament-scanner-guard::default.containers.state'))->translateLabel(false)->modifyFormFieldUsing(ScannerGuardPlugin::translatedOnce(...))
                    ->options(fn (): array => ScannerGuardAgentContainer::query()->whereNotNull('state')->distinct()->orderBy('state')->pluck('state', 'state')->all()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScannerGuardAgentContainers::route('/'),
        ];
    }

    public static function getModelLabel(): string
    {
        return __('filament-scanner-guard::default.containers.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('filament-scanner-guard::default.containers.plural_label');
    }
}
