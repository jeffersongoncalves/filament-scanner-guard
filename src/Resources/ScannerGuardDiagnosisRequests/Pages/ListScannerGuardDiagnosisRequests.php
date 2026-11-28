<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardDiagnosisRequests\Pages;

use Filament\Resources\Pages\ListRecords;
use JeffersonGoncalves\Filament\ScannerGuard\Actions\DiagnoseIpAction;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardDiagnosisRequests\ScannerGuardDiagnosisRequestResource;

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
