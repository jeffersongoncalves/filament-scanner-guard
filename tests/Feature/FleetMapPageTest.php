<?php

use Filament\Support\Facades\FilamentAsset;
use JeffersonGoncalves\Filament\ScannerGuard\Pages\FleetMapPage;
use JeffersonGoncalves\ScannerGuard\Jobs\NormalizeAgentSnapshot;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgent;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgentSnapshot;
use JeffersonGoncalves\ScannerGuard\Topology;
use Livewire\Livewire;

use function Livewire\invade;

beforeEach(function () {
    if (! class_exists(Topology::class)) {
        $this->markTestSkipped('The installed core has no inventory (2.12+).');
    }
    config()->set('scanner-guard.http.server.enabled', true);
});

/**
 * Stores and normalizes a snapshot of $source, as the core's snapshot endpoint does.
 */
function mapServer(string $source, array $payload): void
{
    $agent = ScannerGuardAgent::query()->firstOrCreate(['source' => $source], ['last_seen_at' => now()]);
    $agent->update(['snapshot_at' => now(), 'snapshot_interval' => 300]);

    $snapshot = ScannerGuardAgentSnapshot::query()->create([
        'agent_id' => $agent->id,
        'schema' => 'scanner-guard/snapshot@1',
        'collected_at' => now(),
        'payload' => array_replace([
            'host' => ['hostname' => $source, 'ips' => []],
            'services' => [],
            'systems' => [],
            'dependencies' => [],
            'findings' => [],
        ], $payload),
    ]);

    NormalizeAgentSnapshot::dispatchSync($snapshot->id);
}

function mapFleet(): void
{
    mapServer('app-01', [
        'host' => ['hostname' => 'app-01.internal', 'ips' => ['10.0.0.10'], 'role' => 'app', 'os' => 'Ubuntu 24.04.1 LTS'],
        'metrics' => ['cpu_pct' => 12.5, 'mem_pct' => 61, 'disk_pct' => 40, 'uptime_days' => 12],
        'services' => [
            ['name' => 'nginx', 'port' => 443, 'bind' => '0.0.0.0', 'version' => '1.24.0', 'manager' => 'systemd'],
            ['name' => 'php-fpm8.3', 'port' => 9000, 'bind' => '0.0.0.0', 'version' => '8.3.6', 'manager' => 'systemd'],
        ],
        'systems' => [['domain' => 'shop.test', 'root' => '/home/forge/shop.test/public', 'stack' => 'laravel (php8.3)']],
        'dependencies' => [
            ['from' => 'shop.test', 'to_ip' => '10.0.0.20', 'to_port' => 3306, 'kind' => 'mysql'],
            ['from' => 'php-fpm8.3', 'to_ip' => '203.0.113.9', 'to_port' => 443, 'kind' => 'http'],
        ],
        'findings' => [['id' => 'public-bind:php-fpm8.3:9000', 'severity' => 'high', 'title' => 'php-fpm8.3 listens on every address', 'evidence' => '0.0.0.0 port 9000']],
    ]);

    mapServer('db-01', [
        'host' => ['hostname' => 'db-01', 'ips' => ['10.0.0.20'], 'role' => 'db'],
        'services' => [['name' => 'mysqld', 'port' => 3306, 'bind' => '0.0.0.0', 'version' => '5.7.42']],
        'findings' => [
            ['id' => 'public-bind:mysqld:3306', 'severity' => 'critical', 'title' => 'mysqld listens on every address'],
            ['id' => 'eol-mysql:5.7', 'severity' => 'high', 'title' => 'MySQL 5.7 is out of support'],
        ],
    ]);
}

it('is hidden until the app receives snapshots', function () {
    config()->set('scanner-guard.http.server.enabled', false);

    expect(FleetMapPage::canAccess())->toBeFalse();
});

