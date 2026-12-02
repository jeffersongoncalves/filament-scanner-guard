# Changelog

All notable changes to this project will be documented in this file.

## 3.33.0 - 2026-12-02

### Docker containers

- New read-only **Containers** page (core 2.24+, agent 2.23.0+): every container of the fleet with server, image, version, state, status, ports and compose project, filterable by server and state.
- Ports published on `0.0.0.0` / `[::]` show in red (docker bypasses ufw).
- Inventory changes: new *Container* kind.
- Requires jeffersongoncalves/laravel-scanner-guard ^2.24.

PR #153

## 3.32.0 - 2026-12-02

### Changed

- Metrics page: the charts are drawn with ApexCharts (leandrocfe/filament-apex-charts ^5.1). The plugin registers FilamentApexChartsPlugin on the panel when it is not there yet.

## 3.31.0 - 2026-12-01

### Changed

- Agent events: the user and method of each event (e.g. an SSH login) have their own columns; the details column, which repeats them, starts hidden and can be shown from the column toggle.

## 3.30.0 - 2026-12-01

### Added

- Inventory changes page (central app, core 2.23+): read-only audit trail of the services, sites and site aliases added, removed or changed on each server, filterable by server and kind. Hidden when the core or its table is missing.
- Fleet map: each site shows how many other names (aliases) it answers to, listed in its tooltip.

## 3.29.0 - 2026-11-30

- Bans: filter by reason (multi-select), the options read from the stored bans so agent reasons (`ssh_bruteforce`, `web_attack`, `mysql_bruteforce`...) appear without a fixed list.
- Ban and diagnosis pages: a **Network (BGP)** section with the announced prefix, origin AS and registry country of the IP, from `laravel-ip-reputation` 1.2+ (`network()`, RIPEstat, cached). The registry country is what geo-IP blocklists use, so it tells why an IP is blocked as another country. Shown when the package is 1.2+ and the plain IP is known; a failed lookup leaves the page as it was.

## 3.28.0 - 2026-11-29

### Added

- Ban reputation (core 2.22+ with `jeffersongoncalves/laravel-ip-reputation`): badge with provider, score, owner and tags, filter by verdict, and a **Check reputation** action on the table and the ban page. A full quota or an unknown IP shows a warning and changes nothing.

## 3.27.1 - 2026-11-28

