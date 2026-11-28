<?php

use Illuminate\Foundation\Auth\User;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentDiagnoses\ScannerGuardAgentDiagnosisResource;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardDiagnosisRequests\Pages\ListScannerGuardDiagnosisRequests;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardDiagnosisRequests\Pages\ViewScannerGuardDiagnosisRequest;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardDiagnosisRequests\ScannerGuardDiagnosisRequestResource;
use JeffersonGoncalves\ScannerGuard\Facades\ScannerGuard;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgent;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardDiagnosisRequest;
use Livewire\Livewire;

beforeEach(function () {
    if (! class_exists(ScannerGuardDiagnosisRequest::class)) {
        $this->markTestSkipped('The installed core has no diagnosis requests (2.11+).');
    }

    config()->set('scanner-guard.http.server.enabled', true);
    $this->actingAs((new User)->forceFill(['id' => 7, 'name' => 'Ana']));
});

it('lists one row per IP asked, in place of one per server', function () {
    expect(ScannerGuardDiagnosisRequestResource::canAccess())->toBeTrue()
        ->and(ScannerGuardAgentDiagnosisResource::canAccess())->toBeFalse();
});

it('records who asked and shows what each server answered', function () {
    ScannerGuardAgent::create(['source' => 'web-1', 'last_seen_at' => now()]);
    ScannerGuardAgent::create(['source' => 'web-2', 'last_seen_at' => now()]);

    Livewire::test(ListScannerGuardDiagnosisRequests::class)
        ->callAction('diagnoseIp', ['ip' => '203.0.113.9', 'sources' => ['web-1', 'web-2'], 'capture' => 0])
        ->assertHasNoActionErrors();

    $request = ScannerGuardDiagnosisRequest::query()->sole();
    $web1 = $request->diagnoses()->where('source', 'web-1')->sole();
    ScannerGuard::recordDiagnosis('web-1', $web1->id, "== verdict ==\n  BLOCKED on this server by: fail2ban\n<script>");

    expect($request->requested_by)->toBe('Ana')
        ->and(ScannerGuardDiagnosisRequestResource::blockedOn($request->fresh()))->toBe(['web-1']);

    Livewire::test(ListScannerGuardDiagnosisRequests::class)
        ->assertCanSeeTableRecords([$request])
        ->assertTableColumnStateSet('status', '1/2', $request)
        ->assertSee(['203.0.113.9', 'Ana'])
        ->assertTableActionHasUrl('view', ScannerGuardDiagnosisRequestResource::getUrl('view', ['record' => $request]), $request);

    // A page, one collapsed section per server with its status and verdict in the header.
    Livewire::test(ViewScannerGuardDiagnosisRequest::class, ['record' => $request->getKey()])
        ->assertOk()
        ->assertSeeInOrder(['web-1', 'Done · BLOCKED on this server by: fail2ban', 'web-2', 'Waiting'])
        ->assertSeeHtml('&lt;script&gt;')
        ->assertDontSeeHtml("\n<script>")
        ->assertSeeHtml('collapsed')
        ->assertSeeHtml('wire:poll.10s'); // web-2 has yet to answer

    ScannerGuard::recordDiagnosis('web-2', $request->diagnoses()->where('source', 'web-2')->sole()->id, "== verdict ==\n  Nothing on this server blocks it");

    Livewire::test(ViewScannerGuardDiagnosisRequest::class, ['record' => $request->getKey()])
        ->assertSee('Nothing on this server blocks it')
        ->assertDontSeeHtml('wire:poll.10s');
});

it('filters the requests by server', function () {
    ScannerGuard::requestDiagnosis('203.0.113.9', ['web-1']);
    ScannerGuard::requestDiagnosis('203.0.113.10', ['web-2']);
    [$first, $second] = ScannerGuardDiagnosisRequest::query()->orderBy('id')->get();

    Livewire::test(ListScannerGuardDiagnosisRequests::class)
        ->filterTable('source', 'web-2')
        ->assertCanSeeTableRecords([$second])
        ->assertCanNotSeeTableRecords([$first]);
});