it('shows the cards, the servers by role, the findings and the services', function () {
    mapFleet();

    $page = Livewire::test(FleetMapPage::class)->assertOk();
    $data = invade($page->instance())->getViewData();

    expect($data['summary'])->toBe(['servers' => 2, 'systems' => 1, 'exposed_services' => 2, 'severe_findings' => 3])
        ->and(array_keys($data['columns']))->toBe(['app', 'db', 'external'])
        ->and(collect($data['columns']['app'])->pluck('id')->all())->toBe(['app-01'])
        ->and(collect($data['columns']['db'])->pluck('id')->all())->toBe(['db-01'])
        ->and($data['columns']['app'][0]['outgoing'])->toBe([
            ['to' => 'db-01', 'detail' => 'mysql :3306 · 1'],
            ['to' => __('filament-scanner-guard::default.map.externals', ['kind' => 'http']), 'detail' => '1 IP'],
        ])
        // The external IPs, one node per kind, listing them.
        ->and($data['columns']['external'])->toHaveCount(1)
        ->and($data['columns']['external'][0])->toMatchArray(['id' => 'externals:http', 'type' => 'externals', 'ips' => ['203.0.113.9' => ['ports' => '443', 'from' => 'app-01.internal']]])
        ->and($data['edges'])->toBe([
            ['from' => 'app-01', 'to' => 'db-01', 'label' => 'mysql :3306 · 1'],
            ['from' => 'app-01', 'to' => 'externals:http', 'label' => 'http · 1 IP'],
        ])
        // Exposed services first.
        ->and(collect($data['services'])->pluck('exposed')->all())->toBe([true, true, false])
        ->and(collect($data['findings'])->pluck('severity')->all())->toBe(['critical', 'high', 'high']);

    // A card holds counts, not lists: those are in its panel.
    $page->assertSeeInOrder([
        __('filament-scanner-guard::default.map.servers'),
        __('filament-scanner-guard::default.map.columns.app'),
        'app-01.internal',
        '● 2',
        '◆ 1',
        '⚠ 1',
        __('filament-scanner-guard::default.map.columns.db'),
        'db-01',
        __('filament-scanner-guard::default.map.columns.external'),
        __('filament-scanner-guard::default.map.externals', ['kind' => 'http']),
    ])
        ->assertSeeInOrder(['mysqld listens on every address', 'MySQL 5.7 is out of support'])
        ->assertSee(['● nginx :443', '◆ shop.test', '→ db-01', '203.0.113.9', '0.0.0.0 port 9000', '5.7.42'])
        ->assertSee(['sg-map-critical', 'sg-map-high', 'sg-map-exposed', 'wire:poll.60s', "tab === 'findings'", 'data-exposed="1"'], false);
});

it('dims a stale server and says when its last snapshot arrived', function () {
    mapFleet();

    $this->travel(16)->minutes();

    Livewire::test(FleetMapPage::class)
        ->assertSee('sg-map-stale', false)
        ->assertSee(__('filament-scanner-guard::default.map.stale', ['time' => now()->subMinutes(16)->diffForHumans()]));
});

it('says when no server sent a snapshot yet', function () {
    Livewire::test(FleetMapPage::class)
        ->assertSee(__('filament-scanner-guard::default.map.no_servers'))
        ->assertSee(__('filament-scanner-guard::default.map.no_findings'));
});

it('escapes what the agents send', function () {
    mapServer('<script>alert(1)</script>', [
        'host' => ['hostname' => '<img src=x onerror=alert(2)>', 'ips' => []],
        'findings' => [['id' => 'x', 'severity' => 'low', 'title' => '<b>bold</b>', 'evidence' => '"><svg onload=alert(3)>']],
    ]);

    Livewire::test(FleetMapPage::class)
        ->assertDontSee(['<script>alert(1)</script>', '<img src=x', '<b>bold</b>', '<svg onload'], false)
        ->assertSee('&lt;img src=x onerror=alert(2)&gt;', false);
});

it('registers its stylesheet and script', function () {
    expect(FilamentAsset::getStyles(['jeffersongoncalves/filament-scanner-guard']))->toHaveCount(1)
        ->and(FilamentAsset::getScripts(['jeffersongoncalves/filament-scanner-guard']))->toHaveCount(1);
});
