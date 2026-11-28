<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardDiagnosisRequestResource\Pages;

use Filament\Resources\Pages\ListRecords;
use JeffersonGoncalves\Filament\ScannerGuard\Actions\DiagnoseIpAction;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardDiagnosisRequestResource;

class ListScannerGuardDiagnosisRequests extends ListRecords
{
    protected static string $resource = ScannerGuardDiagnosisRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DiagnoseIpAction::make(),
        ];
    }
}
