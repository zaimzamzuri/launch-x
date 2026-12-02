/*
 * LaunchX charts: a line or bar chart drawn as SVG, with no outside library (14 KB with these comments).
 *
 *   LxChart(element, {
 *     type: 'line' | 'bar',
 *     labels: ['Jan', 'Feb', ...],      // along the bottom
 *     values: [120, 98.5, ...],         // one number per label
 *     name: 'Revenue',                  // what the numbers are (tooltip and table)
 *     label: 'Line chart of revenue',   // what the chart shows, for screen readers
 *     format: v => '$' + v,             // optional: how a value is written
 *     partial: true,                    // optional: the last value is still counting (this month so far)
 *     partialLabel: 'so far',           // optional: how that last value is described
 *   });
 *
 * The element gives the size (its width, and its height or 300px). Colours come from the
 * page's theme (--accent-ink, --surface, --border, --text, --text-2), so the chart follows
 * light and dark mode by itself. Hover or arrow keys show each value; "Show the numbers"
 * under the chart lists them all as a table.
 */
(function () {
    'use strict';
    var NS = 'http://www.w3.org/2000/svg';
    var CSS = ''
        + '.lx-chart{position:relative}'
        + '.lx-chart svg{display:block;width:100%;height:100%;overflow:visible;touch-action:pan-y}'
        + '.lx-chart svg:focus{outline:none}'
        + '.lx-chart svg:focus-visible{outline:2px solid var(--accent-ink);outline-offset:4px;border-radius:4px}'
        + '.lx-chart text{font-size:12px;fill:var(--text-2);font-variant-numeric:tabular-nums}'
        + '.lx-chart .lx-grid{stroke:var(--border);stroke-width:1;shape-rendering:crispEdges}'
        + '.lx-chart .lx-base{stroke:var(--text-2);stroke-width:1;shape-rendering:crispEdges;opacity:.5}'
        + '.lx-chart .lx-cross{stroke:var(--text-2);stroke-width:1;shape-rendering:crispEdges}'
        + '.lx-chart .lx-line{fill:none;stroke:var(--accent-ink);stroke-width:2;stroke-linejoin:round;stroke-linecap:round}'
        + '.lx-chart .lx-area{fill:var(--accent-ink);opacity:.1}'
        + '.lx-chart .lx-dot{fill:var(--accent-ink);stroke:var(--surface);stroke-width:2}'
        + '.lx-chart .lx-partial{stroke-dasharray:5 5}'
        + '.lx-chart .lx-dot.lx-open{fill:var(--surface);stroke:var(--accent-ink)}'
        + '.lx-chart .lx-bar.lx-open{opacity:.55}'
        + '.lx-chart .lx-bar{fill:var(--accent-ink);transition:opacity .12s}'
        + '.lx-chart .lx-bar.dim{opacity:.55}'
        + '.lx-chart .lx-hit{fill:transparent;cursor:crosshair}'
        + '.lx-chart-tip{position:absolute;z-index:5;pointer-events:none;background:var(--surface);color:var(--text);'
        + 'border:1px solid var(--border);border-radius:8px;padding:8px 10px;box-shadow:0 6px 20px rgba(0,0,0,.18);'
        + 'font-size:12px;line-height:1.4;white-space:nowrap}'
        + '.lx-chart-tip strong{display:block;font-size:14px;font-weight:700;font-variant-numeric:tabular-nums}'
        + '.lx-chart-tip span{color:var(--text-2)}'
        + '.lx-chart-live{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}'
        + '.lx-chart-empty{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:var(--text-2);font-size:13px}'
        + '.lx-chart-table{margin-top:10px;font-size:13px}'
        + '.lx-chart-table summary{cursor:pointer;color:var(--text-2);font-weight:600;padding:6px 0}'
        + '.lx-chart-table .lx-scroll{max-height:260px;overflow:auto;margin-top:6px}'
        + '.lx-chart-table table{width:100%;border-collapse:collapse}'
        + '.lx-chart-table th,.lx-chart-table td{text-align:left;padding:6px 8px;border-bottom:1px solid var(--border);color:var(--text)}'
        + '.lx-chart-table th{color:var(--text-2);font-weight:600}'
        + '.lx-chart-table td+td,.lx-chart-table th+th{text-align:right;font-variant-numeric:tabular-nums}';
    var styled = false, ctx = null;

    function node(name, attrs, parent) {
        var e = document.createElementNS(NS, name);
        for (var k in attrs) e.setAttribute(k, attrs[k]);
        if (parent) parent.appendChild(e);
        return e;
    }
    function width(text, font) {
        ctx = ctx || document.createElement('canvas').getContext('2d');
        ctx.font = font;
        return ctx.measureText(text).width;
    }
    // A clean top for the axis and its step: 0, 250, 500, 750, 1,000 rather than 0, 237, 474...
    function scale(max) {
        if (!(max > 0)) return { step: 1, top: 4 };
        var raw = max / 4, mag = Math.pow(10, Math.floor(Math.log10(raw))), n = raw / mag;
        var step = (n <= 1 ? 1 : n <= 2 ? 2 : n <= 2.5 ? 2.5 : n <= 5 ? 5 : 10) * mag;
        return { step: step, top: Math.ceil(max / step - 1e-9) * step };
    }
    // Axis numbers: in full under 10,000; short (10K, 2.5M) on an axis that goes past it
    function tick(v, top) {
        if (top < 10000) return (+v.toFixed(2)).toLocaleString();
        var a = Math.abs(v);
        if (a >= 1e9) return +(v / 1e9).toFixed(1) + 'B';
        if (a >= 1e6) return +(v / 1e6).toFixed(1) + 'M';
        if (a >= 1e3) return +(v / 1e3).toFixed(1) + 'K';
        return String(v);
    }

    function LxChart(host, o) {
        if (!(this instanceof LxChart)) return new LxChart(host, o);
        if (!styled) {
            var s = document.createElement('style');
            s.textContent = CSS;
            document.head.appendChild(s);
            styled = true;
        }
        var self = this;
        this.host = host;
        this.o = o;
        this.values = (o.values || []).map(function (v) { return +v || 0; });
        this.labels = (o.labels || []).map(String);
        var last = this.labels.length - 1;
        this.tipLabels = this.labels.map(function (l, i) { return o.partial && i === last ? l + ' (' + (o.partialLabel || 'so far') + ')' : l; });
        this.format = o.format || function (v) { return v.toLocaleString(); };
        this.active = -1;

        host.classList.add('lx-chart');
        host.textContent = '';
        if (!host.style.height && !host.clientHeight) host.style.height = '300px';
        this.svg = node('svg', { role: 'img', 'aria-label': o.label || o.name || 'Chart', tabindex: '0' }, host);
        this.tip = document.createElement('div');
        this.tip.className = 'lx-chart-tip';
        this.tip.hidden = true;
        host.appendChild(this.tip);
        this.live = document.createElement('div');
        this.live.className = 'lx-chart-live';
        this.live.setAttribute('aria-live', 'polite');
        host.appendChild(this.live);
        if (!this.values.length) {
            var empty = document.createElement('div');
            empty.className = 'lx-chart-empty';
            empty.textContent = o.empty || 'Nothing to show for these dates yet.';
            host.appendChild(empty);
        }
        this.table();

        this.svg.addEventListener('pointermove', function (e) { self.point(e); });
        this.svg.addEventListener('pointerleave', function () { if (document.activeElement !== self.svg) self.show(-1); });
        this.svg.addEventListener('focus', function () { self.show(self.active < 0 ? self.values.length - 1 : self.active); });
        this.svg.addEventListener('blur', function () { self.show(-1); });
        this.svg.addEventListener('keydown', function (e) {
            var n = self.values.length, i = self.active;
            if (!n) return;
            if (e.key === 'ArrowRight' || e.key === 'ArrowUp') i = Math.min(n - 1, i + 1);
            else if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') i = Math.max(0, i - 1);
            else if (e.key === 'Home') i = 0;
            else if (e.key === 'End') i = n - 1;
            else if (e.key === 'Escape') i = -1;
            else return;
            e.preventDefault();
            self.show(i);
        });
        if (window.ResizeObserver) {
            var last = 0;
            new ResizeObserver(function () {
                if (host.clientWidth !== last) { last = host.clientWidth; self.draw(); }
            }).observe(host);
        } else {
            window.addEventListener('resize', function () { self.draw(); });
        }
        this.draw();
    }

    // The numbers as a table, under the chart: the same data without hovering
    LxChart.prototype.table = function () {
        var o = this.o, d = document.createElement('details'), sm = document.createElement('summary');
        d.className = 'lx-chart-table';
        sm.textContent = 'Show the numbers';
        d.appendChild(sm);
        var wrap = document.createElement('div'), t = document.createElement('table'), head = t.createTHead().insertRow(), body = t.createTBody();
        wrap.className = 'lx-scroll';
        [o.labelsName || '', o.name || 'Value'].forEach(function (h) {
            var th = document.createElement('th');
            th.scope = 'col';
            th.textContent = h;
            head.appendChild(th);
        });
        for (var i = 0; i < this.values.length; i++) {
            var r = body.insertRow();
            r.insertCell().textContent = this.tipLabels[i] || '';
            r.insertCell().textContent = this.format(this.values[i]);
        }
        wrap.appendChild(t);
        d.appendChild(wrap);
        var old = this.host.nextElementSibling;
        if (old && old.classList.contains('lx-chart-table')) old.remove();
        this.host.insertAdjacentElement('afterend', d);
    };

    LxChart.prototype.draw = function () {
        var svg = this.svg, v = this.values, n = v.length, bar = this.o.type === 'bar';
        while (svg.firstChild) svg.removeChild(svg.firstChild);
        var W = this.host.clientWidth, H = this.host.clientHeight || 300;
        if (!W) return;
        var font = '12px ' + getComputedStyle(this.host).fontFamily;
        var sc = scale(Math.max.apply(null, v.concat([0]))), ticks = [];
        for (var t = 0; t <= sc.top + 1e-9; t += sc.step) ticks.push(t);
        var tw = Math.max.apply(null, ticks.map(function (t) { return width(tick(t, sc.top), font); }));
        var L = Math.ceil(tw) + 10, R = bar ? 4 : 10, T = 10, B = this.o.partial && n ? 48 : 26;
        var pw = Math.max(10, W - L - R), ph = Math.max(10, H - T - B);
        var band = n ? pw / n : pw;
        var x = function (i) { return bar ? L + band * (i + 0.5) : L + (n > 1 ? i * pw / (n - 1) : pw / 2); };
        var y = function (val) { return T + ph - (val / sc.top) * ph; };
        this.geo = { x: x, y: y, L: L, T: T, pw: pw, ph: ph, band: band, W: W };

        ticks.forEach(function (t) {
            var yy = Math.round(y(t)) + 0.5;
            node('line', { x1: L, x2: W - R, y1: yy, y2: yy, 'class': t === 0 ? 'lx-base' : 'lx-grid' }, svg);
            node('text', { x: L - 8, y: yy, 'text-anchor': 'end', 'dominant-baseline': 'middle' }, svg).textContent = tick(t, sc.top);
        });

        // Labels along the bottom: as many as fit without touching
        var lw = Math.max.apply(null, this.labels.map(function (s) { return width(s, font); }).concat([1]));
        var every = Math.max(1, Math.ceil(n / Math.max(1, Math.floor(pw / (lw + 14)))));
        for (var i = 0; i < n; i += every) {
            var anchor = !bar && i === 0 ? 'start' : (!bar && i === n - 1 ? 'end' : 'middle');
            node('text', { x: x(i), y: T + ph + 20, 'text-anchor': anchor }, svg).textContent = this.labels[i] || '';
        }

        this.marks = [];
        if (bar) {
            var bw = Math.max(1, Math.min(24, band - 2));
            for (var b = 0; b < n; b++) {
                var top = y(v[b]), h = T + ph - top, cx = x(b), r = Math.min(4, bw / 2, h);
                var d = h <= 0 ? '' : 'M' + (cx - bw / 2) + ',' + (T + ph) + 'V' + (top + r)
                    + 'Q' + (cx - bw / 2) + ',' + top + ' ' + (cx - bw / 2 + r) + ',' + top
                    + 'H' + (cx + bw / 2 - r) + 'Q' + (cx + bw / 2) + ',' + top + ' ' + (cx + bw / 2) + ',' + (top + r)
                    + 'V' + (T + ph) + 'Z';
                this.marks.push(node('path', { d: d, 'class': 'lx-bar' + (this.o.partial && b === n - 1 ? ' lx-open' : '') }, svg));
            }
        } else if (n) {
            var pts = v.map(function (val, k) { return x(k).toFixed(1) + ',' + y(val).toFixed(1); });
            node('path', { d: 'M' + pts.join('L') + 'L' + x(n - 1).toFixed(1) + ',' + (T + ph) + 'L' + x(0).toFixed(1) + ',' + (T + ph) + 'Z', 'class': 'lx-area' }, svg);
            var open = this.o.partial && n >= 2;
            node('path', { d: 'M' + (open ? pts.slice(0, n - 1) : pts).join('L'), 'class': 'lx-line' }, svg);
            if (open) node('path', { d: 'M' + pts.slice(n - 2).join('L'), 'class': 'lx-line lx-partial' }, svg);
            if (n <= 31) {
                for (var p = 0; p < n; p++) node('circle', { cx: x(p), cy: y(v[p]), r: 4, 'class': 'lx-dot' + (open && p === n - 1 ? ' lx-open' : '') }, svg);
            }
            this.cross = node('line', { x1: 0, x2: 0, y1: T, y2: T + ph, 'class': 'lx-cross', visibility: 'hidden' }, svg);
            this.dot = node('circle', { r: 5, 'class': 'lx-dot', visibility: 'hidden' }, svg);
        }
        // A key under the chart, not only in the tooltip: the last value is still counting
        if (this.o.partial && n) {
            var note = this.tipLabels[n - 1], kx = W - R - width(note, font) - 8, ky = H - 5;
            node('text', { x: W - R, y: ky, 'text-anchor': 'end' }, svg).textContent = note;
            if (bar) node('rect', { x: kx - 10, y: ky - 10, width: 10, height: 10, rx: 2, 'class': 'lx-bar lx-open' }, svg);
            else node('line', { x1: kx - 24, x2: kx, y1: ky - 4, y2: ky - 4, 'class': 'lx-line lx-partial' }, svg);
        }
        node('rect', { x: L, y: T, width: pw, height: ph, 'class': 'lx-hit' }, svg);
        if (this.active >= 0) this.show(this.active);
    };

    // The pointer picks the nearest label: no need to land on a thin line or a small bar
    LxChart.prototype.point = function (e) {
        var g = this.geo, n = this.values.length;
        if (!g || !n) return;
        var box = this.svg.getBoundingClientRect(), px = e.clientX - box.left;
        var i = this.o.type === 'bar' ? Math.floor((px - g.L) / g.band) : Math.round((px - g.L) / (n > 1 ? g.pw / (n - 1) : 1));
        this.show(Math.max(0, Math.min(n - 1, i)));
    };

    LxChart.prototype.show = function (i) {
        var g = this.geo, bar = this.o.type === 'bar';
        this.active = i;
        if (bar && this.marks) this.marks.forEach(function (m, k) { m.classList.toggle('dim', i >= 0 && k !== i); });
        if (!bar && this.cross) {
            var vis = i >= 0 ? 'visible' : 'hidden';
            this.cross.setAttribute('visibility', vis);
            this.dot.setAttribute('visibility', vis);
        }
        if (i < 0 || !g) { this.tip.hidden = true; return; }
        var cx = g.x(i), cy = g.y(this.values[i]);
        if (!bar) {
            var xx = Math.round(cx) + 0.5;
            this.cross.setAttribute('x1', xx);
            this.cross.setAttribute('x2', xx);
            this.dot.setAttribute('cx', cx);
            this.dot.setAttribute('cy', cy);
        }
        var tip = this.tip, value = this.format(this.values[i]), label = this.tipLabels[i] || '';
        tip.textContent = '';
        var st = document.createElement('strong'), sp = document.createElement('span');
        st.textContent = value;
        sp.textContent = label + (this.o.name ? ' · ' + this.o.name : '');
        tip.appendChild(st);
        tip.appendChild(sp);
        tip.hidden = false;
        var left = cx + 12, w = tip.offsetWidth;
        if (left + w > g.W) left = cx - 12 - w;
        tip.style.left = Math.max(0, left) + 'px';
        tip.style.top = Math.max(0, Math.min(cy - tip.offsetHeight / 2, g.T + g.ph - tip.offsetHeight)) + 'px';
        this.live.textContent = label + ': ' + value;
    };

    window.LxChart = LxChart;
})();
