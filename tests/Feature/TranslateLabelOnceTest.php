<?php

use Filament\Actions\Action;
use Filament\Forms\Components\Component as FormComponent;
use Filament\Infolists\Components\Component as InfolistComponent;
use Filament\Tables\Actions\Action as TableAction;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\BaseFilter;
use Illuminate\Support\Facades\Schema;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgentResource\Pages\ListScannerGuardAgents;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBanResource\Pages\ListScannerGuardBans;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBanResource\Pages\ViewScannerGuardBan;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBlocklistResource\Pages\ManageScannerGuardBlocklist;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgent;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardBan;
use Livewire\Livewire;

/**
 * Runs $test with translateLabel() on for every column, filter, form and
 * infolist component and action, as an app's global defaults may do
 * (filament-sensible-defaults).
 */
function withGlobalTranslateLabel(Closure $test): void
{
    $on = fn ($component) => method_exists($component, 'translateLabel') ? $component->translateLabel() : null;

    Column::configureUsing($on, during: fn () => BaseFilter::configureUsing($on, during: fn () => FormComponent::configureUsing($on, during: fn () => InfolistComponent::configureUsing($on, during: fn () => Action::configureUsing($on, during: fn () => TableAction::configureUsing($on, during: $test))))));
}

it('renders its pages when the app translates every label again', function () {
    config()->set('scanner-guard.http.server.enabled', true);

    // An app with group files named like the plugin's one-word labels (lang/en/site.php...):
    // __('Site') then returns the whole file, an array, where a label must be a string.
    foreach (['Site', 'Reason', 'Hits', 'Active', 'Offense', 'Source', 'Path', 'Status', 'Rules', 'Version', 'Server', 'Group', 'Tags', 'Type', 'Value', 'Note'] as $word) {
        app('translator')->addLines(["{$word}.title" => "{$word} group file"], 'en');
    }
    expect(__('Site'))->toBeArray(); // the trap is set

    $ban = ScannerGuardBan::query()->create([
        'ip_hash' => 'h', 'reason' => 'web_attack', 'matched_value' => 'x', 'hit_count' => 3,
        'banned_at' => now(), 'expires_at' => now()->addDay(),
        ...(Schema::hasColumn('scanner_guard_bans', 'host') ? ['host' => 'shop.example.com'] : []),
    ]);
    ScannerGuardAgent::query()->create(['source' => 'web-1', 'last_seen_at' => now()]);

    withGlobalTranslateLabel(function () use ($ban): void {
        Livewire::test(ListScannerGuardBans::class)->assertOk()->assertSee(__('filament-scanner-guard::default.table.host'));
        Livewire::test(ViewScannerGuardBan::class, ['record' => $ban->getKey()])->assertOk();
        Livewire::test(ListScannerGuardAgents::class)->assertOk();
        Livewire::test(ManageScannerGuardBlocklist::class)->assertOk();
    });
});
