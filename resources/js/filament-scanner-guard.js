// filament-scanner-guard: the fleet map (FleetMapPage) as a Cytoscape.js graph.
// A node per server or external IP, an arrow per dependency, laid out in
// layers from the apps to what they depend on. Zoom, pan and drag; a tap on a
// server opens its details. Every label is set as text by Cytoscape, never HTML.
// Cytoscape itself (resources/js/vendor) loads with the page, on first use.

const sgScripts = {}

function sgLoad(src) {
    if (window.cytoscape) {
        return Promise.resolve()
    }
    sgScripts[src] ??= new Promise((resolve, reject) => {
        const script = document.createElement('script')
        script.src = src
        script.onload = resolve
        script.onerror = reject
        document.head.append(script)
    })
    return sgScripts[src]
}

// Plain hex: Cytoscape doesn't read the oklch() colors of Filament's CSS variables.
function sgPalette() {
    return document.documentElement.classList.contains('dark')
        ? { fg: '#f4f4f5', muted: '#a1a1aa', node: '#27272a', page: '#18181b', line: '#52525b', edge: '#71717a', critical: '#f87171', warning: '#fbbf24', mysql: '#60a5fa', redis: '#f472b6' }
        : { fg: '#18181b', muted: '#71717a', node: '#ffffff', page: '#ffffff', line: '#d4d4d8', edge: '#a1a1aa', critical: '#dc2626', warning: '#d97706', mysql: '#2563eb', redis: '#db2777' }
}

// A box sized to its label (Cytoscape's width: 'label' is deprecated).
const sgLines = (node) => String(node.data('label') || '').split('\n')
const sgWidth = (node) => Math.max(...sgLines(node).map((line) => line.length)) * 7 + 28
const sgHeight = (node) => sgLines(node).length * 16 + 18

