<?php

use Filament\Support\Facades\FilamentAsset;
use JeffersonGoncalves\Filament\ScannerGuard\Pages\FleetMapPage;
use JeffersonGoncalves\ScannerGuard\Jobs\NormalizeAgentSnapshot;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgent;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgentInventoryChange;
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

it('lists a service on IPv4 and IPv6 once, the services table keeps both binds', function () {
    mapServer('web-01', [
        'host' => ['hostname' => 'web-01', 'ips' => ['10.0.0.30'], 'role' => 'app'],
        'services' => [
            ['name' => 'nginx', 'port' => 80, 'bind' => '0.0.0.0'],
            ['name' => 'nginx', 'port' => 80, 'bind' => '::'],
            ['name' => 'redis-server', 'port' => 6379, 'bind' => '127.0.0.1'],
            ['name' => 'redis-server', 'port' => 6379, 'bind' => '::'],
        ],
    ]);

    $page = Livewire::test(FleetMapPage::class);
    $data = invade($page->instance())->getViewData();
    $node = collect($data['columns'])->flatten(1)->firstWhere('id', 'web-01');

    expect(collect($node['listening'])->map(fn (array $s): string => $s['name'].':'.$s['port'].($s['exposed'] ? ' exposed' : ''))->all())
        ->toBe(['nginx:80', 'redis-server:6379 exposed'])
        ->and(collect($data['graph'])->firstWhere('data.id', 'web-01')['data']['label'])->toContain('● 2')
        ->and($data['services'])->toHaveCount(4);
});

it('names the site of each worker from its folder', function () {
    mapServer('app-02', [
        'host' => ['hostname' => 'app-02', 'ips' => ['10.0.0.31'], 'role' => 'app'],
        'systems' => [
            ['domain' => 'locacao.test', 'root' => '/home/forge/locacao.test/current/public', 'stack' => 'laravel (php8.4)'],
            ['domain' => null, 'root' => '/home/forge/locacao.test/', 'stack' => 'queue'],
            ['domain' => null, 'root' => '/home/forge/locacao.test/releases/42', 'stack' => 'artisan'],
            ['domain' => null, 'root' => '/home/forge/sso/', 'stack' => 'horizon'],
        ],
    ]);

    $page = Livewire::test(FleetMapPage::class);
    $node = collect(invade($page->instance())->getViewData()['columns'])->flatten(1)->firstWhere('id', 'app-02');

    expect(collect($node['systems'])->whereNull('domain')->map(fn (array $s): string => $s['stack'].' · '.$s['site'])->values()->all())
        ->toBe(['queue · locacao.test', 'artisan · locacao.test', 'horizon · sso']);
    $page->assertSee(['queue', '· locacao.test', 'horizon', '· sso']);
});

it('says what each edge reaches, a database on any port', function () {
    mapServer('db-02', [
        'host' => ['hostname' => 'db-02', 'ips' => ['10.0.0.40'], 'role' => 'db'],
        'services' => [
            ['name' => 'mysqld', 'port' => 3310, 'bind' => '10.0.0.40', 'version' => '8.0.36'],
            ['name' => 'sshd', 'port' => 2200, 'bind' => '0.0.0.0'],
        ],
    ]);
    mapServer('app-04', [
        'host' => ['hostname' => 'app-04', 'ips' => ['10.0.0.41'], 'role' => 'app'],
        'dependencies' => [
            ['from' => 'shop.test', 'to_ip' => '10.0.0.40', 'to_port' => 3310, 'kind' => 'mysql'],
            ['from' => 'blog.test', 'to_ip' => '198.51.100.7', 'to_port' => 33061, 'kind' => 'mysql'],
            ['from' => 'rsync', 'to_ip' => '10.0.0.40', 'to_port' => 2200, 'kind' => 'tcp'],
            ['from' => 'php-fpm8.3', 'to_ip' => '198.51.100.8', 'to_port' => 5432, 'kind' => 'tcp'],
            ['from' => 'php-fpm8.3', 'to_ip' => '198.51.100.9', 'to_port' => 4444, 'kind' => 'tcp'],
        ],
    ]);

    $edges = collect(invade(Livewire::test(FleetMapPage::class)->instance())->getViewData()['graph'])->where('group', 'edges');

    expect($edges->map(fn (array $e): string => $e['data']['label'].' = '.($e['data']['what'] ?? '?'))->sort()->values()->all())->toBe([
        'PostgreSQL :5432 · 1 = PostgreSQL',
        'mysql :33061 · 1 = MySQL',
        'mysql :3310 · 1 = mysqld 8.0.36',
        'sshd :2200 · 1 = sshd',
        'tcp :4444 · 1 = ?',
    ])->and($edges->first()['data'])->toHaveKeys(['from', 'to', 'port', 'systems']);
});

