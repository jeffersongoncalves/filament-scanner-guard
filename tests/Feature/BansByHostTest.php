<?php

use Illuminate\Support\Facades\Schema;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBanResource\Pages\ListScannerGuardBans;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBanResource\Widgets\BansByHostChart;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardBan;
use Livewire\Livewire;

use function Livewire\invade;

beforeEach(function () {
    if (! Schema::hasColumn('scanner_guard_bans', 'host')) {
        $this->markTestSkipped('The installed core keeps no ban host (2.19+).');
    }
});

function hostBan(string $host, ?string $at = null): ScannerGuardBan
{
    return ScannerGuardBan::query()->create([
        'ip_hash' => bin2hex(random_bytes(8)), 'reason' => 'web_attack', 'matched_value' => 'x', 'hit_count' => 3,
        'banned_at' => $at ?? now(), 'expires_at' => now()->addDay(), 'host' => $host,
    ]);
}

it('charts the bans per site attacked', function () {
    hostBan('shop.example.com');
    hostBan('shop.example.com');
    hostBan('blog.example.com');
    hostBan('old.example.com', now()->subDays(60)->toDateTimeString());

    $data = invade(Livewire::test(BansByHostChart::class)->instance())->getData();

    expect(BansByHostChart::canView())->toBeTrue()
        ->and($data['labels'])->toBe(['shop.example.com', 'blog.example.com'])
        ->and($data['datasets'][0]['data'])->toBe([2, 1]);
});

it('shows and filters the bans by site', function () {
    $shop = hostBan('shop.example.com');
    $blog = hostBan('blog.example.com');

    Livewire::test(ListScannerGuardBans::class)
        ->assertTableColumnStateSet('host', 'shop.example.com', $shop)
        ->filterTable('host', 'blog.example.com')
        ->assertCanSeeTableRecords([$blog])
        ->assertCanNotSeeTableRecords([$shop]);
});