function sgStyle(p) {
    return [
        {
            selector: 'node',
            style: {
                label: 'data(label)',
                'text-wrap': 'wrap',
                'text-valign': 'center',
                'text-halign': 'center',
                'font-size': 12,
                'font-family': 'ui-sans-serif, system-ui, sans-serif',
                color: p.fg,
                'background-color': p.node,
                'border-width': 1.5,
                'border-color': p.line,
                width: sgWidth,
                height: sgHeight,
            },
        },
        { selector: 'node[type = "server"]', style: { shape: 'round-rectangle' } },
        { selector: 'node[type = "external"]', style: { shape: 'ellipse', 'border-style': 'dashed', color: p.muted, 'font-size': 11 } },
        // Every Cloudflare address in one node (FleetMapPage::graphElements()).
        { selector: 'node[type = "cloudflare"]', style: { shape: 'ellipse', 'border-color': '#f38020', 'border-width': 2.5, 'font-size': 11 } },
        // Every address of another provider set in the plugin (mapProviders()).
        { selector: 'node[type = "provider"]', style: { shape: 'ellipse', 'border-color': '#0ea5e9', 'border-width': 2.5, 'font-size': 11 } },
        { selector: 'node[severity = "critical"]', style: { 'border-color': p.critical, 'border-width': 3 } },
        { selector: 'node[severity = "high"], node[severity = "medium"]', style: { 'border-color': p.warning, 'border-width': 2.5 } },
        { selector: 'node[?stale]', style: { opacity: 0.5 } },
        { selector: 'node:selected', style: { 'overlay-color': p.fg, 'overlay-opacity': 0.08, 'overlay-padding': 4 } },
        {
            selector: 'edge',
            style: {
                'curve-style': 'bezier',
                width: 'mapData(weight, 1, 10, 1.5, 5)',
                'line-color': p.edge,
                'target-arrow-shape': 'triangle',
                'target-arrow-color': p.edge,
                'arrow-scale': 0.9,
                opacity: 0.85,
                label: 'data(label)',
                'font-size': 10,
                color: p.muted,
                'text-rotation': 'autorotate',
                'text-background-color': p.page,
                'text-background-opacity': 1,
                'text-background-padding': 2,
                'text-background-shape': 'round-rectangle',
            },
        },
        { selector: 'edge[kind = "mysql"], edge[kind = "pgsql"]', style: { 'line-color': p.mysql, 'target-arrow-color': p.mysql } },
        { selector: 'edge[kind = "redis"]', style: { 'line-color': p.redis, 'target-arrow-color': p.redis } },
        // What the search doesn't match.
        { selector: '.sg-faded', style: { opacity: 0.12 } },
    ]
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('scannerGuardFleetMap', () => ({
        selected: null,
        edge: null,
        query: '',
        cy: null,

        // Found in the DOM, not with $refs: Alpine runs init() before it reaches
        // the children, and the $refs read here would stay empty for good.
        graph() {
            return this.$el.querySelector('[data-sg-graph]')
        },

        elementsNode() {
            return this.$el.querySelector('[data-sg-elements]')
        },

        async init() {
            const box = this.graph()
            if (!box) {
                return // no server yet
            }
            await sgLoad(box.dataset.src)

            this.cy = window.cytoscape({
                container: box,
                elements: this.elements(),
                style: sgStyle(sgPalette()),
                minZoom: 0.2,
                maxZoom: 2.5,
                boxSelectionEnabled: false,
            })
            this.cy.on('tap', 'node[type = "server"]', (event) => {
                this.edge = null
                this.selected = event.target.id()
            })
            // An edge's details: what it reaches and who uses it (text only, x-text).
            this.cy.on('tap', 'edge', (event) => {
                this.selected = null
                this.edge = { ...event.target.data() }
            })
            this.layout(false)

            // The 60s poll re-renders the data, not the graph (wire:ignore).
            new MutationObserver(() => this.update()).observe(this.elementsNode(), { attributes: true, attributeFilter: ['data-elements'] })
            new MutationObserver(() => this.cy.style(sgStyle(sgPalette()))).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] })
            new ResizeObserver(() => this.cy.resize()).observe(box)
        },

        elements() {
            return JSON.parse(this.elementsNode()?.dataset.elements || '[]')
        },

        // Layers from the servers nothing points to (the apps) down to what they use.
        layout(animate) {
            const roots = this.cy.nodes().filter((node) => node.indegree(false) === 0)
            this.cy.layout({
                name: 'breadthfirst',
                directed: true,
                roots: roots.nonempty() ? roots : undefined,
                spacingFactor: 1.2,
                padding: 24,
                avoidOverlap: true,
                nodeDimensionsIncludeLabels: true,
                animate,
                animationDuration: 300,
            }).run()
        },

        fit() {
            this.cy?.fit(undefined, 24)
        },

        relayout() {
            if (this.cy) {
                this.layout(true)
            }
        },

        // Keeps where each node is; lays the graph out again only for a new one.
        update() {
            if (!this.cy) {
                return
            }
            const next = this.elements()
            const ids = new Set(next.map((element) => element.data.id))
            let added = false

            this.cy.batch(() => {
                this.cy.elements().filter((element) => !ids.has(element.id())).remove()
                for (const element of next) {
                    const current = this.cy.getElementById(element.data.id)
                    if (current.nonempty()) {
                        current.data(element.data)
                    } else {
                        this.cy.add(element)
                        added = true
                    }
                }
            })
            if (added) {
                this.layout(true)
            }
            this.search()
        },

        // Fades what doesn't match the search: a node by its label, an edge by its
        // label, what it reaches or the sites using it, and the two ends of an edge that does.
        search() {
            if (!this.cy) {
                return
            }
            const q = this.query.trim().toLowerCase()
            const all = this.cy.elements()
            all.removeClass('sg-faded')
            if (q === '') {
                return
            }
            const has = (value) => String(value ?? '').toLowerCase().includes(q)
            const edges = this.cy.edges().filter((e) => has(e.data('label')) || has(e.data('what')) || (e.data('systems') || []).some(has))
            const nodes = this.cy.nodes().filter((n) => has(n.data('label'))).union(edges.connectedNodes())
            all.difference(nodes.union(edges)).addClass('sg-faded')
        },
    }))
})
