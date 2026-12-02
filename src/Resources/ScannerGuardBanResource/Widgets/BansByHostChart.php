<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBanResource\Widgets;

use JeffersonGoncalves\Filament\ScannerGuard\ScannerGuardPlugin;
use JeffersonGoncalves\ScannerGuard\ScannerGuard;

/**
 * Which sites are attacked (core 2.19+, its add_host migration): bans per
 * host over the plugin's chart window, the 15 most attacked.
 */
class BansByHostChart extends ScannerGuardChart
{
    public static function canView(): bool
    {
        return ScannerGuardPlugin::storesBanHost();
    }

    public function getHeading(): ?string
    {
        return static::$heading ?? __('filament-scanner-guard::default.charts.bans_by_host');
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $hosts = app(ScannerGuard::class)->bansByHost(ScannerGuardPlugin::get()->getChartDays(), 15);

        return [
            'datasets' => [
                [
                    'label' => __('filament-scanner-guard::default.charts.bans'),
                    'data' => array_values($hosts),
                ],
            ],
            'labels' => array_map(fn (string $host): string => mb_strimwidth($host, 0, 40, '…'), array_keys($hosts)),
        ];
    }

    protected function getChartOptions(): array
    {
        return [
            'plotOptions' => ['bar' => ['horizontal' => true]],
            'legend' => ['show' => false],
        ];
    }
}
