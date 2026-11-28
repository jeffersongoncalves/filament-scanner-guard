<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardDiagnosisRequests\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\View\View;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardDiagnosisRequests\ScannerGuardDiagnosisRequestResource;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgentDiagnosis;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardDiagnosisRequest;

class ViewScannerGuardDiagnosisRequest extends ViewRecord
{
    protected static string $resource = ScannerGuardDiagnosisRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * Refreshes every 10s while a server has yet to answer (agents answer within a pull).
     */
    public function getFooter(): ?View
    {
        $record = $this->getRecord();
        $pending = $record instanceof ScannerGuardDiagnosisRequest
            && $record->diagnoses->contains(fn (ScannerGuardAgentDiagnosis $d): bool => in_array($d->status(), ['waiting', 'running'], true));

        return $pending ? view('filament-scanner-guard::pages.poll') : null;
    }
}
