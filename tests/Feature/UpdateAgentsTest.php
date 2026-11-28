<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use JeffersonGoncalves\Filament\ScannerGuard\Actions\UpdateAgentsAction;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentResource\Pages\ListScannerGuardAgents;
use JeffersonGoncalves\Filament\ScannerGuard\ScannerGuardPlugin;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgent;
use Livewire\Livewire;

beforeEach(function () {
    if (! defined(ScannerGuardAgent::class.'::RELEASE_VERSION')) {
        $this->markTestSkipped('The installed core has no agent updates (2.13+).');
    }
    config()->set('scanner-guard.http.server.enabled', true);
    Cache::forget('filament-scanner-guard.agent-release');
});

it('asks the chosen agents to update, the latest release filled in', function () {
    Http::fake([UpdateAgentsAction::RELEASES => Http::response(['tag_name' => '2.14.0'])]);
    $old = ScannerGuardAgent::create(['source' => 'web-1', 'version' => '2.13.0', 'last_seen_at' => now()]);
    $other = ScannerGuardAgent::create(['source' => 'web-2', 'version' => '2.13.0', 'last_seen_at' => now()]);

    expect(ScannerGuardPlugin::updatesAgents())->toBeTrue();

    // Filament 3's callAction() merges the data into the defaults (every agent): set the field outright.
    Livewire::test(ListScannerGuardAgents::class)
        ->mountAction('updateAgents')
        ->set('mountedActionsData.0.sources', ['web-1'])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified(__('filament-scanner-guard::default.agent_update.sent', ['count' => 1, 'version' => '2.14.0']));

    expect($old->refresh()->update_to)->toBe('2.14.0')
        ->and($other->refresh()->update_to)->toBeNull();
});

it('fills in the latest release', function () {
    Http::fake([UpdateAgentsAction::RELEASES => Http::response(['tag_name' => '2.14.0'])]);
    ScannerGuardAgent::create(['source' => 'web-1', 'version' => '2.13.0', 'last_seen_at' => now()]);

    Livewire::test(ListScannerGuardAgents::class)
        ->mountAction('updateAgents')
        ->assertActionDataSet(['version' => '2.14.0', 'sources' => ['web-1']]);
});

it('only takes a release version', function () {
    Http::fake([UpdateAgentsAction::RELEASES => Http::response(['tag_name' => '2.14.0'])]);
    ScannerGuardAgent::create(['source' => 'web-1', 'version' => '2.13.0', 'last_seen_at' => now()]);

    Livewire::test(ListScannerGuardAgents::class)
        ->callAction('updateAgents', ['version' => 'latest; rm -rf /', 'sources' => ['web-1']])
        ->assertHasActionErrors(['version']);

    expect(ScannerGuardAgent::query()->sole()->update_to)->toBeNull();
});

it('shows a pending update and a failed one', function () {
    ScannerGuardAgent::create(['source' => 'web-1', 'version' => '2.13.0', 'update_to' => '2.14.0', 'last_seen_at' => now()]);
    ScannerGuardAgent::create(['source' => 'web-2', 'version' => '2.13.0', 'update_to' => '2.14.0', 'update_error' => 'checksum mismatch', 'last_seen_at' => now()]);

    Livewire::test(ListScannerGuardAgents::class)
        ->assertSee(['→ 2.14.0', __('filament-scanner-guard::default.agent_update.failed'), 'checksum mismatch']);
});

it('keeps the latest release an hour from when it was fetched', function () {
    Http::fake([UpdateAgentsAction::RELEASES => Http::sequence()->push(['tag_name' => '2.14.0'])->push(['tag_name' => '2.15.0'])]);

    expect(UpdateAgentsAction::latestRelease())->toBe('2.14.0');
    $this->travel(59)->minutes();
    expect(UpdateAgentsAction::latestRelease())->toBe('2.14.0');
    $this->travel(2)->minutes();
    expect(UpdateAgentsAction::latestRelease())->toBe('2.15.0');
});

it('leaves the version empty when GitHub does not answer', function () {
    Http::fake([UpdateAgentsAction::RELEASES => Http::response('rate limited', 403)]);

    expect(UpdateAgentsAction::latestRelease())->toBeNull();
});

it('hides the action without the http server', function () {
    config()->set('scanner-guard.http.server.enabled', false);

    expect(ScannerGuardPlugin::updatesAgents())->toBeFalse();
});
