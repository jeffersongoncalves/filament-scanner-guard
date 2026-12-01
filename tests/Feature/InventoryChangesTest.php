<?php

use Illuminate\Support\Facades\Schema;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentInventoryChanges\Pages\ListScannerGuardAgentInventoryChanges;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentInventoryChanges\ScannerGuardAgentInventoryChangeResource;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgent;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgentInventoryChange;
use Livewire\Livewire;

beforeEach(function () {
    if (! class_exists(ScannerGuardAgentInventoryChange::class)) {
        $this->markTestSkipped('The installed core has no inventory changes (2.23+).');
    }
});

function inventoryChange(string $source, array $attributes): ScannerGuardAgentInventoryChange
{
    $agent = ScannerGuardAgent::query()->firstOrCreate(['source' => $source], ['last_seen_at' => now()]);

    return ScannerGuardAgentInventoryChange::query()->create($attributes + ['agent_id' => $agent->id, 'changed_at' => now()]);
}

it('hides the inventory changes unless the app receives snapshots', function () {
    expect(ScannerGuardAgentInventoryChangeResource::canAccess())->toBeFalse();
});

it('hides the inventory changes until their migration ran', function () {
    config()->set('scanner-guard.http.server.enabled', true);
    Schema::drop((new ScannerGuardAgentInventoryChange)->getTable());

    expect(ScannerGuardAgentInventoryChangeResource::canAccess())->toBeFalse();
});

it('lists what changed on each server, newest first, read-only', function () {
    config()->set('scanner-guard.http.server.enabled', true);

    $upgrade = inventoryChange('web-01', ['kind' => 'service', 'name' => 'nginx', 'old_value' => '1.24.0', 'new_value' => '1.26.2']);
    $alias = inventoryChange('web-01', ['kind' => 'alias', 'name' => 'api.shop.test', 'old_value' => null, 'new_value' => 'shop.test', 'changed_at' => now()->subHour()]);
    $gone = inventoryChange('db-01', ['kind' => 'site', 'name' => 'old.test', 'old_value' => 'php (php7.4)', 'new_value' => null, 'changed_at' => now()->subDay()]);

    expect(ScannerGuardAgentInventoryChangeResource::canAccess())->toBeTrue()
        ->and(ScannerGuardAgentInventoryChangeResource::canCreate())->toBeFalse();

    Livewire::test(ListScannerGuardAgentInventoryChanges::class)
        ->assertCanSeeTableRecords([$upgrade, $alias, $gone], inOrder: true)
        ->assertTableColumnStateSet('agent.source', 'db-01', $gone)
        ->assertTableColumnStateSet('change', 'changed', $upgrade)
        ->assertTableColumnStateSet('change', 'added', $alias)
        ->assertTableColumnStateSet('change', 'removed', $gone)
        ->assertTableColumnFormattedStateSet('kind', 'Alias', $alias)
        ->filterTable('kind', 'service')
        ->assertCanSeeTableRecords([$upgrade])
        ->assertCanNotSeeTableRecords([$alias, $gone])
        ->resetTableFilters()
        ->filterTable('agent', $gone->agent_id)
        ->assertCanSeeTableRecords([$gone])
        ->assertCanNotSeeTableRecords([$upgrade, $alias])
        ->resetTableFilters()
        ->searchTable('nginx')
        ->assertCanSeeTableRecords([$upgrade])
        ->assertCanNotSeeTableRecords([$alias, $gone]);
});
