<?php

use Illuminate\Support\Facades\Schema;
use JeffersonGoncalves\Filament\ScannerGuard\Pages\FleetMapPage;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentResource\Pages\ListScannerGuardAgents;
use JeffersonGoncalves\Filament\ScannerGuard\ScannerGuardPlugin;
use JeffersonGoncalves\ScannerGuard\Jobs\NormalizeAgentSnapshot;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgent;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgentSnapshot;
use Livewire\Livewire;

use function Livewire\invade;

beforeEach(function () {
    if (! Schema::hasColumn('scanner_guard_agents', 'tags')) {
        $this->markTestSkipped('The installed core has no agent labels (2.13+).');
    }
    config()->set('scanner-guard.http.server.enabled', true);
});

it('sets an agent group and tags from the table', function () {
    $agent = ScannerGuardAgent::create(['source' => 'web-1', 'last_seen_at' => now()]);

    expect(ScannerGuardPlugin::labelsAgents())->toBeTrue();

    Livewire::test(ListScannerGuardAgents::class)
        ->callTableAction('labels', $agent, ['group' => 'Production', 'tags' => ['Forge', 'legacy']])
        ->assertHasNoTableActionErrors();

    expect($agent->refresh()->group)->toBe('Production')
        ->and($agent->tags)->toBe(['forge', 'legacy']);
});

it('sets the same group and tags on every selected agent, keeping their other tags', function () {
    $a = ScannerGuardAgent::create(['source' => 'web-1', 'group' => 'old', 'tags' => ['forge', 'php7'], 'last_seen_at' => now()]);
    $b = ScannerGuardAgent::create(['source' => 'web-2', 'tags' => ['legacy'], 'last_seen_at' => now()]);
    $c = ScannerGuardAgent::create(['source' => 'web-3', 'group' => 'other', 'last_seen_at' => now()]);

    Livewire::test(ListScannerGuardAgents::class)
        ->callTableBulkAction('labels', [$a, $b], ['group' => 'shop', 'add_tags' => ['Production'], 'remove_tags' => ['php7']])
        ->assertHasNoTableBulkActionErrors()
        ->assertNotified(trans_choice('filament-scanner-guard::default.agent_labels.bulk_saved', 2, ['count' => 2]));

    expect($a->refresh()->only(['group', 'tags']))->toBe(['group' => 'shop', 'tags' => ['forge', 'production']])
        ->and($b->refresh()->only(['group', 'tags']))->toBe(['group' => 'shop', 'tags' => ['legacy', 'production']])
        ->and($c->refresh()->group)->toBe('other');

    // A blank group keeps each one's; clear_group removes it.
    Livewire::test(ListScannerGuardAgents::class)
        ->callTableBulkAction('labels', [$a, $c], ['group' => '', 'add_tags' => ['eu']]);
    expect($a->refresh()->group)->toBe('shop')
        ->and($c->refresh()->only(['group', 'tags']))->toBe(['group' => 'other', 'tags' => ['eu']]);

    Livewire::test(ListScannerGuardAgents::class)
        ->callTableBulkAction('labels', [$a, $b], ['clear_group' => true, 'remove_tags' => ['production', 'forge', 'legacy']]);
    expect($a->refresh()->only(['group', 'tags']))->toBe(['group' => null, 'tags' => ['eu']])
        ->and($b->refresh()->only(['group', 'tags']))->toBe(['group' => null, 'tags' => null]);
});

it('groups the agents and filters them by group and tag', function () {
    $a = ScannerGuardAgent::create(['source' => 'web-1', 'group' => 'shop', 'tags' => ['forge'], 'public_ip' => '203.0.113.7', 'last_seen_at' => now()]);
    $b = ScannerGuardAgent::create(['source' => 'web-2', 'group' => 'blog', 'tags' => ['legacy'], 'last_seen_at' => now()]);
    $c = ScannerGuardAgent::create(['source' => 'web-3', 'last_seen_at' => now()]);

    Livewire::test(ListScannerGuardAgents::class)
        // Ungrouped until someone groups it.
        ->assertSee(['forge', '203.0.113.7'])
        ->assertDontSee(__('filament-scanner-guard::default.agent_labels.no_group'))
        ->set('tableGrouping', 'group')
        ->assertSee(['shop', 'blog', __('filament-scanner-guard::default.agent_labels.no_group')])
        ->set('tableGrouping', null)
        ->filterTable('group', 'shop')
        ->assertCanSeeTableRecords([$a])
        ->assertCanNotSeeTableRecords([$b, $c])
        ->resetTableFilters()
        ->filterTable('tag', 'legacy')
        ->assertCanSeeTableRecords([$b])
        ->assertCanNotSeeTableRecords([$a, $c]);
});

it('narrows the fleet map to a group', function () {
    foreach (['app-01' => 'shop', 'app-02' => 'blog'] as $source => $group) {
        $agent = ScannerGuardAgent::create(['source' => $source, 'group' => $group, 'last_seen_at' => now(), 'snapshot_at' => now()]);
        $snapshot = ScannerGuardAgentSnapshot::create(['agent_id' => $agent->id, 'schema' => 'scanner-guard/snapshot@1', 'collected_at' => now(), 'payload' => [
            'host' => ['hostname' => $source, 'ips' => []], 'services' => [], 'systems' => [], 'dependencies' => [], 'findings' => [],
        ]]);
        NormalizeAgentSnapshot::dispatchSync($snapshot->id);
    }

    $page = Livewire::test(FleetMapPage::class)->set('group', 'shop');
    $data = invade($page->instance())->getViewData();

    expect($data['summary']['servers'])->toBe(1)
        ->and($data['groups'])->toBe(['blog', 'shop'])
        ->and(collect($data['columns'])->flatten(1)->pluck('id')->all())->toBe(['app-01']);
});
