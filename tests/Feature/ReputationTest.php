<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBanResource\Pages\ListScannerGuardBans;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBanResource\Pages\ViewScannerGuardBan;
use JeffersonGoncalves\IpReputation\Contracts\Driver;
use JeffersonGoncalves\IpReputation\Exceptions\QuotaExceeded;
use JeffersonGoncalves\IpReputation\IpReputation;
use JeffersonGoncalves\IpReputation\IpReputationServiceProvider;
use JeffersonGoncalves\IpReputation\Quota;
use JeffersonGoncalves\IpReputation\Reputation;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardBan;
use Livewire\Livewire;

beforeEach(function () {
    if (! Schema::hasColumn('scanner_guard_bans', 'reputation')) {
        $this->markTestSkipped('The installed core keeps no ban reputation (2.22+).');
    }
    config()->set('scanner-guard.store_details', true);
});

function reputationProvider(bool $quotaFull = false): void
{
    $driver = new class($quotaFull) implements Driver
    {
        public function __construct(private bool $quotaFull) {}

        public function lookup(string $ip): Reputation
        {
            if ($this->quotaFull) {
                throw new QuotaExceeded('fake', 'per_day', 600);
            }

            return new Reputation(
                ip: $ip, provider: 'fake', malicious: 2, suspicious: 0, harmless: 0, undetected: 0, score: 100,
                country: 'US', asn: 64500, asOwner: 'Zenlayer Inc', network: null, analyzedAt: null,
                checkedAt: CarbonImmutable::now(), tags: ['scanner'],
            );
        }

        public function quota(): ?Quota
        {
            return null;
        }
    };

    app()->register(IpReputationServiceProvider::class);
    app(IpReputation::class)->extend('fake', fn () => $driver);
    config()->set('scanner-guard.reputation.driver', 'fake');
}

function reputationBan(array $attributes = []): ScannerGuardBan
{
    return ScannerGuardBan::query()->create($attributes + [
        'ip_hash' => hash('sha256', '107.150.96.194'), 'ip' => '107.150.96.194', 'reason' => 'bad_request', 'matched_value' => 'x',
        'hit_count' => 3, 'banned_at' => now(), 'expires_at' => now()->addDay(),
    ]);
}

it('shows and filters the reputation of the bans', function () {
    reputationProvider();
    $bad = reputationBan(['reputation' => 'malicious', 'reputation_details' => ['provider' => 'abuseipdb', 'score' => 100, 'as_owner' => 'Zenlayer Inc', 'tags' => ['scanner']]]);
    $clean = reputationBan(['ip_hash' => 'other', 'reputation' => 'clean']);

    Livewire::test(ListScannerGuardBans::class)
        ->assertTableColumnStateSet('reputation', 'malicious', $bad)
        ->assertSee(__('filament-scanner-guard::default.reputation.malicious'))
        ->filterTable('reputation', 'malicious')
        ->assertCanSeeTableRecords([$bad])
        ->assertCanNotSeeTableRecords([$clean]);
});

it('checks the reputation of a ban now and keeps it', function () {
    reputationProvider();
    $ban = reputationBan();

    Livewire::test(ListScannerGuardBans::class)
        ->callTableAction('checkReputation', $ban)
        ->assertNotified(__('filament-scanner-guard::default.reputation.checked', ['verdict' => __('filament-scanner-guard::default.reputation.malicious'), 'provider' => 'fake']));

    expect($ban->refresh()->reputation)->toBe('malicious')
        ->and($ban->reputation_details['as_owner'])->toBe('Zenlayer Inc');

    Livewire::test(ViewScannerGuardBan::class, ['record' => $ban->getKey()])
        ->assertOk()
        ->assertSee('Zenlayer Inc');
});

it('says so when the provider quota is full, and changes nothing', function () {
    reputationProvider(quotaFull: true);
    $ban = reputationBan();

    Livewire::test(ListScannerGuardBans::class)
        ->callTableAction('checkReputation', $ban)
        ->assertNotified(__('filament-scanner-guard::default.reputation.quota', ['provider' => 'fake', 'minutes' => 10]));

    expect($ban->refresh()->reputation)->toBeNull();
});
