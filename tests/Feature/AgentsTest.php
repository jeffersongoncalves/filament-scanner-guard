<?php

use Illuminate\Support\Facades\Schema;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgents\Pages\ListScannerGuardAgents;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgents\ScannerGuardAgentResource;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgent;
use JeffersonGoncalves\ScannerGuard\ScannerGuard;
use Livewire\Livewire;

beforeEach(function () {
    if (! class_exists(ScannerGuardAgent::class)) {
        $this->markTestSkipped('The installed core has no agent heartbeats (2.1+).');
    }
});

it('hides the agents resource unless the app receives heartbeats', function () {
    expect(ScannerGuardAgentResource::canAccess())->toBeFalse();
});

it('lists agents with their status and filters online / offline', function () {
    config()->set('scanner-guard.http.server.enabled', true);

    $online = ScannerGuardAgent::create([
        'source' => 'web-1',
        'version' => '1.2.0',
        ...(Schema::hasColumn('scanner_guard_agents', 'os') ? ['os' => 'Ubuntu 22.04.5 LTS', 'addresses' => ['10.2.0.251', '203.0.113.5']] : []),
        'rules' => ['sshd', 'nginx'],
        'active_bans' => 7,
        'started_at' => now()->subDay(),
        'last_seen_at' => now()->subMinute(),
    ]);
    $offline = ScannerGuardAgent::create([
        'source' => 'web-2',
        'last_seen_at' => now()->subSeconds(ScannerGuardAgent::STALE_AFTER + 60),
    ]);

    expect(ScannerGuardAgentResource::canAccess())->toBeTrue();

    Livewire::test(ListScannerGuardAgents::class)
        ->assertCanSeeTableRecords([$online, $offline])
        ->assertTableColumnStateSet('status', true, $online)
        ->assertTableColumnStateSet('status', false, $offline)
        ->assertSee(['web-1', '1.2.0', 'sshd', 'nginx'])
        ->assertSee(Schema::hasColumn('scanner_guard_agents', 'os') ? ['Ubuntu 22.04.5 LTS', '10.2.0.251'] : [])
        ->filterTable('status', true)
        ->assertCanSeeTableRecords([$online])
        ->assertCanNotSeeTableRecords([$offline])
        ->filterTable('status', false)
        ->assertCanSeeTableRecords([$offline])
        ->assertCanNotSeeTableRecords([$online]);
});

it('shows every public IP a server answers on, and the one it leaves from', function () {
    if (! Schema::hasColumn('scanner_guard_agents', 'egress_ip')) {
        $this->markTestSkipped('The installed core has no egress IP (2.15+).');
    }
    config()->set('scanner-guard.http.server.enabled', true);
    config()->set('scanner-guard.inventory.public_ips', ['web-1' => ['198.51.100.10', '198.51.100.11']]);

    $agent = ScannerGuardAgent::create(['source' => 'web-1', 'public_ip' => '198.51.100.10', 'egress_ip' => '203.0.113.121', 'last_seen_at' => now()]);

    // Core 2.16+ reads the list from the config; before, the stored one only.
    $public = method_exists(ScannerGuard::class, 'agentPublicIps')
        ? ['198.51.100.10', '198.51.100.11']
        : ['198.51.100.10'];

    Livewire::test(ListScannerGuardAgents::class)
        ->assertTableColumnStateSet('public_ip', $public, $agent)
        ->assertTableColumnStateSet('egress_ip', '203.0.113.121', $agent)
        ->assertSee($public);
});
