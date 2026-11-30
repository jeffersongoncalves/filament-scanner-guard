<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBans\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBans\Tables\ScannerGuardBansTable;
use JeffersonGoncalves\Filament\ScannerGuard\ScannerGuardPlugin;
use JeffersonGoncalves\Filament\ScannerGuard\Schemas\NetworkSection;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardBan;

class ScannerGuardBanInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('filament-scanner-guard::default.infolist.sections.ban_details'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('ip_hash')
                            ->label(__('filament-scanner-guard::default.table.ip_hash'))->translateLabel(false)
                            ->copyable()
                            ->fontFamily('mono')
                            // Hidden behind the readable IP, unless this ban has none to show.
                            ->visible(fn (ScannerGuardBan $record): bool => ! ScannerGuardPlugin::storesDetails() || ScannerGuardBansTable::storedIp($record) === null),
                        TextEntry::make('ip')
                            ->label(__('filament-scanner-guard::default.ban_ip.form.ip'))->translateLabel(false)
                            ->getStateUsing(fn (ScannerGuardBan $record): ?string => ScannerGuardBansTable::storedIp($record))
                            ->placeholder('—')
                            ->copyable()
                            ->fontFamily('mono')
                            ->visible(fn (): bool => ScannerGuardPlugin::storesDetails()),
                        TextEntry::make('reason')
                            ->label(__('filament-scanner-guard::default.table.reason'))->translateLabel(false)
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => ScannerGuardBansTable::reasonLabel($state))
                            ->color(fn (string $state): string => ScannerGuardBansTable::reasonColor($state)),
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
                            ->getStateUsing(fn (ScannerGuardBan $record): ?array => ScannerGuardBansTable::storedEvidence($record))
                            ->listWithLineBreaks()
                            ->fontFamily('mono')
                            ->size('sm')
                            ->copyable()
                            ->columnSpanFull()
                            ->visible(fn (ScannerGuardBan $record): bool => ScannerGuardPlugin::storesEvidence() && ScannerGuardBansTable::storedEvidence($record) !== null),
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
                            ->color(fn (string $state): string => ScannerGuardBansTable::reputationColor($state))
                            ->helperText(fn (ScannerGuardBan $record): ?string => ScannerGuardBansTable::reputationTooltip($record))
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
                NetworkSection::make(fn (ScannerGuardBan $record): ?string => ScannerGuardPlugin::storesDetails() ? ScannerGuardBansTable::storedIp($record) : null),
            ])
            ->columns(1);
    }
}
