<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgents;

use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use JeffersonGoncalves\Filament\ScannerGuard\Actions\UpdateAgentsAction;
use JeffersonGoncalves\Filament\ScannerGuard\Concerns\HasPluginNavigationGroup;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgents\Pages\ListScannerGuardAgents;
use JeffersonGoncalves\Filament\ScannerGuard\ScannerGuardPlugin;
use JeffersonGoncalves\ScannerGuard\Jobs\NormalizeAgentSnapshot;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgent;
use JeffersonGoncalves\ScannerGuard\ScannerGuard;

/**
 * Read-only: rows are written by the agents' heartbeats (core 2.1+). Delete
 * forgets a decommissioned agent; a live one comes back on its next heartbeat.
 */
class ScannerGuardAgentResource extends Resource
{
    use HasPluginNavigationGroup;

    protected static ?string $model = ScannerGuardAgent::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedServerStack;

    protected static ?string $recordTitleAttribute = 'source';

    public static function canAccess(): bool
    {
        return ScannerGuardPlugin::receivesHeartbeats() && parent::canAccess();
    }

    public static function getCreateAuthorizationResponse(): Response
    {
        return Response::deny();
    }

    public static function table(Table $table): Table
    {
        $labels = ScannerGuardPlugin::labelsAgents();

        return ScannerGuardPlugin::get()->applyRecordActions($table, [
            // Core 2.13+ with its add_labels migration.
            Action::make('labels')
                ->label(__('filament-scanner-guard::default.agent_labels.edit'))->translateLabel(false)
                ->icon(Heroicon::OutlinedTag)
                ->color('gray')
                ->visible($labels)
                // The resource's update permission (an app policy, if any), like any record edit.
                ->authorize(fn (ScannerGuardAgent $record): bool => static::canEdit($record))
                ->fillForm(fn (ScannerGuardAgent $record): array => ['group' => $record->group, 'tags' => $record->tags ?? []])
                ->schema([
                    TextInput::make('group')
                        ->label(__('filament-scanner-guard::default.agent_labels.group'))->translateLabel(false)
                        ->maxLength(100)
                        ->datalist(fn (): array => static::groups()),
                    TagsInput::make('tags')
                        ->label(__('filament-scanner-guard::default.agent_labels.tags'))->translateLabel(false)
                        ->suggestions(fn (): array => ScannerGuardAgent::allTags()),
                ])
                ->action(fn (ScannerGuardAgent $record, array $data) => $record->update(['group' => $data['group'] ?? null, 'tags' => $data['tags'] ?? []]))
                ->successNotificationTitle(__('filament-scanner-guard::default.agent_labels.saved')),
            // Core 2.17+ with its create_finding_tables migration: every public IP it answers on,
            // over inventory.public_ips. Empty: back to the config, or where its requests come from.
            Action::make('public_ips')
                ->label(__('filament-scanner-guard::default.agent_labels.edit_public_ips'))->translateLabel(false)
                ->icon(Heroicon::OutlinedGlobeAlt)
                ->color('gray')
                ->visible(fn (): bool => ScannerGuardPlugin::setsPublicIps())
                ->authorize(fn (ScannerGuardAgent $record): bool => static::canEdit($record))
                ->fillForm(fn (ScannerGuardAgent $record): array => ['public_ips' => $record->public_ips ?? []])
                ->schema([
                    TagsInput::make('public_ips')
                        ->label(__('filament-scanner-guard::default.agent_labels.public_ip'))->translateLabel(false)
                        ->helperText(__('filament-scanner-guard::default.agent_labels.help_public_ips'))
                        ->placeholder('203.0.113.10')
                        ->nestedRecursiveRules(['ip']),
                ])
                ->action(function (ScannerGuardAgent $record, array $data): void {
                    $ips = app(ScannerGuard::class)->validIps($data['public_ips'] ?? []);
                    $record->update(['public_ips' => $ips ?: null]);
                    // The map points dependencies at the new IPs now, not on the next snapshot.
                    NormalizeAgentSnapshot::resolveTargets();
                })
                ->successNotificationTitle(__('filament-scanner-guard::default.agent_labels.saved')),
            DeleteAction::make(),
        ])
            ->groups($labels ? [
                Group::make('group')
                    ->label(__('filament-scanner-guard::default.agent_labels.group')) // a Group never translates its label
                    ->getTitleFromRecordUsing(fn (ScannerGuardAgent $record): string => $record->group ?? __('filament-scanner-guard::default.agent_labels.no_group')),
            ] : []) // offered, not applied: the list starts ungrouped
            // Filament's "Group" button label is already translated too.
            ->groupRecordsTriggerAction(fn (Action $action): Action => $action->translateLabel(false))
            ->columns([
                TextColumn::make('source')
                    ->label(__('filament-scanner-guard::default.agents.source'))->translateLabel(false)
                    ->badge()
                    ->color('info')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('tags')
                    ->label(__('filament-scanner-guard::default.agent_labels.tags'))->translateLabel(false)
                    ->visible($labels)
                    ->badge()
                    ->color('gray')
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label(__('filament-scanner-guard::default.agents.status'))->translateLabel(false)
                    ->state(fn (ScannerGuardAgent $record): bool => $record->isOnline())
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => __('filament-scanner-guard::default.agents.'.($state ? 'online' : 'offline')))
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger'),
                TextColumn::make('version')
                    ->label(__('filament-scanner-guard::default.agents.version'))->translateLabel(false)
                    ->fontFamily('mono')
                    ->placeholder('—'),
                // Core 2.13+ with its add_update migration: where an update asked of the agent stands.
                TextColumn::make('update')
                    ->label(__('filament-scanner-guard::default.agent_update.column'))->translateLabel(false)
                    ->visible(fn (): bool => ScannerGuardPlugin::updatesAgents())
                    ->state(fn (ScannerGuardAgent $record): ?string => match (true) {
                        filled($record->update_error) => __('filament-scanner-guard::default.agent_update.failed'),
                        $record->isUpdatePending() => '→ '.$record->update_to,
                        default => null,
                    })
                    ->badge()
                    ->color(fn (ScannerGuardAgent $record): string => filled($record->update_error) ? 'danger' : 'warning')
                    ->tooltip(fn (ScannerGuardAgent $record): ?string => $record->update_error)
                    ->placeholder('—'),
                // Agent 2.9.0+ with the add_host migration of the core; empty before.
                TextColumn::make('os')
                    ->label(__('filament-scanner-guard::default.agents.os'))->translateLabel(false)
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('addresses')
                    ->label(__('filament-scanner-guard::default.agents.addresses'))->translateLabel(false)
                    ->fontFamily('mono')
                    ->listWithLineBreaks()
                    ->placeholder('—')
                    ->toggleable(),
                // Core 2.13+ with its add_public_ip migration: where it answers. Core 2.16+ lists
                // every one set in inventory.public_ips (a server can answer on several).
                TextColumn::make('public_ip')
                    ->label(__('filament-scanner-guard::default.agent_labels.public_ip'))->translateLabel(false)
                    ->visible(fn (): bool => ScannerGuardPlugin::storesAgentPublicIp())
                    ->state(fn (ScannerGuardAgent $record): array => ScannerGuardPlugin::publicIps($record))
                    ->fontFamily('mono')
                    ->listWithLineBreaks()
                    ->copyable()
                    ->placeholder('—')
                    ->toggleable(),
                // Core 2.15+ with its add_egress_ip migration: where its requests come from (the NAT it leaves through).
                TextColumn::make('egress_ip')
                    ->label(__('filament-scanner-guard::default.agent_labels.egress_ip'))->translateLabel(false)
                    ->visible(fn (): bool => ScannerGuardPlugin::storesAgentEgressIp())
                    ->fontFamily('mono')
                    ->copyable()
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('rules')
                    ->label(__('filament-scanner-guard::default.agents.rules'))->translateLabel(false)
                    ->badge()
                    ->color('gray')
                    ->placeholder('—'),
                TextColumn::make('active_bans')
                    ->label(__('filament-scanner-guard::default.agents.active_bans'))->translateLabel(false)
                    ->numeric()
                    ->sortable(),
                TextColumn::make('started_at')
                    ->label(__('filament-scanner-guard::default.agents.started_at'))->translateLabel(false)
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable()
                    ->placeholder('—'),
                TextColumn::make('last_seen_at')
                    ->label(__('filament-scanner-guard::default.agents.last_seen_at'))->translateLabel(false)
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable(),
            ])
            ->defaultSort('last_seen_at', 'desc')
            // ponytail: heartbeats land every few seconds; 30s keeps the status fresh without hammering the DB.
            ->poll('30s')
            ->filters([
                TernaryFilter::make('status')
                    ->label(__('filament-scanner-guard::default.agents.status'))->translateLabel(false)->modifyFormFieldUsing(ScannerGuardPlugin::translatedOnce(...))
                    ->trueLabel(__('filament-scanner-guard::default.agents.online'))
                    ->falseLabel(__('filament-scanner-guard::default.agents.offline'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->scopes('online'),
                        false: fn (Builder $query): Builder => $query->scopes('offline'),
                    ),
                ...($labels ? [
                    SelectFilter::make('group')
                        ->label(__('filament-scanner-guard::default.agent_labels.group'))->translateLabel(false)->modifyFormFieldUsing(ScannerGuardPlugin::translatedOnce(...))
                        ->options(fn (): array => array_combine(static::groups(), static::groups()) ?: []),
                    SelectFilter::make('tag')
                        ->label(__('filament-scanner-guard::default.agent_labels.tags'))->translateLabel(false)->modifyFormFieldUsing(ScannerGuardPlugin::translatedOnce(...))
                        ->options(fn (): array => array_combine(ScannerGuardAgent::allTags(), ScannerGuardAgent::allTags()) ?: [])
                        ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null) ? $query : $query->scopes(['withTag' => [(string) $data['value']]])),
                ] : []),
            ])
            ->toolbarActions([
                // The same group and tags for every selected agent (core 2.13+ labels).
                BulkAction::make('labels')
                    ->label(__('filament-scanner-guard::default.agent_labels.edit'))->translateLabel(false)
                    ->icon(Heroicon::OutlinedTag)
                    ->color('gray')
                    ->visible($labels)
                    ->schema([
                        TextInput::make('group')
                            ->label(__('filament-scanner-guard::default.agent_labels.group'))->translateLabel(false)
                            ->helperText(__('filament-scanner-guard::default.agent_labels.keep_group'))
                            ->maxLength(100)
                            ->datalist(fn (): array => static::groups()),
                        Toggle::make('clear_group')
                            ->label(__('filament-scanner-guard::default.agent_labels.clear_group'))->translateLabel(false),
                        TagsInput::make('add_tags')
                            ->label(__('filament-scanner-guard::default.agent_labels.add_tags'))->translateLabel(false)
                            ->suggestions(fn (): array => ScannerGuardAgent::allTags()),
                        TagsInput::make('remove_tags')
                            ->label(__('filament-scanner-guard::default.agent_labels.remove_tags'))->translateLabel(false)
                            ->suggestions(fn (): array => ScannerGuardAgent::allTags()),
                    ])
                    ->action(function (Collection $records, array $data): void {
                        $count = 0;
                        foreach ($records as $record) {
                            if ($record instanceof ScannerGuardAgent && static::canEdit($record)) {
                                static::applyLabels($record, $data);
                                $count++;
                            }
                        }

                        Notification::make()
                            ->title(trans_choice('filament-scanner-guard::default.agent_labels.bulk_saved', $count, ['count' => $count]))
                            ->success()
                            ->send();
                    })
                    ->deselectRecordsAfterCompletion(),
                // Only the selected agents (core 2.13+ updates).
                BulkAction::make('updateSelected')
                    ->label(__('filament-scanner-guard::default.agent_update.label'))->translateLabel(false)
                    ->icon(Heroicon::OutlinedArrowPathRoundedSquare)
                    ->color('gray')
                    ->visible(fn (): bool => ScannerGuardPlugin::updatesAgents())
                    ->modalDescription(__('filament-scanner-guard::default.agent_update.description'))
                    ->schema([UpdateAgentsAction::versionField()])
                    ->action(fn (Collection $records, array $data) => UpdateAgentsAction::request(
                        $records->pluck('source')->map(fn (mixed $source): string => (string) $source)->values()->all(),
                        (string) $data['version'],
                    ))
                    ->deselectRecordsAfterCompletion(),
                DeleteBulkAction::make(),
            ]);
    }

    /**
     * One agent's part of the bulk edit: a group typed replaces its own (blank
     * keeps it, clear_group removes it), and the tags are added and removed
     * from its own, the others it has staying.
     *
     * @param  array{group?: string|null, clear_group?: bool, add_tags?: list<string>|null, remove_tags?: list<string>|null}  $data
     */
    public static function applyLabels(ScannerGuardAgent $agent, array $data): void
    {
        $group = match (true) {
            (bool) ($data['clear_group'] ?? false) => null,
            filled($data['group'] ?? null) => $data['group'],
            default => $agent->group,
        };

        $tags = array_diff(
            ScannerGuardAgent::normalizeTags([...($agent->tags ?? []), ...($data['add_tags'] ?? [])]),
            ScannerGuardAgent::normalizeTags($data['remove_tags'] ?? []),
        );

        $agent->update(['group' => $group, 'tags' => array_values($tags)]);
    }

    /**
     * Every group in use, sorted.
     *
     * @return list<string>
     */
    public static function groups(): array
    {
        return ScannerGuardAgent::query()->whereNotNull('group')->distinct()->orderBy('group')->pluck('group')->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScannerGuardAgents::route('/'),
        ];
    }

    public static function getModelLabel(): string
    {
        return __('filament-scanner-guard::default.agents.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('filament-scanner-guard::default.agents.plural_label');
    }
}
