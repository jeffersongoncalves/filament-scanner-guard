<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentEventResource\Pages;

use Filament\Resources\Pages\ListRecords;
use JeffersonGoncalves\Filament\ScannerGuard\Concerns\TogglesColumnsTranslatedOnce;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentEventResource;

class ListScannerGuardAgentEvents extends ListRecords
{
    use TogglesColumnsTranslatedOnce;

    protected static string $resource = ScannerGuardAgentEventResource::class;
}
