<?php

use Illuminate\Foundation\Auth\User;
use JeffersonGoncalves\Filament\ScannerGuard\Pages\FleetMapPage;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentResource\Pages\ListScannerGuardAgents;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardFindingMuteResource;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardFindingMuteResource\Pages\ManageScannerGuardFindingMutes;
use JeffersonGoncalves\Filament\ScannerGuard\ScannerGuardPlugin;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgent;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgentDependency;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgentFinding;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgentFindingHistory;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardFindingMute;
use Livewire\Livewire;

use function Livewire\invade;

beforeEach(function () {
    config()->set('scanner-guard.http.server.enabled', true);
    $this->actingAs(tap(new User, fn (User $u) => $u->forceFill(['id' => 1, 'name' => 'Ops'])));
});

it('mutes a finding from the panel, with a reason and an end, and takes it off at once', function () {
    mapFleet();

    Livewire::test(ManageScannerGuardFindingMutes::class)
        ->callAction('create', ['source' => 'db-01', 'pattern' => 'eol-mysql:*', 'reason' => 'Upgrade in Q1', 'expires_at' => now()->addMonth()->toDateTimeString()])
        ->assertHasNoActionErrors();

    $mute = ScannerGuardFindingMute::query()->sole();
    expect([$mute->source, $mute->pattern, $mute->reason, $mute->muted_by])->toBe(['db-01', 'eol-mysql:*', 'Upgrade in Q1', 'Ops'])
        ->and(ScannerGuardAgentFinding::query()->pluck('key')->sort()->values()->all())->toBe(['public-bind:mysqld:3306', 'public-bind:php-fpm8.3:9000']);

    // The next snapshot keeps it off.
    $this->travel(5)->minutes();
    mapServer('db-01', [
        'host' => ['hostname' => 'db-01', 'ips' => ['10.0.0.20'], 'role' => 'db'],
        'findings' => [['id' => 'eol-mysql:5.7', 'severity' => 'high', 'title' => 'MySQL 5.7 is out of support']],
    ]);
    expect(ScannerGuardAgentFinding::query()->where('key', 'eol-mysql:5.7')->exists())->toBeFalse();
});

it('refuses a mute without a reason or that already ended', function () {
    Livewire::test(ManageScannerGuardFindingMutes::class)
        ->callAction('create', ['source' => '*', 'pattern' => 'eol-php:*', 'reason' => '', 'expires_at' => now()->subDay()->toDateTimeString()])
        ->assertHasActionErrors(['reason' => 'required', 'expires_at']);
});

it('mutes a finding straight from the fleet map', function () {
    mapFleet();

    Livewire::test(FleetMapPage::class)
        ->assertSee('MySQL 5.7 is out of support')
        ->callAction('mute', ['reason' => 'Known, upgrade planned'], ['source' => 'db-01', 'key' => 'eol-mysql:5.7'])
        ->assertHasNoActionErrors()
        ->assertDontSee('MySQL 5.7 is out of support');

    $mute = ScannerGuardFindingMute::query()->sole();
    expect([$mute->source, $mute->pattern, $mute->muted_by])->toBe(['db-01', 'eol-mysql:5.7', 'Ops'])
        ->and($mute->expires_at?->isFuture())->toBeTrue();
});

it('lists the findings resolved in the last 30 days', function () {
    mapFleet(); // the server's first findings: the history starts here
    $this->travel(5)->minutes();
    mapServer('db-01', ['host' => ['hostname' => 'db-01', 'ips' => ['10.0.0.20'], 'role' => 'db'], 'findings' => []]);

    expect(ScannerGuardAgentFindingHistory::query()->whereNotNull('closed_at')->count())->toBe(2);

    Livewire::test(FleetMapPage::class)
        ->assertSee([__('filament-scanner-guard::default.map.resolved'), 'mysqld listens on every address']);
});

it('sets the public IPs of a server in the panel, and the map follows them', function () {
    mapServer('web-09', ['host' => ['hostname' => 'web-09', 'ips' => ['10.0.0.90'], 'role' => 'app']]);
    mapServer('app-09', ['dependencies' => [['from' => 'shop.test', 'to_ip' => '198.51.100.90', 'to_port' => 443, 'kind' => 'http']]]);
    $agent = ScannerGuardAgent::query()->where('source', 'web-09')->sole();

    Livewire::test(ListScannerGuardAgents::class)
        ->callTableAction('public_ips', $agent, ['public_ips' => ['198.51.100.90', '2001:0db8::90']])
        ->assertHasNoTableActionErrors();

    Livewire::test(ListScannerGuardAgents::class)
        ->assertTableColumnStateSet('public_ip', ['198.51.100.90', '2001:db8::90'], $agent->refresh());

    expect($agent->refresh()->public_ips)->toBe(['198.51.100.90', '2001:db8::90'])
        ->and(ScannerGuardAgentDependency::query()->sole()->target_agent_id)->toBe($agent->id);

    Livewire::test(ListScannerGuardAgents::class)
        ->callTableAction('public_ips', $agent, ['public_ips' => ['not-an-ip']])
        ->assertHasTableActionErrors();
});

it('leaves out an editor\'s remote server listening on the loopback', function () {
    mapServer('web-10', [
        'host' => ['hostname' => 'web-10', 'ips' => ['10.0.0.91'], 'role' => 'app'],
        'services' => [
            ['name' => 'code-a5b5009513', 'port' => 43901, 'bind' => '127.0.0.1'],
            ['name' => 'code-tunnel', 'port' => 8000, 'bind' => '0.0.0.0'],
            ['name' => 'nginx', 'port' => 80, 'bind' => '0.0.0.0'],
        ],
    ]);

    $data = invade(Livewire::test(FleetMapPage::class)->instance())->getViewData();

    expect(collect($data['services'])->pluck('name')->all())->toBe(['code-tunnel', 'nginx']);
});

it('groups the addresses of a provider set in the plugin into one node', function () {
    ScannerGuardPlugin::get()->mapProviders(['Client A' => ['198.51.100.0/24']]);
    mapServer('app-11', [
        'host' => ['hostname' => 'app-11', 'ips' => ['10.0.0.92'], 'role' => 'app'],
        'dependencies' => [
            ['from' => 'a.test', 'to_ip' => '198.51.100.7', 'to_port' => 3306, 'kind' => 'mysql'],
            ['from' => 'b.test', 'to_ip' => '198.51.100.8', 'to_port' => 3306, 'kind' => 'mysql'],
            ['from' => 'b.test', 'to_ip' => '203.0.113.9', 'to_port' => 3306, 'kind' => 'mysql'],
        ],
    ]);

    $graph = collect(invade(Livewire::test(FleetMapPage::class)->instance())->getViewData()['graph']);

    expect($graph->firstWhere('data.id', 'external:provider:client-a')['data'])->toMatchArray(['label' => "Client A\n2 IPs", 'type' => 'provider'])
        ->and($graph->where('group', 'edges')->pluck('data.label', 'data.target')->all())->toBe([
            'external:provider:client-a' => 'mysql :3306 · 2',
            'external:203.0.113.9' => 'mysql :3306 · 1',
        ]);
});

it('hides the mutes resource until the core migration ran', function () {
    expect(ScannerGuardFindingMuteResource::canAccess())->toBeTrue();

    config()->set('scanner-guard.http.server.enabled', false);
    expect(ScannerGuardFindingMuteResource::canAccess())->toBeFalse();
});
