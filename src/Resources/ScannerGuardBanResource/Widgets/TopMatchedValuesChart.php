<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBanResource\Widgets;

use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardBan;

class TopMatchedValuesChart extends ScannerGuardChart
{
    public function getHeading(): ?string
    {
        return static::$heading ?? __('filament-scanner-guard::default.charts.top_matched_values');
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $rows = ScannerGuardBan::query()
            ->selectRaw('matched_value, SUM(hit_count) as total_hits')
            ->groupBy('matched_value')
            ->orderByDesc('total_hits')
            ->limit(10)
            ->get();

        return [
            'datasets' => [
                [
                    'label' => __('filament-scanner-guard::default.table.hit_count'),
                    'data' => $rows->pluck('total_hits')->map(fn ($value): int => (int) $value)->all(),
                ],
            ],
            'labels' => $rows->pluck('matched_value')->map(fn (string $value): string => mb_strimwidth($value, 0, 30, '…'))->all(),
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
