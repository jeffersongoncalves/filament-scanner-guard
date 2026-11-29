<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Actions;

use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use JeffersonGoncalves\Filament\ScannerGuard\ScannerGuardPlugin;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardBan;
use JeffersonGoncalves\ScannerGuard\ScannerGuard;

class UnbanAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'unban';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament-scanner-guard::default.unban.label'))->translateLabel(false)
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->requiresConfirmation()
            ->modalDescription(fn (): ?string => ScannerGuardPlugin::deleteWarning())
            ->action(function (ScannerGuardBan $record): void {
                static::lift($record);
            })
            ->successNotificationTitle(__('filament-scanner-guard::default.unban.success'));
    }

    /**
     * Deletes this row (active or expired), then lets the core lift the IP:
     * its other active rows, the cached ban and the denylist sinks.
     */
    public static function lift(ScannerGuardBan $record): void
    {
        $record->delete();

        app(ScannerGuard::class)->unban($record->ip_hash);
    }
}
