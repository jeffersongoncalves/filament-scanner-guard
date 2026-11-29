<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardFindingMuteResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use JeffersonGoncalves\Filament\ScannerGuard\Concerns\TogglesColumnsTranslatedOnce;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardFindingMuteResource;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardFindingMute;

class ManageScannerGuardFindingMutes extends ManageRecords
{
    use TogglesColumnsTranslatedOnce;

    protected static string $resource = ScannerGuardFindingMuteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->mutateFormDataUsing(fn (array $data): array => [...$data, 'muted_by' => ScannerGuardFindingMuteResource::mutedBy()])
                ->after(fn (ScannerGuardFindingMute $record) => ScannerGuardFindingMuteResource::applyNow($record)),
        ];
    }
}