- Fix (#130): an app that turns `translateLabel()` on globally (e.g. filament-sensible-defaults) no longer gets a 500 on the plugin's pages. Every label, already translated, opts out of a second `__()` pass: columns, filters and their form fields, fields, entries, actions, the agents table's Group button, and on Filament 3 the toggle-columns checkboxes.

## 3.27.0 - 2026-11-28

Requires laravel-scanner-guard **2.19** and its `add_host_to_scanner_guard_bans_table` migration.

- **Bans by site** chart on the metrics page: the 15 most attacked sites over the chart window.
- **Site** column and filter on the bans table.
- The site comes from the request's host, or from the `host=` of the log lines a scanner-guard-agent banned on (`web_attack`, `web_login`): no agent change needed.

## 3.26.0 - 2026-11-28

- **Check the latest release:** the version field of *Update agents* has a ↻ button that asks GitHub again and fills in the newest release (the default stays cached an hour).
- **Update selected agents:** a bulk action on the agents table updates only the agents you select.
- **Agents list ungrouped by default:** grouping by group stays available in the table.

## 3.25.0 - 2026-11-28

Requires laravel-scanner-guard **2.17** and its `create_scanner_guard_finding_tables` migration.

- **Muted findings** page: mute a finding for one server or all (an ID with `*` wildcards), with a required reason, who muted it and an end (90 days by default). A bell next to each finding on the fleet map fills it in. The finding leaves at once and comes back, alerting again, when the mute ends.
- **Fleet map**: the findings resolved in the last 30 days, and since when each open one is there.
- **Public IPs** set per agent in the panel, over `inventory.public_ips`.
- **Fleet map search**; `mapProviders()` groups more providers like Cloudflare; `hiddenServices()` leaves out an editor's remote server listening on the loopback (VS Code, Cursor, Windsurf), on by default.
- Alerts: set `SCANNER_GUARD_FINDINGS_WEBHOOK` (core) to a Discord or Slack webhook for each new critical or high finding.

## 3.24.0 - 2026-11-28

- Agents: every public IP a server answers on (core 2.16+ `inventory.public_ips`, one or several) and the IP it leaves by (egress).
- Fleet map: fixes the empty graph (Alpine `$refs` read in `init()`).
- Fleet map: a service on IPv4 and IPv6 listed once; each worker names its site.
- Fleet map: Cloudflare addresses grouped into one node.
- Fleet map: services and findings grouped per server, collapsed by default.
- Fleet map: a tap on an edge says what it reaches (the service listening there, else the dependency kind on any port, else the usual service of the port) and which sites use it (core 2.16+).

## 3.23.0 - 2026-11-28

- **Fleet map as a Cytoscape.js graph:** a node per server (hostname, IP · role, services ● and systems ◆; border by worst finding, dimmed when stale) or external IP, an arrow per dependency labeled `kind :port · count`, laid out in layers from the apps to what they use. Zoom, pan and drag, Fit and Rearrange, a legend; a tap on a server opens its details, which now also list services, systems, dependencies, group and tags. Cytoscape.js 3.30.2 (MIT) ships with the plugin and loads only on the map page: run `php artisan filament:assets`. (#112)
- **Group and tags of several agents at once:** a bulk action on the Agents page. (#109)

## 3.22.0 - 2026-11-28

Needs laravel-scanner-guard 2.13 and its migrations for the new parts; with an older core they stay hidden.

- **Update agents**: a header action on the Agents page asks the chosen servers to update to a scanner-guard-agent release (the latest from GitHub filled in); the **Update** column shows `→ 2.15.0` while it is on the way and **Update failed**, with the agent's error, when it couldn't. Agents 2.14.0+.
- **Public IP** column on the Agents page, and on the fleet map's cards when it isn't one of the server's own addresses.
- **Groups and tags**: a **Group and tags** row action, the Agents page grouped by group and filtered by group or tag, and the same filters on the fleet map (kept in the URL).
- The **diagnosis request** view is now a page: one collapsed section per server, status and verdict in its header, refreshing every 10s while a server has yet to answer. (#103)

## 3.21.0 - 2026-11-28

- **Fleet map** page (`{panel path}/scanner-guard-map`, core 2.12+ with scanner-guard-agent 2.13.0+): cards (servers, systems, exposed services, severe findings), the topology in columns by role with each server's services and systems inside its card and an edge per dependency labeled `kind :port · N`, borders by worst finding, stale servers dimmed, a details panel on click or tap, stacked cards below 720px, and the findings and services tables. Refreshes every 60s, light and dark themes. Shows up once the core's inventory migrations ran with `http.server.enabled`; its stylesheet and script are Filament assets (`php artisan filament:assets`). (#100)
- The bans per day chart stacks each day by reason (ssh_bruteforce, web_attack, scanner_path...), most frequent first; the bar's height is still the day's total. (#99)

## 3.20.0 - 2026-11-28

- **Diagnoses grouped per IP:** with laravel-scanner-guard 2.11.0 and its `create_scanner_guard_diagnosis_requests_table` migration, the Diagnoses page lists one row per request instead of one per server: requested at, IP, who asked, servers answered, servers that block it. The view lists each server's status, verdict and report. The Diagnose IP action records the panel user's name. Before that core or migration, the per-server list stays. (#96)

## 3.19.0 - 2026-11-28

- Show the offense column, the repeat offenders filter and stat when the app receives forwarded bans (agents and satellites escalate on their own), not only with local escalation on (#93).
- The ban view schema is one column instead of Filament's default two.

## 3.18.0 - 2026-11-27

- **OS and IP addresses on the Agents page:** two toggleable columns, filled by scanner-guard-agent 2.9.0+ (interface IPs, internal ones included). Requires laravel-scanner-guard 2.9.0 and its `add_host_to_scanner_guard_agents_table` migration; empty before. The public status page still never shows an IP. (#92)

## 3.17.0 - 2026-11-27

- **Optional nginx rules page:** turns `cms`, `rfi`, `encoded` or `empty-agent` on for every server running scanner-guard-agent 2.8.0+, with exceptions per server (e.g. one running WordPress). Only users who may edit a rule can toggle it.
- **Diagnoses page and Diagnose an IP action** (also on the Agents page): asks the chosen servers whether anything on them blocks an IP, with an optional packet capture of up to 120 seconds, and lists each server's status and verdict side by side, refreshed every 10 seconds. The full report opens in the view modal.

Requires laravel-scanner-guard 2.8.0 and its two new migrations; with an older core both pages stay hidden.

## 3.16.0 - 2026-11-26

- **Agent events page:** lists the events of report rules (e.g. every accepted SSH login) with server, rule, user, method, key and IP (with `store_details`), badges for new and ignored, filters, and the log line in the view modal.
- **Public status page** (off by default): `->publicStatusPage()` serves `/{panel}/scanner-guard-status` without login: servers online, blocked IPs, attacks and bans in the last 24 hours, one card per server with an hourly chart and its top rules. Counts only, cached for 60 seconds.

Requires laravel-scanner-guard 2.6.0 and its two new migrations.

## 3.15.0 - 2026-11-26

### Added

- **Agent rules** resource (core 2.5+): set the threshold, window and ban steps of a scanner-guard-agent rule once, for every server. Hidden without `http.server.enabled` or the core's `create_scanner_guard_agent_rules` migration.
- `->purgeExpiredBans(false)` hides the **Purge expired** action.

### Upgrading

Update `jeffersongoncalves/laravel-scanner-guard` to 2.5, re-publish its migrations and run `php artisan migrate`. Agents 2.5.0+ apply the rules.

## 3.14.0 - 2026-11-25

- **Log Lines** on the ban View page: the log lines a [scanner-guard-agent](https://github.com/jeffersongoncalves/scanner-guard-agent) sent with the ban, its IP replaced by `<ip>`, so you can see what the IP actually tried. Monospace, one line per item, copyable, escaped (the lines come from the attacker).
- Shown with `store_details` on, after the core's `add_evidence` migration ran, and only for bans that carry lines. A lost key hides them instead of breaking the page.
- Requires `jeffersongoncalves/laravel-scanner-guard` ^1.7 or ^2.4 (2.4 adds the migration). On core 1.x nothing changes.
- `table.evidence` in all 19 languages.

## 3.13.0 - 2026-11-25

- With `store_details` on, the readable IP replaces the IP hash:
  
  - **Bans table:** the IP hash column is hidden. The IP column takes over the search, still by IP or by a part of the hash.
  - **View page:** shows the IP and hides the hash. A ban stored before details were on (or whose IP can no longer be decrypted) keeps showing its hash.
  - **Page title and breadcrumb:** show the IP instead of the hash, with the same fallback.
  
- Without `store_details` nothing changes.
  

## 3.12.0 - 2026-11-25

- **Bans by source** chart on the Metrics page: one slice per server or service that forwards bans (the satellite or agent `source`), plus **Local** for this app's own bans. Shown only on a central app that receives forwarded bans (http server enabled and the `add_source` migration ran).
- **Fix:** the **Bans by reason** chart was empty for bans forwarded by agents: it only counted five fixed reasons. It now charts every stored reason (`ssh_bruteforce`, `web_attack`, ...), ordered by total.
- **Fix:** an unknown reason showed the "Scanner path" badge in the table, view page and export. It now shows the reason as stored.
- New label translated in all 19 languages.

## 3.11.0 - 2026-11-25

- **Set up an agent** header action on the agents list: the steps to install and configure a [scanner-guard-agent](https://github.com/jeffersongoncalves/scanner-guard-agent), with copyable commands (this app's URL and your IP filled in).
  
- The same modal can show the signing secret, so nobody has to open the server's `.env`. Off by default:
  
  ```php
  ScannerGuardPlugin::make()->revealAgentSecret(fn (): bool => auth()->user()->is_admin); // your own check
  
  
  
  
  
  
  
  
  
  
  
  
  
  
  
  
  
  
  
  
  
  
  
  
  ```
  The user types their password (5 attempts a minute). The secret travels in a browser event only, never in the page, the Livewire state or the log, and each reveal is logged with the user and source. Allow only people you would give the `.env` to.
  
- **Never block** type in the blocklist: IPs and ranges no app, satellite or agent blocks or bans. Needs laravel-scanner-guard [2.3.0](https://github.com/jeffersongoncalves/laravel-scanner-guard/releases/tag/2.3.0), hidden with an older core. A blocked range that contains the IP still reaches the denylist sinks whole.
  
- New labels translated in all 19 languages.
  

## 3.8.0 - 2026-11-19

Show the **source** of forwarded bans on a central app of the core's http driver (`scanner-guard.http.server.enabled`, core 2.0 `add_source` migration): Source column and View page entry (null = Local), plus a Source filter listing every satellite seen and Local. Hidden until the migration ran. (#54)

## 3.7.0 - 2026-11-18

Supports jeffersongoncalves/laravel-scanner-guard 2.0 (constraint ^1.7 or ^2.0). The plugin only uses the public ban and unban API of the core, so nothing changes in the panel. See the core UPGRADE.md to move the nginx export to laravel-scanner-guard-nginx.

## 3.5.0 - 2026-11-02

### What's Changed

* refactor: use core 1.7 blocklist storage and unban() (3.x) by @jeffersongoncalves in https://github.com/jeffersongoncalves/filament-scanner-guard/pull/44

**Full Changelog**: https://github.com/jeffersongoncalves/filament-scanner-guard/compare/3.4.0...3.5.0

## 3.4.0 - 2026-11-02

### What's Changed

* Auto-assign issues and pull requests by @jeffersongoncalves in https://github.com/jeffersongoncalves/filament-scanner-guard/pull/36
* build(deps): bump stefanzweifel/git-auto-commit-action from 7.2.0 to 7.2.1 in the actions-deps group by @dependabot[bot] in https://github.com/jeffersongoncalves/filament-scanner-guard/pull/38
* feat: manage static blocklist and bans from the panel (3.x) by @jeffersongoncalves in https://github.com/jeffersongoncalves/filament-scanner-guard/pull/41

**Full Changelog**: https://github.com/jeffersongoncalves/filament-scanner-guard/compare/3.3.0...3.4.0

## 3.3.0 - 2026-10-28

### What's Changed

* ci: auto-merge dependabot github-actions minor/patch by @jeffersongoncalves in https://github.com/jeffersongoncalves/filament-scanner-guard/pull/29
* build(deps): bump shivammathur/setup-php from 2.37.2 to 2.40.0 in the actions-deps group by @dependabot[bot] in https://github.com/jeffersongoncalves/filament-scanner-guard/pull/31
* feat: support laravel-scanner-guard 1.5 (3.x) by @jeffersongoncalves in https://github.com/jeffersongoncalves/filament-scanner-guard/pull/33

**Full Changelog**: https://github.com/jeffersongoncalves/filament-scanner-guard/compare/3.2.0...3.3.0

## 3.2.0 - 2026-09-27

### What's Changed

* ci: standardize dependabot config by @jeffersongoncalves in https://github.com/jeffersongoncalves/filament-scanner-guard/pull/13
* ci: standardize tests workflow (3.x) by @jeffersongoncalves in https://github.com/jeffersongoncalves/filament-scanner-guard/pull/19
* ci: standardize tests workflow (3.x) by @jeffersongoncalves in https://github.com/jeffersongoncalves/filament-scanner-guard/pull/22
* fix: keep bans-per-day chart history after purge/unban (3.x) by @jeffersongoncalves in https://github.com/jeffersongoncalves/filament-scanner-guard/pull/24

**Full Changelog**: https://github.com/jeffersongoncalves/filament-scanner-guard/compare/3.1.0...3.2.0

## 3.1.0 - 2026-09-22

### What's new (Filament v5)

- **Export:** CSV/XLSX/PDF export as a header action and a bulk action, using `jeffersongoncalves/filament-action-export` `^3.7`. It runs synchronously, so no queue or migrations are needed. `matched_value` is exported in full, and values that start with a spreadsheet formula character are escaped. (#6)
- **Ban details:** a view page with an infolist, plus an **Extend** action (1 hour, 1 day, 1 week or 1 month) and a **Purge expired** header action. (#10)
- **Metrics charts:** bans per day for the last 14 days, bans by reason and top matched values. (#10)
- **Translations:** 17 new locales (ar, az, de, es, fa, fr, hi, it, ja, nl, pl, pt, ru, tr, uk, uz, zh_CN). (#2, #8)

Thanks to @Elvin-Qulizade for the translations, charts and ban-details work.

**Full Changelog**: https://github.com/jeffersongoncalves/filament-scanner-guard/compare/3.0.1...3.1.0

## 3.0.1 - 2026-09-13

**Full Changelog**: https://github.com/jeffersongoncalves/filament-scanner-guard/compare/3.0.0...3.0.1

## 3.0.0 - 2026-09-13

### What's Changed

* build(deps): bump the all-actions group with 2 updates by @dependabot[bot] in https://github.com/jeffersongoncalves/filament-scanner-guard/pull/1

### New Contributors

* @dependabot[bot] made their first contribution in https://github.com/jeffersongoncalves/filament-scanner-guard/pull/1

**Full Changelog**: https://github.com/jeffersongoncalves/filament-scanner-guard/commits/3.0.0

## [Unreleased]
