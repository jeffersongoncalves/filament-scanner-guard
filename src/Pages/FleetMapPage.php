<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use JeffersonGoncalves\Filament\ScannerGuard\Concerns\HasPluginNavigationGroup;
use JeffersonGoncalves\Filament\ScannerGuard\Resources\ScannerGuardAgents\ScannerGuardAgentResource;
use JeffersonGoncalves\Filament\ScannerGuard\ScannerGuardPlugin;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgent;
use JeffersonGoncalves\ScannerGuard\Topology;
use Livewire\Attributes\Url;

/**
 * The fleet map (core 2.12+): the servers that send snapshots in columns by
 * role, what runs on each, what they depend on, and every finding. Polled
 * every 60s. Only for a central app that received snapshots.
 */
class FleetMapPage extends Page
{
    use HasPluginNavigationGroup;

    /** Columns, left to right; a role not listed goes to the first. */
    public const COLUMNS = [
        'app' => ['app', 'legacy'],
        'worker' => ['worker'],
        'db' => ['db'],
        'external' => ['external'],
    ];

    /** Narrow the map to a group or a tag (core 2.13+ labels), kept in the URL. */
    #[Url]
    public ?string $group = null;

    #[Url]
    public ?string $tag = null;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected string $view = 'filament-scanner-guard::pages.fleet-map';

    protected Width|string|null $maxContentWidth = Width::Full;

    public static function getSlug(?Panel $panel = null): string
    {
        return 'scanner-guard-map';
    }

    public static function canAccess(): bool
    {
        return ScannerGuardPlugin::receivesSnapshots() && parent::canAccess();
    }

    public function getTitle(): string
    {
        return __('filament-scanner-guard::default.map.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('filament-scanner-guard::default.map.title');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $labels = ScannerGuardPlugin::labelsAgents();
        // filled(), not ?:, so a group or tag named "0" still filters.
        $map = $labels
            ? app(Topology::class)->build(filled($this->group) ? $this->group : null, filled($this->tag) ? $this->tag : null)
            : app(Topology::class)->build();

        $label = [];
        $type = [];
        foreach ($map['nodes'] as $node) {
            $label[$node['id']] = $node['hostname'] ?? $node['ip'] ?? $node['id'];
            $type[$node['id']] = $node['type'];
        }

        // External IPs become one node per kind (http, smtp...), listing their IPs:
        // a fleet talks to dozens of them, one card each drowned the servers.
        $externals = [];
        $edges = [];
        $outgoing = [];
        foreach ($map['edges'] as $edge) {
            $kind = $edge['kind'] ?? 'tcp';

            if ($edge['to'] === $edge['from']) {
                $outgoing[$edge['from']][] = ['to' => __('filament-scanner-guard::default.map.itself'), 'detail' => "{$kind} :{$edge['port']}"];

                continue; // on the server itself: listed in its panel, never drawn
            }

            if (($type[$edge['to']] ?? 'external') === 'external') {
                $group = 'externals:'.$kind;
                $ip = $label[$edge['to']] ?? $edge['to'];
                $externals[$group] ??= ['id' => $group, 'type' => 'externals', 'kind' => $kind, 'ips' => []];
                $externals[$group]['ips'][$ip]['ports'][$edge['port']] = true;
                $externals[$group]['ips'][$ip]['from'][$label[$edge['from']] ?? $edge['from']] = true;

                $key = $edge['from']."\0".$group;
                $edges[$key] ??= ['from' => $edge['from'], 'to' => $group, 'ips' => []];
                $edges[$key]['ips'][$ip] = true;

                continue;
            }

            $edges[] = ['from' => $edge['from'], 'to' => $edge['to'], 'label' => "{$kind} :{$edge['port']} · {$edge['systems_count']}"];
            $outgoing[$edge['from']][] = ['to' => $label[$edge['to']] ?? $edge['to'], 'detail' => "{$kind} :{$edge['port']} · {$edge['systems_count']}"];
        }

        foreach ($edges as $key => $edge) {
            if (isset($edge['ips'])) {
                $kind = $externals[$edge['to']]['kind'];
                $count = trans_choice('filament-scanner-guard::default.map.ips', count($edge['ips']), ['count' => count($edge['ips'])]);
                $edges[$key] = ['from' => $edge['from'], 'to' => $edge['to'], 'label' => "{$kind} · {$count}"];
                $outgoing[$edge['from']][] = ['to' => __('filament-scanner-guard::default.map.externals', ['kind' => $kind]), 'detail' => $count];
            }
        }

        $findings = [];
        foreach ($map['findings'] as $finding) {
            $findings[$finding['server']][] = $finding;
        }

        $columns = array_fill_keys(array_keys(static::COLUMNS), []);
        $services = [];
        foreach ($map['nodes'] as $node) {
            if ($node['type'] === 'external') {
                continue; // folded into the per-kind nodes above
            }

            $node['label'] = $label[$node['id']];
            $node['outgoing'] = $outgoing[$node['id']] ?? [];
            $node['findings'] = $findings[$node['id']] ?? [];
            $node['exposed'] = count(array_filter($node['services'], fn (array $s): bool => $s['exposed']));
            $node['collected'] = $node['collected_at'] !== null
                ? Carbon::parse($node['collected_at'])->setTimezone(config('app.timezone'))
                : null;

            $column = $node['type'] === 'filtered' ? 'external' : 'app';
            foreach (static::COLUMNS as $name => $roles) {
                if ($node['type'] === 'server' && in_array($node['role'], $roles, true)) {
                    $column = $name;
                }
            }
            $columns[$column][] = $node;

            foreach ($node['services'] as $service) {
                $services[] = ['server' => $node['label']] + $service;
            }
        }

        ksort($externals);
        foreach ($externals as $group) {
            ksort($group['ips']);
            $group['label'] = __('filament-scanner-guard::default.map.externals', ['kind' => $group['kind']]);
            $group['ips'] = array_map(fn (array $ip): array => [
                'ports' => implode(', ', array_keys($ip['ports'])),
                'from' => implode(', ', array_keys($ip['from'])),
            ], $group['ips']);
            $columns['external'][] = $group;
        }

        // Worst first, then exposed, so the services that matter lead the table.
        usort($services, fn (array $a, array $b): int => [$b['exposed'], $a['server'], $a['port'] ?? 0] <=> [$a['exposed'], $b['server'], $b['port'] ?? 0]);

        return [
            'summary' => $map['summary'],
            'columns' => array_filter($columns),
            'edges' => array_values($edges),
            'findings' => $map['findings'],
            'services' => $services,
            'labels' => $label,
            'groups' => $labels ? ScannerGuardAgentResource::groups() : [],
            'tags' => $labels ? ScannerGuardAgent::allTags() : [],
        ];
    }
}
