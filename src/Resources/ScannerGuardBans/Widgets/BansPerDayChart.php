<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBans\Widgets;

use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardBans\Tables\ScannerGuardBansTable;
use JeffersonGoncalves\Filament\ScannerGuard\ScannerGuardPlugin;
use JeffersonGoncalves\ScannerGuard\Facades\ScannerGuard;

class BansPerDayChart extends ChartWidget
{
    /** Cycled through the reasons, most frequent first. */
    protected const COLORS = ['#ef4444', '#f59e0b', '#3b82f6', '#10b981', '#8b5cf6', '#ec4899', '#14b8a6', '#64748b'];

    protected ?string $heading = null;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    public function getHeading(): ?string
    {
        return $this->heading ?? __('filament-scanner-guard::default.charts.bans_per_day', [
            'days' => ScannerGuardPlugin::get()->getChartDays(),
        ]);
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * One stacked bar per day, one color per reason (ssh_bruteforce,
     * web_attack, scanner_path...): the bar's height is the day's total.
     */
    protected function getData(): array
    {
        // Daily stats are counted at ban time, so purging or unbanning rows
        // doesn't erase past days from the chart.
        $stats = ScannerGuard::dailyStats(ScannerGuardPlugin::get()->getChartDays());

        // Every reason of the window, not a fixed list: agents send free-form rule names.
        $totals = [];
        foreach ($stats as $day) {
            foreach ($day['reason_stats'] as $reason => $count) {
                $totals[$reason] = ($totals[$reason] ?? 0) + $count;
            }
        }
        uksort($totals, fn (string $a, string $b): int => [$totals[$b], $a] <=> [$totals[$a], $b]);

        $datasets = [];
        foreach (array_keys($totals) as $i => $reason) {
            $color = static::COLORS[$i % count(static::COLORS)];
            $datasets[] = [
                'label' => ScannerGuardBansTable::reasonLabel((string) $reason),
                'data' => $stats->map(fn (array $day): int => (int) ($day['reason_stats'][$reason] ?? 0))->all(),
                'backgroundColor' => $color,
                'borderColor' => $color,
                'stack' => 'bans',
            ];
        }

        return [
            'datasets' => $datasets,
            'labels' => $stats->map(fn (array $day): string => Carbon::parse($day['date'])->translatedFormat('M d'))->all(),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'scales' => [
                'x' => ['stacked' => true],
                'y' => ['stacked' => true, 'beginAtZero' => true, 'ticks' => ['precision' => 0]],
            ],
            'plugins' => ['legend' => ['display' => true]],
        ];
    }
}
