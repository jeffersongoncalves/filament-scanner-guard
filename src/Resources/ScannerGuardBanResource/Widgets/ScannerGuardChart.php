<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBanResource\Widgets;

use Leandrocfe\FilamentApexCharts\Widgets\ApexChartWidget;

/**
 * The metrics page charts, drawn by ApexCharts. Each widget returns its
 * series in getData(); this class turns them into the ApexCharts options.
 */
abstract class ScannerGuardChart extends ApexChartWidget
{
    protected static ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 1;

    /** ApexCharts chart type: bar or donut. */
    abstract protected function getType(): string;

    /**
     * @return array{labels: list<string>, datasets: list<array{label?: string, data: list<int>}>}
     */
    abstract protected function getData(): array;

    /**
     * Extra ApexCharts options, merged over the defaults.
     *
     * @return array<string, mixed>
     */
    protected function getChartOptions(): array
    {
        return [];
    }

    protected function getChartId(): ?string
    {
        // Stable across renders, so Livewire morphs the same chart instead of a new one.
        return static::$chartId ?? 'scannerGuard'.class_basename(static::class);
    }

    protected function getOptions(): array
    {
        $data = $this->getData();

        $series = $this->getType() === 'donut'
            ? ['series' => $data['datasets'][0]['data'] ?? [], 'labels' => $data['labels']]
            : [
                'series' => array_map(fn (array $set): array => ['name' => $set['label'] ?? '', 'data' => $set['data']], $data['datasets']),
                'xaxis' => ['categories' => $data['labels']],
            ];

        return array_replace_recursive(
            [
                'chart' => ['type' => $this->getType(), 'height' => 300, 'toolbar' => ['show' => false]],
                'dataLabels' => ['enabled' => false],
                'legend' => ['position' => 'bottom'],
            ],
            $series,
            $this->getChartOptions(),
        );
    }
}
