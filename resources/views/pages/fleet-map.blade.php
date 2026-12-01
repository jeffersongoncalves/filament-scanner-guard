@php
    $t = fn (string $key, array $replace = []): string => __('filament-scanner-guard::default.map.' . $key, $replace);
    $severityColor = ['critical' => 'danger', 'high' => 'warning', 'medium' => 'warning', 'low' => 'gray'];
    $pct = fn (mixed $value): string => $value === null ? '—' : rtrim(rtrim(number_format((float) $value, 1), '0'), '.') . '%';
@endphp

<x-filament-panels::page>
    <div class="sg-map" wire:poll.60s x-data="scannerGuardFleetMap" x-on:keydown.escape.window="selected = null; edge = null">
        {{-- Cards --}}
        <div class="sg-map-stats">
            @foreach (['servers', 'systems', 'exposed_services', 'severe_findings'] as $key)
                <div @class(['sg-map-stat-alert' => in_array($key, ['exposed_services', 'severe_findings'], true) && $summary[$key] > 0])>
                    <x-filament::section>
                        <div class="sg-map-muted">{{ $t($key) }}</div>
                        <div class="sg-map-stat-value">{{ number_format($summary[$key]) }}</div>
                    </x-filament::section>
                </div>
            @endforeach
        </div>

        {{-- Filters: a group, a tag --}}
        @if ($groups !== [] || $tags !== [])
            <div class="sg-map-filters">
                @if ($groups !== [])
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="group" :aria-label="__('filament-scanner-guard::default.agent_labels.group')">
                            <option value="">{{ __('filament-scanner-guard::default.agent_labels.all_groups') }}</option>
                            @foreach ($groups as $name)
                                <option value="{{ $name }}">{{ $name }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                @endif
                @if ($tags !== [])
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="tag" :aria-label="__('filament-scanner-guard::default.agent_labels.tags')">
                            <option value="">{{ __('filament-scanner-guard::default.agent_labels.all_tags') }}</option>
                            @foreach ($tags as $name)
                                <option value="{{ $name }}">{{ $name }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                @endif
            </div>
        @endif

        {{-- Topology --}}
        <x-filament::section :heading="$t('topology')">
            @if ($graph === [])
                <p class="sg-map-muted">{{ $t('no_servers') }}</p>
            @else
                <div class="sg-map-cy-toolbar">
                    <x-filament::button size="sm" color="gray" icon="heroicon-o-arrows-pointing-out" x-on:click="fit()">{{ $t('fit') }}</x-filament::button>
                    <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-path" x-on:click="relayout()">{{ $t('relayout') }}</x-filament::button>
                    {{-- Highlights what matches: a server, a site, a service, a port --}}
                    <x-filament::input.wrapper class="sg-map-search" prefix-icon="heroicon-o-magnifying-glass">
                        <x-filament::input type="search" x-model="query" x-on:input.debounce.200ms="search()" :placeholder="$t('search')" :aria-label="$t('search')" />
                    </x-filament::input.wrapper>
                    <span class="sg-map-muted">{{ $t('hint') }}</span>
                </div>

                {{-- The graph (Cytoscape.js) keeps its own DOM; the 60s poll only refreshes data-elements. --}}
                <div
                    class="sg-map-cy"
                    data-sg-graph
                    wire:ignore
                    role="img"
                    aria-label="{{ $t('topology') }}: {{ implode(', ', array_values($labels)) }}"
                    data-src="{{ \Filament\Support\Facades\FilamentAsset::getScriptSrc('cytoscape', 'jeffersongoncalves/filament-scanner-guard') }}"
                ></div>
                <div data-sg-elements data-elements="{{ json_encode($graph) }}" hidden></div>

                <div class="sg-map-legend">
                    <span><i class="sg-map-swatch sg-map-swatch-critical"></i>{{ $t('severities.critical') }}</span>
                    <span><i class="sg-map-swatch sg-map-swatch-high"></i>{{ $t('severities.high') }} / {{ $t('severities.medium') }}</span>
                    <span><i class="sg-map-swatch sg-map-swatch-external"></i>{{ $t('columns.external') }}</span>
                    <span><i class="sg-map-swatch sg-map-swatch-external sg-map-swatch-cloudflare"></i>Cloudflare</span>
                    <span><i class="sg-map-swatch sg-map-swatch-external sg-map-swatch-provider"></i>{{ $t('provider') }}</span>
                </div>
            @endif
        </x-filament::section>

        {{-- Details panel of the server clicked or tapped --}}
        @foreach ($columns as $nodes)
            @foreach ($nodes as $node)
                @continue($node['type'] !== 'server')
                <div data-node="{{ $node['id'] }}" x-show="selected === $el.dataset.node" x-cloak>
                    <div class="sg-map-panel-backdrop" x-on:click="selected = null"></div>
                    <aside class="sg-map-panel" role="dialog" aria-modal="true" aria-label="{{ $node['label'] }}">
                        <div class="sg-map-panel-head">
                            <span>{{ $node['label'] }}</span>
                            <x-filament::icon-button icon="heroicon-o-x-mark" color="gray" :label="$t('close')" x-on:click="selected = null" />
                        </div>

                        <div class="sg-map-muted">
                            {{ $t('collected_at') }}: {{ $node['collected']?->translatedFormat('d/m/Y H:i:s') ?? '—' }}
                            @if ($node['agent_version'])
                                · {{ $t('agent') }} {{ $node['agent_version'] }}
                            @endif
                        </div>

                        <div class="sg-map-metrics">
                            @foreach (['cpu_pct' => 'cpu', 'mem_pct' => 'mem', 'disk_pct' => 'disk'] as $metric => $key)
                                <div>
                                    <div class="sg-map-muted">{{ $t('metrics.' . $key) }}</div>
                                    <div class="sg-map-metric-value">{{ $pct($node['metrics'][$metric] ?? null) }}</div>
                                </div>
                            @endforeach
                            <div>
                                <div class="sg-map-muted">{{ $t('metrics.uptime') }}</div>
                                <div class="sg-map-metric-value">{{ $node['metrics']['uptime_days'] ?? '—' }}</div>
                            </div>
                        </div>

                        <div class="sg-map-muted">
                            {{ $node['role'] ?? '—' }} · {{ $node['os'] ?? '—' }} · {{ $node['cpu_cores'] ?? '—' }} {{ $t('metrics.cores') }} · {{ $node['mem_gb'] ?? '—' }} GB · {{ implode(', ', $node['ips']) }}
                            @php($publicIps = $node['public_ips'] ?? array_filter([$node['public_ip'] ?? null]))
                            @if ($publicIps !== [])
                                · {{ __('filament-scanner-guard::default.agent_labels.public_ip') }}: {{ implode(', ', $publicIps) }}
                            @endif
                            @if (($node['egress_ip'] ?? null) && ! in_array($node['egress_ip'], $publicIps, true))
                                · {{ __('filament-scanner-guard::default.agent_labels.egress_ip') }}: {{ $node['egress_ip'] }}
                            @endif
                        </div>

                        @if (($node['group'] ?? null) || ($node['tags'] ?? []) !== [])
                            <div class="sg-map-badges">
                                @if ($node['group'] ?? null)
                                    <x-filament::badge color="info" size="sm">{{ $node['group'] }}</x-filament::badge>
                                @endif
                                @foreach ($node['tags'] ?? [] as $nodeTag)
                                    <x-filament::badge color="gray" size="sm">{{ $nodeTag }}</x-filament::badge>
                                @endforeach
                            </div>
                        @endif

                        @if ($node['status'] === 'stale')
                            <div class="sg-map-muted">{{ $t('stale', ['time' => $node['collected']?->diffForHumans() ?? '—']) }}</div>
                        @endif

                        @if ($node['listening'] !== [])
                            <div>
                                <div class="sg-map-column-title">{{ $t('services') }}</div>
                                <ul class="sg-map-items">
                                    @foreach ($node['listening'] as $service)
                                        <li @class(['sg-map-exposed' => $service['exposed']])>● {{ $service['name'] }}{{ $service['port'] ? ' :' . $service['port'] : '' }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if ($node['systems'] !== [])
                            <div>
                                <div class="sg-map-column-title">{{ $t('systems') }}</div>
                                <ul class="sg-map-items">
                                    @foreach ($node['systems'] as $system)
                                        @if ($system['domain'])
                                            {{-- Its other names (core 2.23+ with an agent that sends them) --}}
                                            <li @if (! empty($system['aliases'])) title="{{ implode(', ', $system['aliases']) }}" @endif>◆ {{ $system['domain'] }}@if ($system['stack']) <span class="sg-map-muted">{{ $system['stack'] }}</span>@endif @if (! empty($system['aliases']))<span class="sg-map-muted">+{{ count($system['aliases']) }}</span>@endif</li>
                                        @else
                                            {{-- A worker: which site it belongs to, from its folder --}}
                                            <li title="{{ $system['root'] }}">◆ {{ $system['stack'] ?? '—' }} <span class="sg-map-muted">· {{ $system['site'] ?? $system['root'] ?? '—' }}</span></li>
                                        @endif
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if ($node['outgoing'] !== [])
                            <div>
                                <div class="sg-map-column-title">{{ $t('depends_on') }}</div>
                                <ul class="sg-map-items">
                                    @foreach ($node['outgoing'] as $out)
                                        <li>→ {{ $out['to'] }} <span class="sg-map-muted">{{ $out['kind'] }} :{{ $out['port'] }} · {{ $out['count'] }}</span></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <div>
                            <div class="sg-map-column-title">{{ $t('findings') }}</div>
                            @forelse ($node['findings'] as $finding)
                                <div class="sg-map-finding">
                                    <x-filament::badge :color="$severityColor[$finding['severity']] ?? 'gray'" size="sm">{{ $t('severities.' . $finding['severity']) }}</x-filament::badge>
                                    <span>{{ $finding['title'] }}</span>
                                    @if ($finding['evidence'])
                                        <code class="sg-map-muted">{{ $finding['evidence'] }}</code>
                                    @endif
                                </div>
                            @empty
                                <p class="sg-map-muted">{{ $t('no_findings') }}</p>
                            @endforelse
                        </div>
                    </aside>
                </div>
            @endforeach
        @endforeach

        {{-- Details panel of the edge tapped: what it reaches and who uses it (all text, x-text) --}}
        <div x-show="edge" x-cloak>
            <div class="sg-map-panel-backdrop" x-on:click="edge = null"></div>
            <aside class="sg-map-panel" role="dialog" aria-modal="true" :aria-label="edge ? edge.from + ' → ' + edge.to : ''">
                <div class="sg-map-panel-head">
                    <span x-text="edge ? edge.from + ' → ' + edge.to : ''"></span>
                    <x-filament::icon-button icon="heroicon-o-x-mark" color="gray" :label="$t('close')" x-on:click="edge = null" />
                </div>

                <div class="sg-map-metrics">
                    <div>
                        <div class="sg-map-muted">{{ $t('connection') }}</div>
                        <div class="sg-map-metric-value" x-text="edge ? (edge.what || {{ \Illuminate\Support\Js::from($t('unknown')) }}) : ''"></div>
                    </div>
                    <div>
                        <div class="sg-map-muted">{{ $t('port') }}</div>
                        <div class="sg-map-metric-value" x-text="edge ? edge.kind + ' :' + edge.port : ''"></div>
                    </div>
                </div>

                <div>
                    <div class="sg-map-column-title">{{ $t('used_by') }}</div>
                    <ul class="sg-map-items">
                        <template x-for="system in (edge ? edge.systems : [])" :key="system">
                            <li x-text="'◆ ' + system"></li>
                        </template>
                    </ul>
                    <p class="sg-map-muted" x-show="edge && edge.systems.length === 0" x-text="edge ? edge.weight + ' ×' : ''"></p>
                </div>
            </aside>
        </div>

        {{-- Findings --}}
        <x-filament::section :heading="$t('findings')">
            @if ($findings === [])
                <p class="sg-map-muted">{{ $t('no_findings') }}</p>
            @else
                {{-- One collapsed group per server, worst first (the findings come worst first);
                     how many of each severity in the summary. --}}
                @foreach (collect($findings)->groupBy('server') as $server => $serverFindings)
                    <details class="sg-map-group">
                        <summary>
                            <span class="sg-map-group-name">{{ $labels[$server] ?? $server }}</span>
                            @foreach ($serverFindings->countBy('severity') as $severity => $count)
                                <x-filament::badge :color="$severityColor[$severity] ?? 'gray'" size="sm">{{ $count }} {{ $t('severities.' . $severity) }}</x-filament::badge>
                            @endforeach
                        </summary>
                        <div class="sg-map-table-wrap">
                            <table class="sg-map-table">
                                <thead>
                                    <tr>
                                        <th>{{ $t('severity') }}</th>
                                        <th>{{ $t('finding') }}</th>
                                        <th>{{ $t('evidence') }}</th>
                                        <th>{{ $t('since') }}</th>
                                        @if ($mutes)
                                            <th><span class="sr-only">{{ __('filament-scanner-guard::default.finding_mutes.mute') }}</span></th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($serverFindings as $finding)
                                        <tr>
                                            <td><x-filament::badge :color="$severityColor[$finding['severity']] ?? 'gray'" size="sm">{{ $t('severities.' . $finding['severity']) }}</x-filament::badge></td>
                                            <td>{{ $finding['title'] }}</td>
                                            <td><code>{{ $finding['evidence'] }}</code></td>
                                            <td class="sg-map-muted" title="{{ $finding['first_seen_at'] }}">{{ \Illuminate\Support\Carbon::parse($finding['first_seen_at'])->diffForHumans() }}</td>
                                            @if ($mutes)
                                                <td>{{ ($this->muteAction)(['source' => $finding['server'], 'key' => $finding['key']]) }}</td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @endforeach
            @endif
        </x-filament::section>

        {{-- Findings gone in the last 30 days (core 2.17+): fixed, or muted --}}
        @if ($resolved !== [])
            <x-filament::section :heading="$t('resolved')" collapsible collapsed>
                <div class="sg-map-table-wrap">
                    <table class="sg-map-table">
                        <thead>
                            <tr>
                                <th>{{ $t('server') }}</th>
                                <th>{{ $t('severity') }}</th>
                                <th>{{ $t('finding') }}</th>
                                <th>{{ $t('opened') }}</th>
                                <th>{{ $t('closed') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($resolved as $item)
                                @php($opened = \Illuminate\Support\Carbon::parse($item['opened_at']))
                                @php($closed = \Illuminate\Support\Carbon::parse($item['closed_at']))
                                <tr>
                                    <td>{{ $labels[$item['server']] ?? $item['server'] }}</td>
                                    <td><x-filament::badge :color="$severityColor[$item['severity']] ?? 'gray'" size="sm">{{ $t('severities.' . $item['severity']) }}</x-filament::badge></td>
                                    <td>{{ $item['title'] }}</td>
                                    <td class="sg-map-muted">{{ $opened->setTimezone(config('app.timezone'))->translatedFormat('d/m/Y H:i') }}</td>
                                    <td class="sg-map-muted">{{ $closed->setTimezone(config('app.timezone'))->translatedFormat('d/m/Y H:i') }} · {{ $opened->diffForHumans($closed, \Carbon\CarbonInterface::DIFF_ABSOLUTE) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @endif

        {{-- Services --}}
        <x-filament::section :heading="$t('services')">
            @if ($services === [])
                <p class="sg-map-muted">{{ $t('no_services') }}</p>
            @else
                {{-- One collapsed group per server; its exposed services counted in the summary. --}}
                @foreach (collect($services)->groupBy('server') as $server => $serverServices)
                    @php($exposedCount = $serverServices->where('exposed', true)->count())
                    <details class="sg-map-group">
                        <summary>
                            <span class="sg-map-group-name">{{ $server }}</span>
                            <span class="sg-map-muted">{{ $serverServices->count() }}</span>
                            @if ($exposedCount > 0)
                                <x-filament::badge color="danger" size="sm">{{ $exposedCount }} {{ $t('exposed') }}</x-filament::badge>
                            @endif
                        </summary>
                        <div class="sg-map-table-wrap">
                            <table class="sg-map-table">
                                <thead>
                                    <tr>
                                        <th>{{ $t('service') }}</th>
                                        <th>{{ $t('port') }}</th>
                                        <th>{{ $t('bind') }}</th>
                                        <th>{{ $t('version') }}</th>
                                        <th>{{ $t('manager') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($serverServices as $service)
                                        <tr>
                                            <td>{{ $service['name'] }}</td>
                                            <td>{{ $service['port'] ?? '—' }}</td>
                                            <td @class(['sg-map-exposed' => $service['exposed']])>
                                                {{ $service['bind'] ?? '—' }}
                                                @if ($service['exposed'])
                                                    <x-filament::badge color="danger" size="sm">{{ $t('exposed') }}</x-filament::badge>
                                                @endif
                                            </td>
                                            <td>{{ $service['version'] ?: '—' }}</td>
                                            <td>{{ $service['manager'] ?: '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @endforeach
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
