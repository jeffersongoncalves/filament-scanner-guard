<?php

use JeffersonGoncalves\Filament\ScannerGuard\Pages\MetricsPage;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBanResource;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBanResource\Pages\ListScannerGuardBans;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBanResource\Pages\ViewScannerGuardBan;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBanResource\Widgets\BansByReasonChart;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBanResource\Widgets\BansPerDayChart;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBanResource\Widgets\TopMatchedValuesChart;
use JeffersonGoncalves\Filament\ScannerGuard\ScannerGuardPlugin;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardBan;
use Livewire\Livewire;

use function Livewire\invade;

function chartData(string $widget): array
{
    return invade(Livewire::test($widget)->assertOk()->instance())->getData();
}

function chartOptions(string $widget): array
{
    return Livewire::test($widget)->assertOk()->get('options');
}

it('shows the charts on the metrics page', function () {
    Livewire::test(MetricsPage::class)
        ->assertOk()
        ->assertSeeLivewire(BansPerDayChart::class)
        ->assertSeeLivewire(BansByReasonChart::class)
        ->assertSeeLivewire(TopMatchedValuesChart::class);
});

it('counts bans per day over the last 14 days', function () {
    createBan(['banned_at' => now()->subDays(2)]);
    createBan(['banned_at' => now()->subDays(2)]);
    createBan();
    createBan(['banned_at' => now()->subDays(30)]);

    $data = chartData(BansPerDayChart::class);

    expect($data['labels'])->toHaveCount(14)
        ->and($data['datasets'][0]['data'])->toHaveCount(14)
        ->and($data['datasets'][0]['data'][11])->toBe(2)
        ->and($data['datasets'][0]['data'][13])->toBe(1)
        ->and(array_sum($data['datasets'][0]['data']))->toBe(3);
});

it('stacks the bans of each day by reason, most frequent first', function () {
    createBan(['reason' => 'web_attack', 'banned_at' => now()->subDays(1)]);
    createBan(['reason' => 'web_attack', 'banned_at' => now()->subDays(1)]);
    createBan(['reason' => 'web_attack']);
    createBan(['reason' => 'ssh_bruteforce', 'banned_at' => now()->subDays(1)]);
    createBan(['reason' => 'ssh_bruteforce']);
    createBan(['banned_at' => now()->subDays(3)]); // scanner_path

    $data = chartData(BansPerDayChart::class);
    $series = collect($data['datasets'])->mapWithKeys(fn (array $set): array => [$set['label'] => array_slice($set['data'], -4)])->all();

    expect(array_keys($series))->toBe(['web_attack', 'ssh_bruteforce', __('filament-scanner-guard::default.reason.scanner_path')])
        ->and($series['web_attack'])->toBe([0, 0, 2, 1])
        ->and($series['ssh_bruteforce'])->toBe([0, 0, 1, 1])
        ->and($series[__('filament-scanner-guard::default.reason.scanner_path')])->toBe([1, 0, 0, 0])
        ->and(chartOptions(BansPerDayChart::class)['chart']['stacked'])->toBeTrue();
});

it('renders the charts as ApexCharts options', function () {
    createBan(['reason' => 'web_attack']);
    createBan(['reason' => 'ssh_bruteforce']);

    $bar = chartOptions(BansPerDayChart::class);
    $donut = chartOptions(BansByReasonChart::class);
    $horizontal = chartOptions(TopMatchedValuesChart::class);

    expect($bar['chart']['type'])->toBe('bar')
        ->and(collect($bar['series'])->pluck('name')->all())->toBe(['ssh_bruteforce', 'web_attack'])
        ->and($bar['xaxis']['categories'])->toHaveCount(14)
        ->and($donut['chart']['type'])->toBe('donut')
        ->and($donut['series'])->toBe([1, 1])
        ->and($donut['labels'])->toBe(['ssh_bruteforce', 'web_attack'])
        ->and($horizontal['plotOptions']['bar']['horizontal'])->toBeTrue()
        ->and(filament()->getDefaultPanel()->hasPlugin('filament-apex-charts'))->toBeTrue();
});