it('groups the Cloudflare addresses into one node', function () {
    mapServer('app-03', [
        'host' => ['hostname' => 'app-03', 'ips' => ['10.0.0.32'], 'role' => 'app'],
        'dependencies' => [
            ['from' => 'php-fpm8.3', 'to_ip' => '104.18.10.251', 'to_port' => 443, 'kind' => 'http'],
            ['from' => 'php-fpm8.3', 'to_ip' => '2606:4700::6812:bfb', 'to_port' => 443, 'kind' => 'http'],
            ['from' => 'php-fpm8.3', 'to_ip' => '203.0.113.9', 'to_port' => 443, 'kind' => 'http'],
        ],
    ]);

    $page = Livewire::test(FleetMapPage::class);
    $data = invade($page->instance())->getViewData();
    $graph = collect($data['graph']);

    expect($graph->where('group', 'nodes')->pluck('data.id')->sort()->values()->all())->toBe(['app-03', 'external:203.0.113.9', FleetMapPage::CLOUDFLARE_NODE])
        ->and($graph->firstWhere('data.id', FleetMapPage::CLOUDFLARE_NODE)['data'])->toMatchArray(['label' => "Cloudflare\n2 IPs", 'type' => 'cloudflare'])
        ->and($graph->where('group', 'edges')->pluck('data.label', 'data.target')->all())->toBe([
            FleetMapPage::CLOUDFLARE_NODE => 'http :443 · 2',
            'external:203.0.113.9' => 'http :443 · 1',
        ])
        ->and(collect(collect($data['columns'])->flatten(1)->firstWhere('id', 'app-03')['outgoing'])->pluck('to')->all())
        ->toContain('Cloudflare · 104.18.10.251');
});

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
            ['to' => 'db-01', 'kind' => 'mysql', 'port' => 3306, 'count' => 1],
            ['to' => '203.0.113.9', 'kind' => 'http', 'port' => 443, 'count' => 1],
        ])
        ->and(collect($data['findings'])->pluck('severity')->all())->toBe(['critical', 'high', 'high'])
        ->and($data['services'])->toHaveCount(3);

    // The graph: a node per server or external IP, an edge per dependency between two of them.
    $nodes = collect($data['graph'])->where('group', 'nodes')->keyBy('data.id');
    $edges = collect($data['graph'])->where('group', 'edges')->pluck('data');

    expect($nodes->keys()->sort()->values()->all())->toBe(['app-01', 'db-01', 'external:203.0.113.9'])
        ->and($nodes['app-01']['data'])->toMatchArray(['label' => "app-01.internal\n10.0.0.10 · app\n● 2  ◆ 1", 'type' => 'server', 'severity' => 'high', 'stale' => false])
        ->and($nodes['db-01']['data'])->toMatchArray(['type' => 'server', 'severity' => 'critical'])
        ->and($nodes['external:203.0.113.9']['data'])->toMatchArray(['label' => '203.0.113.9', 'type' => 'external'])
        ->and($edges->map(fn (array $e): string => $e['source'].' > '.$e['target'].' '.$e['label'])->sort()->values()->all())->toBe([
            'app-01 > db-01 mysql :3306 · 1',
            'app-01 > external:203.0.113.9 http :443 · 1',
        ]);

    // The details panel of each server, then the findings and services.
    $page->assertSeeInOrder(['app-01.internal', '● nginx :443', '◆ shop.test', '→ db-01'])
        ->assertSeeInOrder(['mysqld listens on every address', 'MySQL 5.7 is out of support'])
        ->assertSee(['sg-map-cy', 'data-elements=', '0.0.0.0 port 9000', '5.7.42', 'sg-map-exposed', 'wire:poll.60s'], false)
        // Findings, then services, grouped per server and collapsed: one <details> each, none
        // open. The findings start with the worst server (db-01: critical), counted per severity.
        ->assertSeeInOrder([
            '<details class="sg-map-group">', 'db-01', '1 '.__('filament-scanner-guard::default.map.severities.critical'), '1 '.__('filament-scanner-guard::default.map.severities.high'),
            '<details class="sg-map-group">', 'app-01.internal',
            '<details class="sg-map-group">', 'app-01.internal', '<details class="sg-map-group">', 'db-01',
        ], false)
        ->assertDontSee('<details class="sg-map-group" open', false);
});

it('dims a stale server and says when its last snapshot arrived', function () {
    mapFleet();

    $this->travel(16)->minutes();

    $page = Livewire::test(FleetMapPage::class)
        ->assertSee(__('filament-scanner-guard::default.map.stale', ['time' => now()->subMinutes(16)->diffForHumans()]));

    expect(collect(invade($page->instance())->getViewData()['graph'])->where('group', 'nodes')->where('data.type', 'server')->pluck('data.stale')->unique()->all())
        ->toBe([true]);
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

it('counts the other names of a site, escaped', function () {
    if (! class_exists(ScannerGuardAgentInventoryChange::class)) {
        $this->markTestSkipped('The installed core keeps no aliases (2.23+).');
    }

    mapServer('web-01', ['systems' => [
        ['domain' => 'shop.test', 'root' => '/srv/shop', 'stack' => 'laravel', 'aliases' => ['www.shop.test', '"><svg onload=alert(4)>']],
    ]]);

    Livewire::test(FleetMapPage::class)
        ->assertSee('+2')
        ->assertSee('www.shop.test')
        ->assertDontSee('<svg onload', false);
});

it('registers its stylesheet and script, and Cytoscape only on request', function () {
    $scripts = collect(FilamentAsset::getScripts(['jeffersongoncalves/filament-scanner-guard']))->keyBy(fn ($script) => $script->getId());

    expect(FilamentAsset::getStyles(['jeffersongoncalves/filament-scanner-guard']))->toHaveCount(1)
        ->and($scripts->keys()->sort()->values()->all())->toBe(['cytoscape', 'filament-scanner-guard'])
        ->and($scripts['filament-scanner-guard']->isLoadedOnRequest())->toBeFalse()
        ->and($scripts['cytoscape']->isLoadedOnRequest())->toBeTrue()
        ->and(FilamentAsset::getScriptSrc('cytoscape', 'jeffersongoncalves/filament-scanner-guard'))->toContain('cytoscape');
});
