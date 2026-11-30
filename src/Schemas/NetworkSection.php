<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Schemas;

use Closure;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Illuminate\Database\Eloquent\Model;
use JeffersonGoncalves\Filament\ScannerGuard\ScannerGuardPlugin;
use JeffersonGoncalves\IpReputation\IpReputation;
use JeffersonGoncalves\IpReputation\Network;

/**
 * BGP prefix, origin AS and registry country of an IP (laravel-ip-reputation
 * 1.2+, RIPEstat). Looked up when the page renders, cached by the package.
 */
final class NetworkSection
{
    /** @param  Closure  $ip  takes the page record, returns its plain IP or null when unknown */
    public static function make(Closure $ip): Section
    {
        $network = fn (Model $record): ?Network => self::lookup($ip($record));

        return Section::make(__('filament-scanner-guard::default.network.label'))
            ->columns(3)
            ->schema([
                TextEntry::make('network_prefix')
                    ->label(__('filament-scanner-guard::default.network.prefix'))->translateLabel(false)
                    ->state(fn (Model $record): ?string => $network($record)?->prefix)
                    ->placeholder(fn (Model $record): string => $network($record)?->announced === false ? __('filament-scanner-guard::default.network.not_announced') : '—')
                    ->fontFamily('mono')
                    ->copyable(),
                TextEntry::make('network_as')
                    ->label(__('filament-scanner-guard::default.network.as'))->translateLabel(false)
                    ->state(fn (Model $record): ?string => ($n = $network($record))?->asn === null ? null : trim("AS{$n->asn} {$n->asName}"))
                    ->placeholder('—'),
                TextEntry::make('network_registry_country')
                    ->label(__('filament-scanner-guard::default.network.registry_country'))->translateLabel(false)
                    ->state(fn (Model $record): ?string => ($n = $network($record))?->registryCountry === null ? null : trim("{$n->registryCountry} {$n->registryBlock}"))
                    ->helperText(__('filament-scanner-guard::default.network.registry_country_help'))
                    ->placeholder('—'),
            ])
            ->visible(fn (Model $record): bool => ScannerGuardPlugin::looksUpNetwork() && $ip($record) !== null);
    }

    /** Null for a private IP or when RIPEstat fails: the page renders without it. */
    public static function lookup(?string $ip): ?Network
    {
        if ($ip === null || ! IpReputation::isPublic($ip)) {
            return null;
        }

        return once(fn (): ?Network => rescue(fn (): Network => app(IpReputation::class)->network($ip), null, false));
    }
}
