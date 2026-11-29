<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Actions;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use InvalidArgumentException;
use JeffersonGoncalves\Filament\ScannerGuard\ScannerGuardPlugin;
use JeffersonGoncalves\IpReputation\Exceptions\QuotaExceeded;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardBan;
use JeffersonGoncalves\ScannerGuard\ScannerGuard;

/**
 * Asks the reputation provider about a ban's IP now and keeps the answer on
 * the ban (core 2.22+ with laravel-ip-reputation). A full quota or an IP no
 * longer known says so, and changes nothing.
 */
class CheckReputationAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'checkReputation';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament-scanner-guard::default.reputation.check'))->translateLabel(false)
            ->icon(Heroicon::OutlinedShieldExclamation)
            ->color('gray')
            ->visible(fn (): bool => ScannerGuardPlugin::storesBanReputation())
            ->action(function (ScannerGuardBan $record): void {
                try {
                    $reputation = app(ScannerGuard::class)->checkBanReputation($record, fresh: true);
                } catch (QuotaExceeded $e) {
                    Notification::make()->warning()
                        ->title(__('filament-scanner-guard::default.reputation.quota', ['provider' => $e->provider, 'minutes' => max(1, (int) ceil($e->retryAfter / 60))]))
                        ->send();

                    return;
                } catch (InvalidArgumentException) {
                    $reputation = null;
                }

                if ($reputation === null) {
                    Notification::make()->warning()->title(__('filament-scanner-guard::default.reputation.unavailable'))->send();

                    return;
                }

                Notification::make()
                    ->color($reputation->verdict() === 'malicious' ? 'danger' : ($reputation->verdict() === 'suspicious' ? 'warning' : 'success'))
                    ->title(__('filament-scanner-guard::default.reputation.checked', [
                        'verdict' => __('filament-scanner-guard::default.reputation.'.$reputation->verdict()),
                        'provider' => $reputation->provider,
                    ]))
                    ->body(implode(' · ', array_filter([$reputation->asOwner, $reputation->country, implode(', ', array_slice($reputation->tags, 0, 5))])))
                    ->send();
            });
    }
}
