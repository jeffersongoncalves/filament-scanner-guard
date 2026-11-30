<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Resources;

use Closure;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use JeffersonGoncalves\Filament\ScannerGuard\Actions\BanIpAction;
use JeffersonGoncalves\Filament\ScannerGuard\Actions\CheckReputationAction;
use JeffersonGoncalves\Filament\ScannerGuard\Actions\ExtendBanAction;
use JeffersonGoncalves\Filament\ScannerGuard\Actions\UnbanAction;
use JeffersonGoncalves\Filament\ScannerGuard\Actions\UnbanBulkAction;
use JeffersonGoncalves\Filament\ScannerGuard\Concerns\HasPluginNavigationGroup;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBanResource\Pages\ListScannerGuardBans;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBanResource\Pages\ViewScannerGuardBan;
use JeffersonGoncalves\Filament\ScannerGuard\ScannerGuardPlugin;
use JeffersonGoncalves\FilamentExportAction\Actions\FilamentExportBulkAction;
use JeffersonGoncalves\FilamentExportAction\Actions\FilamentExportHeaderAction;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardBan;
use JeffersonGoncalves\ScannerGuard\ScannerGuard;

class ScannerGuardBanResource extends Resource
{
    use HasPluginNavigationGroup;

    /** Filter value for locally banned rows (null source). */
    public const LOCAL_SOURCE = 'local';

    /** Satellite filter values carry this prefix, so no source name can collide with LOCAL_SOURCE. */
    public const SOURCE_PREFIX = 'source:';

    protected static ?string $model = ScannerGuardBan::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-exclamation';

    protected static ?string $recordTitleAttribute = 'ip_hash';

    /** A reputation provider's verdicts, worst first. */
    public const REPUTATIONS = ['malicious', 'suspicious', 'clean'];

    public static function reputationColor(?string $verdict): string
    {
        return match ($verdict) {
            'malicious' => 'danger',
            'suspicious' => 'warning',
            'clean' => 'success',
            default => 'gray',
        };
    }

    /**
     * Provider, score, owner, country and tags of a ban's reputation, as text.
     */
    public static function reputationTooltip(ScannerGuardBan $ban): ?string
    {
        $details = $ban->reputation_details;
        if (! is_array($details)) {
            return null;
        }

        return implode(' · ', array_filter([
            $details['provider'] ?? null,
            isset($details['score']) ? __('filament-scanner-guard::default.reputation.score').' '.$details['score'] : null,
            $details['as_owner'] ?? null,
            $details['country'] ?? null,
            implode(', ', array_slice((array) ($details['tags'] ?? []), 0, 8)),
        ], fn ($v): bool => filled($v)));
    }