it('draws no series without bans', function () {
    $data = chartData(BansPerDayChart::class);

    expect($data['labels'])->toHaveCount(14)
        ->and($data['datasets'])->toBe([]);
});

it('keeps past days on the chart after purging expired bans', function () {
    createBan(['banned_at' => now()->subDays(5), 'expires_at' => now()->subDays(4)]);
    createBan(['banned_at' => now()->subDays(5), 'expires_at' => now()->subDays(4)]);
    // Recorded before ban-time counting: the purge must reconcile it first.
    createBan(['banned_at' => now()->subDays(3), 'expires_at' => now()->subDays(2)], countStats: false);
    createBan();

    $before = chartData(BansPerDayChart::class)['datasets'][0]['data'];

    Livewire::test(ListScannerGuardBans::class)->callAction('purgeExpired');

    $after = chartData(BansPerDayChart::class)['datasets'][0]['data'];

    expect(ScannerGuardBan::count())->toBe(1)
        ->and($after[8])->toBe(2)
        ->and($after[10])->toBe(1)
        ->and($after[13])->toBe(1)
        ->and($before[8])->toBe(2);
});

it('keeps past days on the chart after unbanning', function () {
    $single = createBan(['banned_at' => now()->subDays(4)]);
    $bulk = [createBan(['banned_at' => now()->subDays(2)]), createBan(['banned_at' => now()->subDays(2)])];

    Livewire::test(ViewScannerGuardBan::class, ['record' => $single->getKey()])->callAction('unban');
    Livewire::test(ListScannerGuardBans::class)->callTableBulkAction('unban', $bulk);

    $data = chartData(BansPerDayChart::class)['datasets'][0]['data'];

    expect(ScannerGuardBan::count())->toBe(0)
        ->and($data[9])->toBe(1)
        ->and($data[11])->toBe(2);
});

it('uses the plugin chart window', function () {
    $plugin = ScannerGuardPlugin::get()->chartDays(7);

    createBan(['banned_at' => now()->subDays(6)]);

    $data = chartData(BansPerDayChart::class);

    expect($data['labels'])->toHaveCount(7)
        ->and($data['datasets'][0]['data'])->toBe([1, 0, 0, 0, 0, 0, 0]);

    $plugin->chartDays(14);
});

it('groups bans by reason', function () {
    createBan(['reason' => ScannerGuardBan::REASON_SCANNER_PATH]);
    createBan(['reason' => ScannerGuardBan::REASON_SCANNER_PATH]);
    createBan(['reason' => ScannerGuardBan::REASON_ASN]);

    $data = chartData(BansByReasonChart::class);

    expect($data['datasets'][0]['data'])->toBe([2, 1])
        ->and($data['labels'])->toBe([
            __('filament-scanner-guard::default.reason.scanner_path'),
            __('filament-scanner-guard::default.reason.asn_blocklist'),
        ]);
});

it('charts reasons forwarded by agents', function () {
    createBan(['reason' => 'ssh_bruteforce']);

    $data = chartData(BansByReasonChart::class);

    expect($data['labels'])->toBe(['ssh_bruteforce'])
        ->and($data['datasets'][0]['data'])->toBe([1]);
});

it('labels unknown reasons with their raw value', function () {
    expect(ScannerGuardBanResource::reasonLabel('ssh_bruteforce'))->toBe('ssh_bruteforce')
        ->and(ScannerGuardBanResource::reasonLabel(ScannerGuardBan::REASON_SCANNER_PATH))
        ->toBe(__('filament-scanner-guard::default.reason.scanner_path'));
});

it('lists top matched values ordered by total hits', function () {
    createBan(['matched_value' => 'xmlrpc.php', 'hit_count' => 4]);
    createBan(['matched_value' => 'wp-login.php', 'hit_count' => 6]);
    createBan(['matched_value' => 'wp-login.php', 'hit_count' => 4]);

    $data = chartData(TopMatchedValuesChart::class);

    expect($data['labels'])->toBe(['wp-login.php', 'xmlrpc.php'])
        ->and($data['datasets'][0]['data'])->toBe([10, 4]);
});
