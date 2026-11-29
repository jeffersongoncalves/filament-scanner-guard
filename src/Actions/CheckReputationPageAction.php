<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Actions;

use Filament\Actions\Action;
use JeffersonGoncalves\Filament\ScannerGuard\Actions\Concerns\ChecksReputation;

class CheckReputationPageAction extends Action
{
    use ChecksReputation;
}
