@php
    $t = fn (string $key, array $replace = []): string => __('filament-scanner-guard::default.map.' . $key, $replace);
    $severityColor = ['critical' => 'danger', 'high' => 'warning', 'medium' => 'warning', 'low' => 'gray'];
    $pct = fn (mixed $value): string => $value === null ? '—' : rtrim(rtrim(number_format((float) $value, 1), '0'), '.') . '%';
@endphp

<x-filament-panels::page>
    <div class="sg-map" wire:poll.60s x-data="scannerGuardFleetMap" x-on:keydown.escape.window="selected = null">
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
                                    @php($external = $node['type'] !== 'server') {{-- external IPs and servers a filter leaves out --}}
                                    {{-- A fixed tag name, never data: --}}
                                    <{!! $external ? 'div' : 'button type="button"' !!}
                                        data-node="{{ $node['id'] }}"
                                        @class([
                                            'sg-map-node',
                                            'sg-map-' . $node['worst_severity'] => $node['worst_severity'] !== null,
                                            'sg-map-stale' => $node['status'] === 'stale',
                                            'sg-map-external' => $external,
                                        ])
                                        @unless ($external) x-on:click="open($el.dataset.node)" @endunless
                                    >
                                        <div class="sg-map-node-head">
                                            <span>{{ $node['label'] }}</span>
                                            @if (! $external && $node['role'])
                                                <x-filament::badge color="gray" size="sm">{{ $node['role'] }}</x-filament::badge>
                                            @endif
                                        </div>

                                        @if (! $external)
                                            <div class="sg-map-muted">{{ $node['ip'] ?? '—' }} · {{ $node['os'] ?? '—' }}</div>
                                            @if (($node['public_ip'] ?? null) && ! in_array($node['public_ip'], $node['ips'], true))
                                                <div class="sg-map-muted">{{ __('filament-scanner-guard::default.agent_labels.public_ip') }}: {{ $node['public_ip'] }}</div>
                                            @endif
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
                                        @endif

                                        @if ($node['status'] === 'stale')
                                            <div class="sg-map-muted">{{ $t('stale', ['time' => $node['collected']?->diffForHumans() ?? '—']) }}</div>
                                        @endif

                                        @if ($node['services'] !== [])
                                            <ul class="sg-map-items">
                                                @foreach ($node['services'] as $service)
                                                    <li @class(['sg-map-exposed' => $service['exposed']])>● {{ $service['name'] }}{{ $service['port'] ? ' :' . $service['port'] : '' }}</li>
                                                @endforeach
                                            </ul>
                                        @endif

                                        @if ($node['systems'] !== [])
                                            <ul class="sg-map-items">
                                                @foreach ($node['systems'] as $system)
                                                    <li>◆ {{ $system['domain'] ?? $system['stack'] ?? $system['root'] }}@if ($system['domain'] && $system['stack']) <span class="sg-map-muted">{{ $system['stack'] }}</span>@endif</li>
                                                @endforeach
                                            </ul>
                                        @endif

                                        @if ($node['outgoing'] !== [])
                                            <ul class="sg-map-items sg-map-outgoing">
                                                @foreach ($node['outgoing'] as $out)
                                                    <li>→ {{ $out['to'] }} <span class="sg-map-muted">{{ $out['kind'] }} :{{ $out['port'] }} · {{ $out['count'] }}</span></li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </{!! $external ? 'div' : 'button' !!}>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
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
                            {{ $node['cpu_cores'] ?? '—' }} {{ $t('metrics.cores') }} · {{ $node['mem_gb'] ?? '—' }} GB · {{ implode(', ', $node['ips']) }}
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
                    </aside>
                </div>
            @endforeach
        @endforeach

        {{-- Findings --}}
        <x-filament::section :heading="$t('findings')">
            @if ($findings === [])
                <p class="sg-map-muted">{{ $t('no_findings') }}</p>
            @else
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
                                <tr>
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

        {{-- Services --}}
        <x-filament::section :heading="$t('services')">
            @if ($services === [])
                <p class="sg-map-muted">{{ $t('no_services') }}</p>
            @else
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
                                <tr>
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
</x-filament-panels::page>
