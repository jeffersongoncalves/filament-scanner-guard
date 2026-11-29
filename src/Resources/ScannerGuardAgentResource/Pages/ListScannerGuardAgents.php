<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentResource\Pages;

use Filament\Resources\Pages\ListRecords;
use JeffersonGoncalves\Filament\ScannerGuard\Actions\DiagnoseIpAction;
use JeffersonGoncalves\Filament\ScannerGuard\Actions\SetupAgentAction;
use JeffersonGoncalves\Filament\ScannerGuard\Actions\UpdateAgentsAction;
use JeffersonGoncalves\Filament\ScannerGuard\Concerns\TogglesColumnsTranslatedOnce;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentDiagnosisResource;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentResource;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgent;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgentDiagnosis;

class ListScannerGuardAgents extends ListRecords
{
    use TogglesColumnsTranslatedOnce;

    protected static string $resource = ScannerGuardAgentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Core 2.8+ only: the action's form names the core's diagnosis model.
            ...(class_exists(ScannerGuardAgentDiagnosis::class) ? [
                DiagnoseIpAction::make()
                    ->after(fn () => $this->redirect(ScannerGuardAgentDiagnosisResource::getUrl())),
            ] : []),
            // Core 2.13+ only: it names the core's update request.
            ...(defined(ScannerGuardAgent::class.'::RELEASE_VERSION') ? [UpdateAgentsAction::make()] : []),
            SetupAgentAction::make(),
        ];
    }
}
