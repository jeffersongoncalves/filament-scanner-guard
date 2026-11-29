<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBanResource\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\ViewRecord;
use JeffersonGoncalves\Filament\ScannerGuard\Actions\CheckReputationPageAction;
use JeffersonGoncalves\Filament\ScannerGuard\Actions\ExtendBanPageAction;
use JeffersonGoncalves\Filament\ScannerGuard\Actions\UnbanAction;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBanResource;
use JeffersonGoncalves\Filament\ScannerGuard\ScannerGuardPlugin;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardBan;

class ViewScannerGuardBan extends ViewRecord
{
    protected static string $resource = ScannerGuardBanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CheckReputationPageAction::make(),
            ExtendBanPageAction::make(),
            // Unban = delete the row; DeleteAction also redirects back to the list.
            DeleteAction::make('unban')
                ->label(__('filament-scanner-guard::default.unban.label'))->translateLabel(false)
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->modalDescription(fn (): string => ScannerGuardPlugin::deleteWarning())
                ->using(function (ScannerGuardBan $record): bool {
                    UnbanAction::lift($record);

                    return true;
                })
                ->successNotificationTitle(__('filament-scanner-guard::default.unban.success')),
        ];
    }
}
