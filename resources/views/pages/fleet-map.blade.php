@php
    $t = fn (string $key, array $replace = []): string => __('filament-scanner-guard::default.map.' . $key, $replace);
    $severityColor = ['critical' => 'danger', 'high' => 'warning', 'medium' => 'warning', 'low' => 'gray'];
    $pct = fn (mixed $value): string => $value === null ? '—' : rtrim(rtrim(number_format((float) $value, 1), '0'), '.') . '%';
    $exposedCount = count(array_filter($services, fn (array $s): bool => $s['exposed']));
@endphp

<x-filament-panels::page>
    <div class="sg-map" wire:poll.60s x-data="scannerGuardFleetMap" x-on:keydown.escape.window="selected = null">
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

        {{-- Cards --}}
        <div class="sg-map-stats">
            @foreach (['servers', 'systems', 'exposed_services', 'severe_findings'] as $key)
                <div @class(['sg-map-stat', 'sg-map-stat-alert' => in_array($key, ['exposed_services', 'severe_findings'], true) && $summary[$key] > 0])>
                    <div class="sg-map-muted">{{ $t($key) }}</div>
                    <div class="sg-map-stat-value">{{ number_format($summary[$key]) }}</div>
                </div>
            @endforeach
        </div>

        {{-- Tabs --}}
        <x-filament::tabs>
            <x-filament::tabs.item alpine-active="tab === 'map'" x-on:click="tab = 'map'">{{ $t('topology') }}</x-filament::tabs.item>
            <x-filament::tabs.item alpine-active="tab === 'findings'" x-on:click="tab = 'findings'" :badge="count($findings) ?: null" :badge-color="$summary['severe_findings'] > 0 ? 'danger' : 'gray'">{{ $t('findings') }}</x-filament::tabs.item>
            <x-filament::tabs.item alpine-active="tab === 'services'" x-on:click="tab = 'services'" :badge="count($services) ?: null">{{ $t('services') }}</x-filament::tabs.item>
        </x-filament::tabs>

        {{-- Topology --}}
        <div x-show="tab === 'map'">
            <x-filament::section>
                @if ($columns === [])
                    <p class="sg-map-muted">{{ $t('no_servers') }}</p>
                @else
                    <div class="sg-map-graph" x-ref="graph" data-edges="{{ json_encode($edges) }}">
                        <svg class="sg-map-edges" x-ref="edges" aria-hidden="true"></svg>

                        <div class="sg-map-columns">
                            @foreach ($columns as $column => $nodes)
                                <div class="sg-map-column">
                                    <div class="sg-map-column-title">{{ $t('columns.' . $column) }}</div>

                                    @foreach ($nodes as $node)
                                        @if ($node['type'] === 'externals')
                                            <button type="button" class="sg-map-node sg-map-external" data-node="{{ $node['id'] }}" x-on:click="open($el.dataset.node)">
                                                <div class="sg-map-node-head">
                                                    <span>{{ $node['label'] }}</span>
                                                    <x-filament::badge color="gray" size="sm">{{ trans_choice('filament-scanner-guard::default.map.ips', count($node['ips']), ['count' => count($node['ips'])]) }}</x-filament::badge>
                                                </div>
                                            </button>
                                        @elseif ($node['type'] === 'filtered')
                                            <div class="sg-map-node sg-map-external" data-node="{{ $node['id'] }}">
                                                <div class="sg-map-node-head"><span>{{ $node['label'] }}</span></div>
                                            </div>
                                        @else
                                            <button type="button"
                                                data-node="{{ $node['id'] }}"
                                                @class([
                                                    'sg-map-node',
                                                    'sg-map-' . $node['worst_severity'] => $node['worst_severity'] !== null,
                                                    'sg-map-stale' => $node['status'] === 'stale',
                                                ])
                                                x-on:click="open($el.dataset.node)"
                                            >
                                                <div class="sg-map-node-head">
                                                    <span>{{ $node['label'] }}</span>
                                                    @if ($node['role'])
                                                        <x-filament::badge color="gray" size="sm">{{ $node['role'] }}</x-filament::badge>
                                                    @endif
                                                </div>

                                                <div class="sg-map-muted">{{ $node['ip'] ?? '—' }}</div>

                                                <div class="sg-map-counts">
                                                    <span title="{{ $t('services') }}">● {{ count($node['services']) }}</span>
                                                    <span title="{{ $t('systems') }}">◆ {{ count($node['systems']) }}</span>
                                                    @if ($node['findings'] !== [])
                                                        <span title="{{ $t('findings') }}" @class(['sg-map-exposed' => in_array($node['worst_severity'], ['critical', 'high'], true)])>⚠ {{ count($node['findings']) }}</span>
                                                    @endif
                                                    @if ($node['exposed'] > 0)
                                                        <span class="sg-map-exposed">{{ trans_choice('filament-scanner-guard::default.map.exposed_count', $node['exposed'], ['count' => $node['exposed']]) }}</span>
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

                                                {{-- The edges, as text, on small screens only --}}
                                                @if ($node['outgoing'] !== [])
                                                    <ul class="sg-map-items sg-map-outgoing">
                                                        @foreach ($node['outgoing'] as $out)
                                                            <li>→ {{ $out['to'] }} <span class="sg-map-muted">{{ $out['detail'] }}</span></li>
                                                        @endforeach
                                                    </ul>
                                                @endif
                                            </button>
                                        @endif
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <p class="sg-map-muted sg-map-hint">{{ $t('hint') }}</p>
                @endif
            </x-filament::section>
        </div>

        {{-- Findings --}}
        <div x-show="tab === 'findings'" x-cloak>
            <x-filament::section>
                @if ($findings === [])
                    <p class="sg-map-muted">{{ $t('no_findings') }}</p>
                @else
                    <div class="sg-map-chips">
                        <x-filament::button size="xs" color="gray" x-on:click="severity = ''" x-bind:class="severity === '' && 'sg-map-chip-on'">{{ $t('all') }}</x-filament::button>
                        @foreach (['critical', 'high', 'medium', 'low'] as $level)
                            @php($n = count(array_filter($findings, fn (array $f): bool => $f['severity'] === $level)))
                            @if ($n > 0)
                                <x-filament::button size="xs" :color="$severityColor[$level]" x-on:click="severity = '{{ $level }}'" x-bind:class="severity === '{{ $level }}' && 'sg-map-chip-on'">{{ $t('severities.' . $level) }} · {{ $n }}</x-filament::button>
                            @endif
                        @endforeach
                    </div>
                    <div class="sg-map-table-wrap">
                        <table class="sg-map-table">
                            <thead>
                                <tr>
                                    <th>{{ $t('severity') }}</th>
                                    <th>{{ $t('server') }}</th>
                                    <th>{{ $t('finding') }}</th>
                                    <th>{{ $t('evidence') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($findings as $finding)
                                    <tr data-severity="{{ $finding['severity'] }}" x-show="severity === '' || severity === $el.dataset.severity">
                                        <td><x-filament::badge :color="$severityColor[$finding['severity']] ?? 'gray'" size="sm">{{ $t('severities.' . $finding['severity']) }}</x-filament::badge></td>
                                        <td>{{ $labels[$finding['server']] ?? $finding['server'] }}</td>
                                        <td>{{ $finding['title'] }}</td>
                                        <td><code>{{ $finding['evidence'] }}</code></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-filament::section>
        </div>

        {{-- Services --}}
        <div x-show="tab === 'services'" x-cloak>
            <x-filament::section>
                @if ($services === [])
                    <p class="sg-map-muted">{{ $t('no_services') }}</p>
                @else
                    <label class="sg-map-toggle">
                        <x-filament::input.checkbox x-model="allServices" />
                        <span>{{ $t('show_all', ['count' => count($services)]) }}</span>
                        @if ($exposedCount === 0)
                            <span class="sg-map-muted" x-show="! allServices">— {{ $t('none_exposed') }}</span>
                        @endif
                    </label>
                    <div class="sg-map-table-wrap">
                        <table class="sg-map-table">
                            <thead>
                                <tr>
                                    <th>{{ $t('server') }}</th>
                                    <th>{{ $t('service') }}</th>
                                    <th>{{ $t('port') }}</th>
                                    <th>{{ $t('bind') }}</th>
                                    <th>{{ $t('version') }}</th>
                                    <th>{{ $t('manager') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($services as $service)
                                    <tr data-exposed="{{ $service['exposed'] ? '1' : '0' }}" x-show="allServices || $el.dataset.exposed === '1'">
                                        <td>{{ $service['server'] }}</td>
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
                @endif
            </x-filament::section>
        </div>

        {{-- Details panel of the node clicked or tapped --}}
        @foreach ($columns as $nodes)
            @foreach ($nodes as $node)
                @continue($node['type'] === 'filtered')
                <div data-node="{{ $node['id'] }}" x-show="selected === $el.dataset.node" x-cloak>
                    <div class="sg-map-panel-backdrop" x-on:click="selected = null"></div>
                    <aside class="sg-map-panel" role="dialog" aria-modal="true" aria-label="{{ $node['label'] }}">
                        <div class="sg-map-panel-head">
                            <span>{{ $node['label'] }}</span>
                            <x-filament::icon-button icon="heroicon-o-x-mark" color="gray" :label="$t('close')" x-on:click="selected = null" />
                        </div>

                        @if ($node['type'] === 'externals')
                            <table class="sg-map-table">
                                <thead><tr><th>IP</th><th>{{ $t('port') }}</th><th>{{ $t('from') }}</th></tr></thead>
                                <tbody>
                                    @foreach ($node['ips'] as $ip => $info)
                                        <tr><td><code>{{ $ip }}</code></td><td>{{ $info['ports'] }}</td><td>{{ $info['from'] }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @else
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
                                {{ $node['os'] ?? '—' }} · {{ $node['cpu_cores'] ?? '—' }} {{ $t('metrics.cores') }} · {{ $node['mem_gb'] ?? '—' }} GB
                            </div>
                            <div class="sg-map-muted">
                                {{ implode(', ', $node['ips']) ?: '—' }}
                                @if (($node['public_ip'] ?? null) && ! in_array($node['public_ip'], $node['ips'], true))
                                    · {{ __('filament-scanner-guard::default.agent_labels.public_ip') }}: {{ $node['public_ip'] }}
                                @endif
                            </div>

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

                            @if ($node['services'] !== [])
                                <div>
                                    <div class="sg-map-column-title">{{ $t('services') }} · {{ count($node['services']) }}</div>
                                    <ul class="sg-map-items">
                                        @foreach ($node['services'] as $service)
                                            <li @class(['sg-map-exposed' => $service['exposed']])>● {{ $service['name'] }}{{ $service['port'] ? ' :' . $service['port'] : '' }} <span class="sg-map-muted">{{ $service['bind'] }} {{ $service['version'] }}</span></li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            @if ($node['systems'] !== [])
                                <div>
                                    <div class="sg-map-column-title">{{ $t('systems') }} · {{ count($node['systems']) }}</div>
                                    <ul class="sg-map-items">
                                        @foreach ($node['systems'] as $system)
                                            <li>◆ {{ $system['domain'] ?? $system['root'] }} <span class="sg-map-muted">{{ $system['stack'] }}</span></li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            @if ($node['outgoing'] !== [])
                                <div>
                                    <div class="sg-map-column-title">{{ $t('destinations') }}</div>
                                    <ul class="sg-map-items">
                                        @foreach ($node['outgoing'] as $out)
                                            <li>→ {{ $out['to'] }} <span class="sg-map-muted">{{ $out['detail'] }}</span></li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        @endif
                    </aside>
                </div>
            @endforeach
        @endforeach
    </div>
</x-filament-panels::page>
