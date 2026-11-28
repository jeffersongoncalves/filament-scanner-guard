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
        foreach ($map['nodes'] as $node) {
            $label[$node['id']] = $node['hostname'] ?? $node['ip'] ?? $node['id'];
        }

        $outgoing = [];
        foreach ($map['edges'] as $edge) {
            $outgoing[$edge['from']][] = [
                'to' => $edge['to'] === $edge['from'] ? __('filament-scanner-guard::default.map.itself') : ($label[$edge['to']] ?? $edge['to']),
                'kind' => $edge['kind'] ?? 'tcp',
                'port' => $edge['port'],
                'count' => $edge['systems_count'],
            ];
        }

        $findings = [];
        foreach ($map['findings'] as $finding) {
            $findings[$finding['server']][] = $finding;
        }

        $columns = array_fill_keys(array_keys(static::COLUMNS), []);
        $services = [];
        foreach ($map['nodes'] as $node) {
            $node['label'] = $label[$node['id']];
            $node['outgoing'] = $outgoing[$node['id']] ?? [];
            $node['findings'] = $findings[$node['id']] ?? [];
            $node['collected'] = $node['collected_at'] !== null
                ? Carbon::parse($node['collected_at'])->setTimezone(config('app.timezone'))
                : null;

            $column = 'app';
            foreach (static::COLUMNS as $name => $roles) {
                if (in_array($node['role'], $roles, true)) {
                    $column = $name;
                }
            }
            $columns[$column][] = $node;

            foreach ($node['services'] as $service) {
                $services[] = ['server' => $node['label']] + $service;
            }
        }

        return [
            'summary' => $map['summary'],
            'columns' => array_filter($columns),
            'graph' => static::graphElements($map, $label),
            'edges' => $map['edges'],
            'findings' => $map['findings'],
            'services' => $services,
            'labels' => $label,
            'groups' => $labels ? ScannerGuardAgentResource::groups() : [],
            'tags' => $labels ? ScannerGuardAgent::allTags() : [],
        ];
    }

    /**
     * The map as Cytoscape.js elements: a node per server or external IP, an
     * edge per dependency between two of them (a server's own services stay
     * in its details). Plain data, drawn as text by the graph.
     *
     * @param  array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>}  $map
     * @param  array<string, string>  $label
     * @return list<array{group: string, data: array<string, mixed>}>
     */
    public static function graphElements(array $map, array $label): array
    {
        $elements = [];

        foreach ($map['nodes'] as $node) {
            $server = $node['type'] === 'server';
            $sub = $server
                ? implode(' · ', array_filter([$node['ip'] ?? null, $node['role'] ?? null]))
                : null;
            $counts = $server
                ? trim(($node['services'] !== [] ? '● '.count($node['services']).'  ' : '').($node['systems'] !== [] ? '◆ '.count($node['systems']) : ''))
                : '';

            $elements[] = ['group' => 'nodes', 'data' => [
                'id' => $node['id'],
                'label' => implode("\n", array_filter([$label[$node['id']], $sub, $counts])),
                'type' => $server ? 'server' : 'external',
                'severity' => $node['worst_severity'],
                'stale' => $node['status'] === 'stale',
            ]];
        }

        foreach ($map['edges'] as $edge) {
            if ($edge['from'] === $edge['to'] || ! isset($label[$edge['from']], $label[$edge['to']])) {
                continue;
            }

            $kind = $edge['kind'] ?? 'tcp';
            $elements[] = ['group' => 'edges', 'data' => [
                // Topology groups edges by these four: stable across polls.
                'id' => $edge['from'].'>'.$edge['to'].':'.$kind.':'.$edge['port'],
                'source' => $edge['from'],
                'target' => $edge['to'],
                'kind' => $kind,
                'label' => $kind.' :'.$edge['port'].' · '.$edge['systems_count'],
                'weight' => (int) $edge['systems_count'],
            ]];
        }

        return $elements;
    }
}
