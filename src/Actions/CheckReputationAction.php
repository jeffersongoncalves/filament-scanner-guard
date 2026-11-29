<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Actions;

use Filament\Tables\Actions\Action;
use JeffersonGoncalves\Filament\ScannerGuard\Actions\Concerns\ChecksReputation;

class CheckReputationAction extends Action
{
    use ChecksReputation;
}
