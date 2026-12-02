<?php

use Illuminate\Support\Facades\Schema;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentContainers\Pages\ListScannerGuardAgentContainers;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentContainers\ScannerGuardAgentContainerResource;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgent;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgentContainer;
use Livewire\Livewire;

beforeEach(function () {
    if (! class_exists(ScannerGuardAgentContainer::class)) {
        $this->markTestSkipped('The installed core has no containers (2.24+).');
    }
});

function agentContainer(string $source, array $attributes): ScannerGuardAgentContainer
{
    $agent = ScannerGuardAgent::query()->firstOrCreate(['source' => $source], ['last_seen_at' => now()]);

    return ScannerGuardAgentContainer::query()->create($attributes + ['agent_id' => $agent->id]);
}

it('hides the containers unless the app receives snapshots', function () {
    expect(ScannerGuardAgentContainerResource::canAccess())->toBeFalse();
});

it('hides the containers until their migration ran', function () {
    config()->set('scanner-guard.http.server.enabled', true);
    Schema::drop((new ScannerGuardAgentContainer)->getTable());

    expect(ScannerGuardAgentContainerResource::canAccess())->toBeFalse();
});

it('lists the containers of every server, read-only', function () {
    config()->set('scanner-guard.http.server.enabled', true);

    $api = agentContainer('ocr-python', ['name' => 'api', 'image' => 'ghcr.io/acme/api', 'version' => '1.4.2', 'state' => 'running', 'status' => 'Up 2 hours', 'ports' => '0.0.0.0:8000->8000/tcp', 'project' => 'ocr']);
    $redis = agentContainer('ocr-python', ['name' => 'redis', 'image' => 'redis', 'version' => '7.4', 'state' => 'running', 'status' => 'Up 2 hours', 'ports' => '127.0.0.1:6379->6379/tcp']);
    $old = agentContainer('web-01', ['name' => 'worker', 'image' => 'acme/worker', 'version' => 'latest', 'state' => 'exited', 'status' => 'Exited (0) 3 days ago']);

    expect(ScannerGuardAgentContainerResource::canAccess())->toBeTrue()
        ->and(ScannerGuardAgentContainerResource::canCreate())->toBeFalse();

    Livewire::test(ListScannerGuardAgentContainers::class)
        ->assertCanSeeTableRecords([$api, $redis, $old], inOrder: true)
        ->assertTableColumnStateSet('agent.source', 'web-01', $old)
        ->assertTableColumnStateSet('version', '1.4.2', $api)
        ->filterTable('state', 'exited')
        ->assertCanSeeTableRecords([$old])
        ->assertCanNotSeeTableRecords([$api, $redis])
        ->resetTableFilters()
        ->filterTable('agent', $old->agent_id)
        ->assertCanSeeTableRecords([$old])
        ->assertCanNotSeeTableRecords([$api, $redis])
        ->resetTableFilters()
        ->searchTable('redis')
        ->assertCanSeeTableRecords([$redis])
        ->assertCanNotSeeTableRecords([$api, $old]);
});
