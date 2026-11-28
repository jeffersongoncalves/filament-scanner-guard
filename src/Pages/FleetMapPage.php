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
use Symfony\Component\HttpFoundation\IpUtils;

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
            if ($node['type'] !== 'server' && static::isCloudflare($node['ip'] ?? null)) {
                $label[$node['id']] = 'Cloudflare · '.$node['ip'];
            }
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
            $node['listening'] = static::listening($node['services']);
            $node['systems'] = static::withSites($node['systems']);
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
     * A server's services once per name and port: one listening on IPv4 and
     * IPv6 (0.0.0.0 and ::) is two rows from the agent but one service.
     * Exposed when any of its binds is.
     *
     * @param  list<array<string, mixed>>  $services
     * @return list<array<string, mixed>>
     */
    public static function listening(array $services): array
    {
        $unique = [];
        foreach ($services as $service) {
            $key = $service['name'].'|'.($service['port'] ?? '');
            if (isset($unique[$key])) {
                $unique[$key]['exposed'] = $unique[$key]['exposed'] || $service['exposed'];
            } else {
                $unique[$key] = $service;
            }
        }

        return array_values($unique);
    }

    /**
     * Names the site a worker (a supervisor program: queue, horizon, artisan)
     * belongs to, from its folder: the domain of the site in the same project
     * folder on that server, or else the folder's name. Sites keep theirs.
     *
     * @param  list<array<string, mixed>>  $systems
     * @return list<array<string, mixed>>
     */
    public static function withSites(array $systems): array
    {
        $domains = [];
        foreach ($systems as $system) {
            if (($system['domain'] ?? null) !== null && ($system['root'] ?? null) !== null) {
                $domains[static::projectDir($system['root'])] ??= $system['domain'];
            }
        }

        foreach ($systems as $i => $system) {
            if (($system['domain'] ?? null) === null && ($system['root'] ?? null) !== null) {
                $dir = static::projectDir($system['root']);
                $systems[$i]['site'] = $domains[$dir] ?? (basename($dir) ?: $system['root']);
            }
        }

        return $systems;
    }

    /**
     * A site or worker folder without its deploy parts: /home/forge/x/current/public
     * and /home/forge/x/releases/123 are /home/forge/x.
     */
    public static function projectDir(string $root): string
    {
        $dir = rtrim(str_replace('\\', '/', $root), '/');

        return (string) preg_replace('#(/releases/[^/]+|/current|/public)+$#', '', $dir);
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

        // Every Cloudflare address is one node: they are its edge, shared by
        // thousands of sites, not servers of their own.
        $cloudflare = [];
        foreach ($map['nodes'] as $node) {
            if ($node['type'] !== 'server' && static::isCloudflare($node['ip'] ?? null)) {
                $cloudflare[$node['id']] = $node['ip'];
            }
        }
        $target = fn (string $id): string => isset($cloudflare[$id]) ? static::CLOUDFLARE_NODE : $id;

        if ($cloudflare !== []) {
            $elements[] = ['group' => 'nodes', 'data' => [
                'id' => static::CLOUDFLARE_NODE,
                'label' => "Cloudflare\n".count($cloudflare).' IP'.(count($cloudflare) > 1 ? 's' : ''),
                'type' => 'cloudflare',
                'severity' => null,
                'stale' => false,
            ]];
        }

        foreach ($map['nodes'] as $node) {
            if (isset($cloudflare[$node['id']])) {
                continue;
            }
            $server = $node['type'] === 'server';
            $sub = $server
                ? implode(' · ', array_filter([$node['ip'] ?? null, $node['role'] ?? null]))
                : null;
            $counts = $server
                ? trim(($node['services'] !== [] ? '● '.count(static::listening($node['services'])).'  ' : '').($node['systems'] !== [] ? '◆ '.count($node['systems']) : ''))
                : '';

            $elements[] = ['group' => 'nodes', 'data' => [
                'id' => $node['id'],
                'label' => implode("\n", array_filter([$label[$node['id']], $sub, $counts])),
                'type' => $server ? 'server' : 'external',
                'severity' => $node['worst_severity'],
                'stale' => $node['status'] === 'stale',
            ]];
        }

        // What listens on each port of our own servers: names what an edge reaches there.
        $listening = [];
        foreach ($map['nodes'] as $node) {
            foreach ($node['services'] as $service) {
                if (($service['port'] ?? null) !== null) {
                    $listening[$node['id']][(int) $service['port']] ??= trim($service['name'].' '.($service['version'] ?? ''));
                }
            }
        }

        $edges = [];
        foreach ($map['edges'] as $edge) {
            if ($edge['from'] === $edge['to'] || ! isset($label[$edge['from']], $label[$edge['to']])) {
                continue;
            }

            $kind = $edge['kind'] ?? 'tcp';
            $to = $target($edge['to']);
            // Topology groups edges by these four: stable across polls. Several Cloudflare
            // addresses on the same kind and port add up into one arrow.
            $id = $edge['from'].'>'.$to.':'.$kind.':'.$edge['port'];
            $edges[$id] ??= [
                'source' => $edge['from'],
                'target' => $to,
                'kind' => $kind,
                'port' => (int) $edge['port'],
                // The service seen there, else the kind the agent read from the site's config
                // (a MySQL on any port), else the usual service of a plain tcp port.
                'what' => $listening[$edge['to']][(int) $edge['port']]
                    ?? ($kind === 'tcp' ? static::PORTS[(int) $edge['port']] ?? null : static::KINDS[$kind] ?? $kind),
                'weight' => 0,
                'systems' => [],
            ];
            $edges[$id]['weight'] += (int) $edge['systems_count'];
            // Core 2.16+: the sites and processes that use it.
            $edges[$id]['systems'] = array_values(array_unique([...$edges[$id]['systems'], ...($edge['systems'] ?? [])]));
        }

        foreach ($edges as $id => $edge) {
            // A plain tcp edge says what it reaches when that is known (sshd, SMTP...).
            $name = $edge['kind'] === 'tcp' && $edge['what'] !== null ? strtok($edge['what'], ' ') : $edge['kind'];

            $elements[] = ['group' => 'edges', 'data' => [
                'id' => $id,
                'source' => $edge['source'],
                'target' => $edge['target'],
                'kind' => $edge['kind'],
                'label' => $name.' :'.$edge['port'].' · '.$edge['weight'],
                'weight' => $edge['weight'],
                // For the edge's details (a tap on it); shown as text.
                'from' => $label[$edge['source']] ?? $edge['source'],
                'to' => $edge['target'] === static::CLOUDFLARE_NODE ? 'Cloudflare' : ($label[$edge['target']] ?? $edge['target']),
                'port' => $edge['port'],
                'what' => $edge['what'],
                'systems' => $edge['systems'],
            ]];
        }

        return $elements;
    }

    /** The kinds of dependency the agent reads from a site's config, on whatever port. */
    public const KINDS = ['mysql' => 'MySQL', 'pgsql' => 'PostgreSQL', 'redis' => 'Redis', 'http' => 'HTTP'];

    /** What usually listens on a port, for a plain tcp edge to a server that doesn't say. */
    public const PORTS = [
        21 => 'FTP', 22 => 'SSH', 25 => 'SMTP', 53 => 'DNS', 80 => 'HTTP', 110 => 'POP3', 143 => 'IMAP',
        443 => 'HTTPS', 465 => 'SMTPS', 587 => 'SMTP (submission)', 993 => 'IMAPS', 995 => 'POP3S',
        1433 => 'SQL Server', 1521 => 'Oracle', 2049 => 'NFS', 2222 => 'SSH', 3306 => 'MySQL', 3389 => 'RDP',
        5432 => 'PostgreSQL', 5672 => 'RabbitMQ', 6379 => 'Redis', 8080 => 'HTTP', 8443 => 'HTTPS',
        9000 => 'PHP-FPM', 9200 => 'Elasticsearch', 11211 => 'Memcached', 27017 => 'MongoDB',
    ];

    public const CLOUDFLARE_NODE = 'external:cloudflare';

    /** https://www.cloudflare.com/ips/ */
    public const CLOUDFLARE_RANGES = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    public static function isCloudflare(?string $ip): bool
    {
        return $ip !== null && filter_var($ip, FILTER_VALIDATE_IP) !== false && IpUtils::checkIp($ip, static::CLOUDFLARE_RANGES);
    }
}
