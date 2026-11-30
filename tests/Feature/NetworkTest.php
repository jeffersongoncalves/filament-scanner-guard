<?php

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Http;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBans\Pages\ViewScannerGuardBan;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardDiagnosisRequests\Pages\ViewScannerGuardDiagnosisRequest;
use JeffersonGoncalves\Filament\ScannerGuard\ScannerGuardPlugin;
use JeffersonGoncalves\IpReputation\IpReputationServiceProvider;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardBan;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardDiagnosisRequest;
use Livewire\Livewire;

function fakeRipestatOk(): void
{
    Http::fake([
        'stat.ripe.net/data/prefix-overview/*' => Http::response(['data' => [
            'announced' => true, 'resource' => '72.60.149.0/24',
            'asns' => [['asn' => 47583, 'holder' => 'AS-HOSTINGER Hostinger Operations UAB']],
        ]]),
        'stat.ripe.net/data/rir-geo/*' => Http::response(['data' => [
            'located_resources' => [['resource' => '72.60.0.0/16', 'location' => 'LT']],
        ]]),
    ]);
}

beforeEach(function () {
    if (! ScannerGuardPlugin::looksUpNetwork()) {
        $this->markTestSkipped('The installed laravel-ip-reputation has no network() (1.2+).');
    }

    app()->register(IpReputationServiceProvider::class);
    config()->set('scanner-guard.store_details', true);
});

it('shows the BGP prefix, origin AS and registry country of a banned IP', function () {
    fakeRipestatOk();
    $ban = ScannerGuardBan::query()->create([
        'ip_hash' => hash('sha256', '72.60.149.85'), 'ip' => '72.60.149.85', 'reason' => 'web_attack', 'matched_value' => 'x',
        'hit_count' => 3, 'banned_at' => now(), 'expires_at' => now()->addDay(),
    ]);

    Livewire::test(ViewScannerGuardBan::class, ['record' => $ban->getKey()])
        ->assertOk()
        ->assertSee(['72.60.149.0/24', 'AS47583 AS-HOSTINGER Hostinger Operations UAB', 'LT 72.60.0.0/16']);
});

it('shows the network of the IP a diagnosis asked about', function () {
    if (! class_exists(ScannerGuardDiagnosisRequest::class)) {
        $this->markTestSkipped('The installed core has no diagnosis requests (2.11+).');
    }

    fakeRipestatOk();
    config()->set('scanner-guard.http.server.enabled', true);
    $this->actingAs((new User)->forceFill(['id' => 7, 'name' => 'Ana']));
    $request = ScannerGuardDiagnosisRequest::query()->create(['ip' => '72.60.149.85', 'requested_by' => 'Ana', 'capture' => 0]);

    Livewire::test(ViewScannerGuardDiagnosisRequest::class, ['record' => $request->getKey()])
        ->assertOk()
        ->assertSee(['AS47583 AS-HOSTINGER Hostinger Operations UAB', 'LT 72.60.0.0/16']);
});

it('renders the ban without the network when RIPEstat fails', function () {
    Http::fake(['stat.ripe.net/*' => Http::response('', 500)]);
    $ban = ScannerGuardBan::query()->create([
        'ip_hash' => hash('sha256', '72.60.149.86'), 'ip' => '72.60.149.86', 'reason' => 'web_attack', 'matched_value' => 'x',
        'hit_count' => 3, 'banned_at' => now(), 'expires_at' => now()->addDay(),
    ]);

    Livewire::test(ViewScannerGuardBan::class, ['record' => $ban->getKey()])
        ->assertOk()
        ->assertDontSee('AS47583');
});