    public static function table(Table $table): Table
    {
        return ScannerGuardPlugin::get()->applyRecordActions($table, [
            ViewAction::make(),
            ExtendBanAction::make(),
            UnbanAction::make(),
            CheckReputationAction::make(),
        ])
            ->columns([
                TextColumn::make('ip_hash')
                    ->label(__('filament-scanner-guard::default.table.ip_hash'))->translateLabel(false)
                    ->fontFamily('mono')
                    ->searchable(query: static::searchIp(...))
                    ->copyable()
                    // The readable IP replaces the hash when the app stores details.
                    ->visible(fn (): bool => ! ScannerGuardPlugin::storesDetails()),
                TextColumn::make('ip')
                    ->label(__('filament-scanner-guard::default.ban_ip.form.ip'))->translateLabel(false)
                    ->fontFamily('mono')
                    ->getStateUsing(fn (ScannerGuardBan $record): ?string => static::storedIp($record))
                    ->placeholder('—')
                    ->searchable(query: static::searchIp(...))
                    ->copyable()
                    ->toggleable()
                    ->visible(fn (): bool => ScannerGuardPlugin::storesDetails()),
                TextColumn::make('reason')
                    ->label(__('filament-scanner-guard::default.table.reason'))->translateLabel(false)
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => static::reasonLabel($state))
                    ->color(fn (string $state): string => static::reasonColor($state)),
                TextColumn::make('matched_value')
                    ->label(__('filament-scanner-guard::default.table.matched_value'))->translateLabel(false)
                    ->searchable()
                    ->limit(40),
                TextColumn::make('path')
                    ->label(__('filament-scanner-guard::default.table.path'))->translateLabel(false)
                    ->placeholder('—')
                    ->searchable()
                    ->limit(40)
                    ->toggleable()
                    ->visible(fn (): bool => ScannerGuardPlugin::storesDetails()),
                TextColumn::make('hit_count')
                    ->label(__('filament-scanner-guard::default.table.hit_count'))->translateLabel(false)
                    ->numeric()
                    ->sortable(),
                TextColumn::make('offense')
                    ->label(__('filament-scanner-guard::default.table.offense'))->translateLabel(false)
                    ->badge()
                    ->color(fn (int $state): string => $state > 1 ? 'danger' : 'gray')
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable()
                    ->visible(fn (): bool => ScannerGuardPlugin::showsOffense()),
                TextColumn::make('source')
                    ->label(__('filament-scanner-guard::default.table.source'))->translateLabel(false)
                    ->badge()
                    ->color(fn (?string $state): string => $state === null ? 'gray' : 'info')
                    ->placeholder(__('filament-scanner-guard::default.table.local'))
                    ->searchable()
                    ->sortable()
                    ->toggleable()
                    ->visible(fn (): bool => ScannerGuardPlugin::receivesForwardedBans()),
                // Core 2.19+ with its add_host migration: the site attacked.
                TextColumn::make('host')
                    ->label(__('filament-scanner-guard::default.table.host'))->translateLabel(false)
                    ->placeholder('—')
                    ->searchable()
                    ->sortable()
                    ->toggleable()
                    ->visible(fn (): bool => ScannerGuardPlugin::storesBanHost()),
                // Core 2.22+ with laravel-ip-reputation: what the provider says about the IP.
                TextColumn::make('reputation')
                    ->label(__('filament-scanner-guard::default.reputation.label'))->translateLabel(false)
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __('filament-scanner-guard::default.reputation.'.$state))
                    ->color(fn (string $state): string => static::reputationColor($state))
                    ->tooltip(fn (ScannerGuardBan $record): ?string => static::reputationTooltip($record))
                    ->placeholder('—')
                    ->toggleable()
                    ->visible(fn (): bool => ScannerGuardPlugin::storesBanReputation()),
                TextColumn::make('banned_at')
                    ->label(__('filament-scanner-guard::default.table.banned_at'))->translateLabel(false)
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('expires_at')
                    ->label(__('filament-scanner-guard::default.table.expires_at'))->translateLabel(false)
                    ->dateTime()
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label(__('filament-scanner-guard::default.table.is_active'))->translateLabel(false)
                    ->boolean(),
            ])
            ->defaultSort('banned_at', 'desc')
            ->filters([
                TernaryFilter::make('is_active')
                    ->label(__('filament-scanner-guard::default.filter.label'))->translateLabel(false)->modifyFormFieldUsing(ScannerGuardPlugin::translatedOnce(...))
                    ->placeholder(__('filament-scanner-guard::default.filter.placeholder'))
                    ->trueLabel(__('filament-scanner-guard::default.filter.true_label'))
                    ->falseLabel(__('filament-scanner-guard::default.filter.false_label'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->where('expires_at', '>', now()),
                        false: fn (Builder $query): Builder => $query->where('expires_at', '<=', now()),
                        blank: fn (Builder $query): Builder => $query,
                    ),
                SelectFilter::make('reason')
                    ->label(__('filament-scanner-guard::default.table.reason'))->translateLabel(false)->modifyFormFieldUsing(ScannerGuardPlugin::translatedOnce(...))
                    ->multiple()
                    // From the stored bans: covers the agents' rules (ssh_bruteforce, web_attack...) without a fixed list.
                    ->options(fn (): array => ScannerGuardBan::query()->distinct()->orderBy('reason')->pluck('reason')
                        ->mapWithKeys(fn (string $reason): array => [$reason => static::reasonLabel($reason)])->all()),
                Filter::make('repeat_offenders')
                    ->label(__('filament-scanner-guard::default.filter.repeat_offenders'))->translateLabel(false)->modifyFormFieldUsing(ScannerGuardPlugin::translatedOnce(...))
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->where('offense', '>', 1))
                    ->visible(fn (): bool => ScannerGuardPlugin::showsOffense()),
                SelectFilter::make('source')
                    ->label(__('filament-scanner-guard::default.table.source'))->translateLabel(false)->modifyFormFieldUsing(ScannerGuardPlugin::translatedOnce(...))
                    ->options(fn (): array => static::sourceOptions())
                    ->query(fn (Builder $query, array $data): Builder => match (true) {
                        ($data['value'] ?? null) === static::LOCAL_SOURCE => $query->whereNull('source'),
                        str_starts_with((string) ($data['value'] ?? ''), static::SOURCE_PREFIX) => $query->where('source', substr($data['value'], strlen(static::SOURCE_PREFIX))),
                        default => $query,
                    })
                    ->visible(fn (): bool => ScannerGuardPlugin::receivesForwardedBans()),
                SelectFilter::make('host')
                    ->label(__('filament-scanner-guard::default.table.host'))->translateLabel(false)->modifyFormFieldUsing(ScannerGuardPlugin::translatedOnce(...))
                    ->searchable()
                    ->options(fn (): array => ScannerGuardBan::query()->whereNotNull('host')->distinct()->orderBy('host')->limit(1000)->pluck('host', 'host')->all())
                    ->visible(fn (): bool => ScannerGuardPlugin::storesBanHost()),
                SelectFilter::make('reputation')
                    ->label(__('filament-scanner-guard::default.reputation.label'))->translateLabel(false)->modifyFormFieldUsing(ScannerGuardPlugin::translatedOnce(...))
                    ->options(fn (): array => array_combine(static::REPUTATIONS, array_map(fn (string $v): string => __('filament-scanner-guard::default.reputation.'.$v), static::REPUTATIONS)))
                    ->visible(fn (): bool => ScannerGuardPlugin::storesBanReputation()),
            ])
            ->headerActions([
                FilamentExportHeaderAction::make('export')
                    ->formatStates(static::exportFormatStates()),
            ])
            ->bulkActions([
                FilamentExportBulkAction::make('export')
                    ->formatStates(static::exportFormatStates()),
                UnbanBulkAction::make(),
            ]);
    }

    /**
     * The stored IP is encrypted: an IP is looked up by its hash, details on or off.
     * As typed too: the core hashes a forwarded IP's text as the satellite sent it.
     */
    public static function searchIp(Builder $query, string $search): Builder
    {
        return filter_var($search, FILTER_VALIDATE_IP) === false
            ? $query->where('ip_hash', 'like', '%'.strtolower($search).'%')
            : $query->whereIn('ip_hash', array_map(app(ScannerGuard::class)->hashIp(...), [$search, BanIpAction::canonicalIp($search)]));
    }

    /** The readable IP replaces the hash in titles when the app stores details. */
    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        $ip = $record instanceof ScannerGuardBan && ScannerGuardPlugin::storesDetails()
            ? static::storedIp($record)
            : null;

        return $ip ?? parent::getRecordTitle($record);
    }

    public static function reasonLabel(string $reason): string
    {
        return match ($reason) {
            ScannerGuardBan::REASON_ASN => __('filament-scanner-guard::default.reason.asn_blocklist'),
            ScannerGuardBan::REASON_NOT_FOUND_FLOOD => __('filament-scanner-guard::default.reason.not_found_flood'),
            ScannerGuardBan::REASON_USER_AGENT => __('filament-scanner-guard::default.reason.user_agent'),
            BanIpAction::REASON => __('filament-scanner-guard::default.reason.manual'),
            ScannerGuardBan::REASON_SCANNER_PATH => __('filament-scanner-guard::default.reason.scanner_path'),
            // Forwarded agent bans store their rule name (ssh_bruteforce, web_attack, ...): show it raw.
            default => $reason,
        };
    }

    public static function reasonColor(string $reason): string
    {
        return match ($reason) {
            ScannerGuardBan::REASON_ASN => 'danger',
            ScannerGuardBan::REASON_NOT_FOUND_FLOOD => 'info',
            ScannerGuardBan::REASON_USER_AGENT => 'primary',
            BanIpAction::REASON => 'gray',
            default => 'warning',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function sourceOptions(): array
    {
        /** @var list<string> $sources */
        $sources = ScannerGuardBan::query()
            ->whereNotNull('source')
            ->distinct()
            ->orderBy('source')
            ->pluck('source')
            ->all();

        $options = [static::LOCAL_SOURCE => __('filament-scanner-guard::default.table.local')];

        foreach ($sources as $source) {
            $options[static::SOURCE_PREFIX.$source] = $source;
        }

        return $options;
    }

    /**
     * Null when the row holds no IP, or one encrypted with a key this app no
     * longer has (APP_KEY rotated without APP_PREVIOUS_KEYS): that must not
     * take the whole page down.
     */
    public static function storedIp(ScannerGuardBan $record): ?string
    {
        try {
            return $record->getAttribute('ip');
        } catch (DecryptException) {
            return null;
        }
    }

    /**
     * The log lines a scanner-guard-agent banned on, null for other bans. Read
     * from the raw column, so it works whether or not the installed core casts it.
     *
     * @return list<string>|null
     */
    public static function storedEvidence(ScannerGuardBan $record): ?array
    {
        $raw = $record->getRawOriginal('evidence');

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        try {
            $lines = json_decode(Crypt::decryptString($raw), true);
        } catch (DecryptException) {
            return null;
        }

        return is_array($lines) && $lines !== [] ? array_values(array_map(strval(...), $lines)) : null;
    }

    /**
     * Neutralises spreadsheet formulas in values that come from attacker requests.
     */
    protected static function exportSafe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    /**
     * Export the full matched value and path (the columns are truncated in the
     * table), neutralised: they come straight from attacker request paths.
     *
     * @return array<string, Closure>
     */
    public static function exportFormatStates(): array
    {
        return [
            'matched_value' => fn (ScannerGuardBan $record): string => static::exportSafe($record->matched_value),
            'path' => fn (ScannerGuardBan $record): string => static::exportSafe((string) $record->path),
            'is_active' => fn (ScannerGuardBan $record): string => $record->is_active
                ? __('filament-scanner-guard::default.filter.true_label')
                : __('filament-scanner-guard::default.filter.false_label'),
        ];
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Section::make(__('filament-scanner-guard::default.infolist.sections.ban_details'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('ip_hash')
                            ->label(__('filament-scanner-guard::default.table.ip_hash'))->translateLabel(false)
                            ->copyable()
                            ->fontFamily('mono')
                            // Hidden behind the readable IP, unless this ban has none to show.
                            ->visible(fn (ScannerGuardBan $record): bool => ! ScannerGuardPlugin::storesDetails() || static::storedIp($record) === null),
                        TextEntry::make('ip')
                            ->label(__('filament-scanner-guard::default.ban_ip.form.ip'))->translateLabel(false)
                            ->getStateUsing(fn (ScannerGuardBan $record): ?string => static::storedIp($record))
                            ->placeholder('—')
                            ->copyable()
                            ->fontFamily('mono')
                            ->visible(fn (): bool => ScannerGuardPlugin::storesDetails()),
                        TextEntry::make('reason')
                            ->label(__('filament-scanner-guard::default.table.reason'))->translateLabel(false)
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => static::reasonLabel($state))
                            ->color(fn (string $state): string => static::reasonColor($state)),
                        TextEntry::make('matched_value')
                            ->label(__('filament-scanner-guard::default.table.matched_value'))->translateLabel(false)
                            ->copyable()
                            ->columnSpanFull(),
                        TextEntry::make('path')
                            ->label(__('filament-scanner-guard::default.table.path'))->translateLabel(false)
                            ->placeholder('—')
                            ->copyable()
                            ->columnSpanFull()
                            ->visible(fn (): bool => ScannerGuardPlugin::storesDetails()),
                        // What a scanner-guard-agent saw before banning; attacker-controlled, escaped by TextEntry.
                        TextEntry::make('evidence')
                            ->label(__('filament-scanner-guard::default.table.evidence'))->translateLabel(false)
                            ->getStateUsing(fn (ScannerGuardBan $record): ?array => static::storedEvidence($record))
                            ->listWithLineBreaks()
                            ->fontFamily('mono')
                            ->size('sm')
                            ->copyable()
                            ->columnSpanFull()
                            ->visible(fn (ScannerGuardBan $record): bool => ScannerGuardPlugin::storesEvidence() && static::storedEvidence($record) !== null),
                        TextEntry::make('hit_count')
                            ->label(__('filament-scanner-guard::default.table.hit_count'))->translateLabel(false)
                            ->numeric(),
                        TextEntry::make('offense')
                            ->label(__('filament-scanner-guard::default.table.offense'))->translateLabel(false)
                            ->badge()
                            ->color(fn (int $state): string => $state > 1 ? 'danger' : 'gray')
                            ->placeholder('—')
                            ->visible(fn (): bool => ScannerGuardPlugin::showsOffense()),
                        TextEntry::make('source')
                            ->label(__('filament-scanner-guard::default.table.source'))->translateLabel(false)
                            ->badge()
                            ->color(fn (?string $state): string => $state === null ? 'gray' : 'info')
                            ->placeholder(__('filament-scanner-guard::default.table.local'))
                            ->visible(fn (): bool => ScannerGuardPlugin::receivesForwardedBans()),
                        TextEntry::make('reputation')
                            ->label(__('filament-scanner-guard::default.reputation.label'))->translateLabel(false)
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => __('filament-scanner-guard::default.reputation.'.$state))
                            ->color(fn (string $state): string => static::reputationColor($state))
                            ->helperText(fn (ScannerGuardBan $record): ?string => static::reputationTooltip($record))
                            ->placeholder('—')
                            ->visible(fn (): bool => ScannerGuardPlugin::storesBanReputation()),
                        IconEntry::make('is_active')
                            ->label(__('filament-scanner-guard::default.table.is_active'))->translateLabel(false)
                            ->boolean(),
                        TextEntry::make('banned_at')
                            ->label(__('filament-scanner-guard::default.table.banned_at'))->translateLabel(false)
                            ->dateTime(),
                        TextEntry::make('expires_at')
                            ->label(__('filament-scanner-guard::default.table.expires_at'))->translateLabel(false)
                            ->dateTime(),
                    ]),
            ])
            ->columns(1);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScannerGuardBans::route('/'),
            'view' => ViewScannerGuardBan::route('/{record}'),
        ];
    }

    public static function getModelLabel(): string
    {
        return __('filament-scanner-guard::default.resource.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('filament-scanner-guard::default.resource.plural_label');
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
