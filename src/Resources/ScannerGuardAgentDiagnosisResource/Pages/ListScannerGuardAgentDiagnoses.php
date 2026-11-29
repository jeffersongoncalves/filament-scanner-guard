<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentDiagnosisResource\Pages;

use Filament\Resources\Pages\ListRecords;
use JeffersonGoncalves\Filament\ScannerGuard\Actions\DiagnoseIpAction;
use JeffersonGoncalves\Filament\ScannerGuard\Concerns\TogglesColumnsTranslatedOnce;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentDiagnosisResource;

class ListScannerGuardAgentDiagnoses extends ListRecords
{
    use TogglesColumnsTranslatedOnce;

    protected static string $resource = ScannerGuardAgentDiagnosisResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DiagnoseIpAction::make(),
        ];
    }
}
