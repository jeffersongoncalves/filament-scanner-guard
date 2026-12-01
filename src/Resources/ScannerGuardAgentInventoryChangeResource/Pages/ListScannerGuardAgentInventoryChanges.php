<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentInventoryChangeResource\Pages;

use Filament\Resources\Pages\ListRecords;
use JeffersonGoncalves\Filament\ScannerGuard\Concerns\TogglesColumnsTranslatedOnce;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentInventoryChangeResource;

class ListScannerGuardAgentInventoryChanges extends ListRecords
{
    use TogglesColumnsTranslatedOnce;

    protected static string $resource = ScannerGuardAgentInventoryChangeResource::class;
}
