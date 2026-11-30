<?php

use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBanResource\Pages\ListScannerGuardBans;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardBan;
use Livewire\Livewire;

function reasonBan(string $reason): ScannerGuardBan
{
    return ScannerGuardBan::query()->create([
        'ip_hash' => bin2hex(random_bytes(8)), 'reason' => $reason, 'matched_value' => 'x', 'hit_count' => 3,
        'banned_at' => now(), 'expires_at' => now()->addDay(),
    ]);
}

it('filters the bans by reason', function () {
    $ssh = reasonBan('ssh_bruteforce');
    $path = reasonBan(ScannerGuardBan::REASON_SCANNER_PATH);
    $agent = reasonBan(ScannerGuardBan::REASON_USER_AGENT);

    Livewire::test(ListScannerGuardBans::class)
        ->filterTable('reason', ['ssh_bruteforce', ScannerGuardBan::REASON_SCANNER_PATH])
        ->assertCanSeeTableRecords([$ssh, $path])
        ->assertCanNotSeeTableRecords([$agent]);
});
