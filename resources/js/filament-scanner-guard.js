// filament-scanner-guard: the fleet map (FleetMapPage). Draws the edges
// between the server cards in an SVG overlay, and again after every poll or
// resize. Labels are set as text, never HTML.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('scannerGuardFleetMap', () => ({
        selected: null,
        tab: 'map',
        severity: '',
        allServices: false,

        init() {
            const redraw = () => requestAnimationFrame(() => this.draw())
            // A hidden tab measures zero: draw again when the map shows.
            this.$watch('tab', (tab) => tab === 'map' && this.$nextTick(redraw))
            if (!this.$refs.graph) {
                return
            }
            new ResizeObserver(redraw).observe(this.$refs.graph)
            new MutationObserver(redraw).observe(this.$refs.graph, { childList: true, subtree: true, characterData: true })
            redraw()
        },

        open(id) {
            this.selected = id
        },

        draw() {
            const graph = this.$refs.graph
            const svg = this.$refs.edges
            if (!graph || !svg) {
                return
            }
            svg.replaceChildren()
            if (getComputedStyle(svg).display === 'none' || graph.offsetParent === null) {
                return
            }

            const ns = 'http://www.w3.org/2000/svg'
            const box = graph.getBoundingClientRect()
            const at = (el) => {
                const r = el.getBoundingClientRect()
                return { left: r.left - box.left + graph.scrollLeft, right: r.right - box.left + graph.scrollLeft, mid: r.top - box.top + r.height / 2 }
            }
            const node = (id) => graph.querySelector(`[data-node="${CSS.escape(id)}"]`)

            svg.setAttribute('width', graph.scrollWidth)
            svg.setAttribute('height', graph.scrollHeight)

            for (const edge of JSON.parse(graph.dataset.edges || '[]')) {
                const from = node(edge.from)
                const to = node(edge.to)
                if (!from || !to || from === to) {
                    continue // a server's own services: listed in its card
                }
                const a = at(from)
                const b = at(to)
                const forward = b.left >= a.right
                const x1 = forward ? a.right : a.left
                const x2 = forward ? b.left : b.right
                const bend = Math.max(Math.abs(x2 - x1) / 2, 40) * (forward ? 1 : -1)

                const path = document.createElementNS(ns, 'path')
                path.setAttribute('class', 'sg-map-edge')
                path.setAttribute('d', `M ${x1} ${a.mid} C ${x1 + bend} ${a.mid}, ${x2 - bend} ${b.mid}, ${x2} ${b.mid}`)
                svg.append(path)

                const label = document.createElementNS(ns, 'text')
                label.setAttribute('class', 'sg-map-edge-label')
                label.setAttribute('x', (x1 + x2) / 2)
                label.setAttribute('y', (a.mid + b.mid) / 2 - 4)
                label.setAttribute('text-anchor', 'middle')
                label.textContent = edge.label
                svg.append(label)
            }
        },
    }))
})
