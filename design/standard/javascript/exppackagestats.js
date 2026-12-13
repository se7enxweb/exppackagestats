/*
 * exppackagestats: the interactive parts of a statistics section (templates exppackagestats/section.tpl).
 * Each element with data-pks="<source>" reads its JSON (data-pks-json) once, when it comes near the screen or on
 * the first use of a control, and then:
 *   - draws the chart of all packages together: range 30d, 90d, 1y or all; daily, weekly or monthly sums; a
 *     crosshair with the value on hover, touch and the arrow keys;
 *   - renders the package rows from the JSON, so the table can be sorted, searched and shown in full;
 *   - switches between the table and cards (remembered in localStorage).
 * Copy buttons ([data-pks-copy="#id"]) copy the text of #id. Without JavaScript the server-rendered rows, tiles
 * and links stay; nothing here asks npm or Packagist, only the site's own JSON.
 */
(function () {
    'use strict';

    var sections = document.querySelectorAll('[data-pks]');
    var lang = document.documentElement.getAttribute('lang') || 'en-US';
    var fmt;
    try { fmt = new Intl.NumberFormat(lang, { maximumFractionDigits: 0 }); } catch (e) { fmt = new Intl.NumberFormat('en-US'); }
    var SVGNS = 'http://www.w3.org/2000/svg';
    var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    function num(n) { return fmt.format(n); }
    function signed(n) { return (n > 0 ? '+' : (n < 0 ? '−' : '')) + num(Math.abs(n)); }
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function short(n) {
        if (n >= 1e6) { return (Math.round(n / 1e5) / 10) + 'M'; }
        if (n >= 1e4) { return Math.round(n / 1e3) + 'k'; }
        if (n >= 1e3) { return (Math.round(n / 100) / 10) + 'k'; }
        return String(n);
    }
    function dayToDate(day) { var p = day.split('-'); return new Date(Date.UTC(+p[0], +p[1] - 1, +p[2])); }
    function dateToDay(d) { return d.toISOString().slice(0, 10); }
    function label(d) { return MONTHS[d.getUTCMonth()] + ' ' + d.getUTCDate() + ', ' + d.getUTCFullYear(); }
    function el(name, attrs) {
        var node = document.createElementNS(SVGNS, name);
        Object.keys(attrs || {}).forEach(function (k) { node.setAttribute(k, attrs[k]); });
        return node;
    }

    /* ---------- copy ---------- */
    document.addEventListener('click', function (event) {
        var button = event.target.closest ? event.target.closest('[data-pks-copy]') : null;
        if (!button) { return; }
        var source = document.querySelector(button.getAttribute('data-pks-copy'));
        if (!source) { return; }
        var text = source.textContent.trim();
        function done(ok) {
            button.textContent = ok ? 'Copied' : 'Select and copy';
            button.classList.toggle('is-copied', ok);
            window.setTimeout(function () { button.textContent = 'Copy'; button.classList.remove('is-copied'); }, 2000);
        }
        function fallback() {
            var area = document.createElement('textarea');
            area.value = text;
            area.setAttribute('readonly', '');
            area.className = 'pks-sr';
            document.body.appendChild(area);
            area.select();
            var ok = false;
            try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
            document.body.removeChild(area);
            done(ok);
        }
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(function () { done(true); }, fallback);
        } else {
            fallback();
        }
    });

    if (!sections.length) { return; }

    /* ---------- series ---------- */
    function points(daily, range, group) {
        var out = [];
        if (!daily || !daily.start || !daily.d || !daily.d.length) { return out; }
        var start = dayToDate(daily.start);
        var values = daily.d;
        var from = range > 0 ? Math.max(0, values.length - range) : 0;
        var bucket = null;
        for (var i = from; i < values.length; i++) {
            var d = new Date(start.getTime() + i * 86400000);
            var key;
            if (group === 'week') {
                // weeks start on Monday
                var monday = new Date(d.getTime() - ((d.getUTCDay() + 6) % 7) * 86400000);
                key = dateToDay(monday);
            } else if (group === 'month') {
                key = d.toISOString().slice(0, 7);
            } else {
                key = dateToDay(d);
            }
            if (!bucket || bucket.key !== key) {
                bucket = { key: key, date: group === 'month' ? new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), 1)) : (group === 'week' ? dayToDate(key) : d), last: d, value: 0, days: 0 };
                out.push(bucket);
            }
            bucket.value += values[i];
            bucket.last = d;
            bucket.days++;
        }
        return out;
    }

    function niceMax(max) {
        if (max <= 4) { return 4; }
        var step = Math.pow(10, Math.floor(Math.log10(max / 4)));
        var unit = [1, 2, 2.5, 5, 10].map(function (m) { return m * step; }).filter(function (s) { return s * 4 >= max; })[0];
        return unit * 4;
    }

    /* ---------- chart ---------- */
    function Chart(section, data, unit) {
        this.section = section;
        this.plot = section.querySelector('[data-pks-plot]');
        this.data = data;
        this.unit = unit;
        var pressed = section.querySelector('[data-pks-range][aria-pressed="true"]');
        this.range = pressed ? parseInt(pressed.getAttribute('data-pks-range'), 10) || 0 : 0;
        this.group = 'day';
        this.focus = -1;
        var self = this;
        section.querySelectorAll('[data-pks-range]').forEach(function (b) {
            b.addEventListener('click', function () {
                self.range = parseInt(b.getAttribute('data-pks-range'), 10) || 0;
                section.querySelectorAll('[data-pks-range]').forEach(function (o) { o.setAttribute('aria-pressed', o === b ? 'true' : 'false'); });
                self.draw();
            });
        });
        section.querySelectorAll('[data-pks-group]').forEach(function (b) {
            b.addEventListener('click', function () {
                self.group = b.getAttribute('data-pks-group');
                section.querySelectorAll('[data-pks-group]').forEach(function (o) { o.setAttribute('aria-pressed', o === b ? 'true' : 'false'); });
                self.draw();
            });
        });
        this.plot.setAttribute('tabindex', '0');
        this.plot.setAttribute('role', 'img');
        this.plot.addEventListener('keydown', function (e) {
            if (!self.pts || !self.pts.length) { return; }
            if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
                e.preventDefault();
                var i = self.focus < 0 ? self.pts.length - 1 : self.focus + (e.key === 'ArrowLeft' ? -1 : 1);
                self.show(Math.max(0, Math.min(self.pts.length - 1, i)));
            } else if (e.key === 'Escape') {
                self.hide();
            }
        });
        this.plot.addEventListener('blur', function () { self.hide(); });
        if (window.ResizeObserver) {
            var width = 0;
            new ResizeObserver(function (entries) {
                var w = Math.round(entries[0].contentRect.width);
                if (w !== width) { width = w; self.draw(); }
            }).observe(this.plot);
        } else {
            window.addEventListener('resize', function () { self.draw(); });
        }
        this.draw();
    }

    Chart.prototype.draw = function () {
        var plot = this.plot;
        var pts = points(this.data.daily, this.range, this.group);
        this.pts = pts;
        this.focus = -1;
        plot.textContent = '';
        var w = plot.clientWidth || 600;
        var h = plot.clientHeight || 260;
        if (!pts.length) {
            var p = document.createElement('p');
            p.className = 'pks-plot-note';
            p.textContent = 'No daily figures yet.';
            plot.appendChild(p);
            return;
        }
        var left = 44, right = 8, top = 10, bottom = 24;
        var iw = Math.max(10, w - left - right), ih = Math.max(10, h - top - bottom);
        var max = 0, sum = 0;
        pts.forEach(function (pt) { if (pt.value > max) { max = pt.value; } sum += pt.value; });
        var ymax = niceMax(max);
        var n = pts.length;
        var bars = this.group !== 'day' || n <= 45;
        var slot = iw / n;
        function x(i) { return left + (bars ? slot * (i + 0.5) : (n === 1 ? iw / 2 : i * iw / (n - 1))); }
        function y(v) { return top + ih - (v / ymax) * ih; }
        this.x = x;
        this.y = y;

        var svg = el('svg', { 'class': 'pks-svg', width: w, height: h, viewBox: '0 0 ' + w + ' ' + h, 'aria-hidden': 'true' });
        for (var g = 0; g <= 4; g++) {
            var gv = ymax * g / 4;
            var gy = Math.round(y(gv)) + 0.5;
            svg.appendChild(el('line', { 'class': 'pks-grid', x1: left, x2: w - right, y1: gy, y2: gy }));
            var t = el('text', { 'class': 'pks-axis', x: left - 6, y: gy + 4, 'text-anchor': 'end' });
            t.textContent = short(gv);
            svg.appendChild(t);
        }
        var ticks = Math.max(2, Math.min(6, Math.floor(iw / 110)));
        var group = this.group;
        for (var k = 0; k < ticks; k++) {
            var idx = Math.round(k * (n - 1) / (ticks - 1));
            if (n === 1 && k > 0) { break; }
            var d = pts[idx].date;
            var tx = el('text', { 'class': 'pks-axis', x: x(idx), y: h - 6, 'text-anchor': k === 0 && !bars ? 'start' : (k === ticks - 1 && !bars ? 'end' : 'middle') });
            tx.textContent = group === 'month' ? MONTHS[d.getUTCMonth()] + ' ' + d.getUTCFullYear() : MONTHS[d.getUTCMonth()] + ' ' + d.getUTCDate() + (n > 400 || group !== 'day' ? ' ' + String(d.getUTCFullYear()).slice(2) : '');
            svg.appendChild(tx);
        }
        if (bars) {
            var bw = Math.max(1, slot - Math.min(4, slot * 0.25));
            pts.forEach(function (pt, i) {
                var by = y(pt.value), bh = Math.max(0, top + ih - by);
                if (bh <= 0) { return; }
                var r = Math.min(4, bw / 2, bh);
                // rounded on top, square on the baseline
                var x0 = x(i) - bw / 2, x1 = x0 + bw, base = top + ih;
                svg.appendChild(el('path', { 'class': 'pks-bar', d: 'M' + x0 + ',' + base + 'V' + (by + r) + 'Q' + x0 + ',' + by + ' ' + (x0 + r) + ',' + by + 'H' + (x1 - r) + 'Q' + x1 + ',' + by + ' ' + x1 + ',' + (by + r) + 'V' + base + 'Z' }));
            });
        } else {
            var line = pts.map(function (pt, i) { return (i ? 'L' : 'M') + x(i).toFixed(1) + ',' + y(pt.value).toFixed(1); }).join('');
            svg.appendChild(el('path', { 'class': 'pks-area', d: line + 'L' + x(n - 1).toFixed(1) + ',' + (top + ih) + 'L' + x(0).toFixed(1) + ',' + (top + ih) + 'Z' }));
            svg.appendChild(el('path', { 'class': 'pks-line', d: line }));
        }
        this.cross = el('line', { 'class': 'pks-cross', y1: top, y2: top + ih, visibility: 'hidden' });
        this.dot = el('circle', { 'class': 'pks-dot', r: 4.5, visibility: 'hidden' });
        svg.appendChild(this.cross);
        svg.appendChild(this.dot);
        plot.appendChild(svg);
        this.tip = document.createElement('div');
        this.tip.className = 'pks-tip';
        this.tip.hidden = true;
        plot.appendChild(this.tip);

        var names = { day: 'daily', week: 'weekly', month: 'monthly' };
        var rangeName = this.range ? 'the last ' + this.range + ' days' : 'all time';
        plot.setAttribute('aria-label', 'Chart of ' + this.unit + ', ' + names[this.group] + ' sums, ' + rangeName + ': ' + num(sum) + ' in all, at most ' + num(max) + ' in one ' + ({ day: 'day', week: 'week', month: 'month' })[this.group] + '. Arrow keys read each value.');

        var self = this;
        function at(clientX) {
            var rect = svg.getBoundingClientRect();
            var px = clientX - rect.left;
            var i = bars ? Math.floor((px - left) / slot) : Math.round((px - left) / (iw / Math.max(1, n - 1)));
            return Math.max(0, Math.min(n - 1, i));
        }
        svg.addEventListener('pointermove', function (e) { self.show(at(e.clientX)); });
        svg.addEventListener('pointerdown', function (e) { self.show(at(e.clientX)); });
        svg.addEventListener('pointerleave', function (e) { if (e.pointerType === 'mouse') { self.hide(); } });
    };

    Chart.prototype.show = function (i) {
        var pt = this.pts[i];
        if (!pt) { return; }
        this.focus = i;
        var cx = this.x(i), cy = this.y(pt.value);
        this.cross.setAttribute('x1', cx);
        this.cross.setAttribute('x2', cx);
        this.cross.setAttribute('visibility', 'visible');
        this.dot.setAttribute('cx', cx);
        this.dot.setAttribute('cy', cy);
        this.dot.setAttribute('visibility', 'visible');
        var when = this.group === 'day' ? label(pt.date)
            : (this.group === 'week' ? 'Week of ' + label(pt.date) + (pt.days < 7 ? ' (' + pt.days + ' days)' : '')
                : MONTHS[pt.date.getUTCMonth()] + ' ' + pt.date.getUTCFullYear() + (pt.days < 28 ? ' (' + pt.days + ' days)' : ''));
        this.tip.innerHTML = '<b>' + esc(num(pt.value)) + '</b><span>' + esc(this.unit) + ', ' + esc(when) + '</span>';
        this.tip.hidden = false;
        var pw = this.plot.clientWidth, tw = this.tip.offsetWidth;
        var lx = cx + 12;
        if (lx + tw > pw) { lx = cx - tw - 12; }
        this.tip.style.left = Math.max(0, lx) + 'px';
    };

    Chart.prototype.hide = function () {
        if (!this.tip) { return; }
        this.focus = -1;
        this.tip.hidden = true;
        this.cross.setAttribute('visibility', 'hidden');
        this.dot.setAttribute('visibility', 'hidden');
    };

    /* ---------- table ---------- */
    function rowHtml(row, src, label, index) {
        var id = 'pks-' + src + '-j-' + index;
        var meta = [];
        if (row.version) { meta.push('<span>' + esc(row.version) + (row.published ? ', <time datetime="' + esc(row.published) + '">' + esc(row.published) + '</time>' : '') + '</span>'); }
        if (row.license) { meta.push('<span>' + esc(row.license) + '</span>'); }
        if (row.size_label) { meta.push('<span>' + esc(row.size_label) + ' unpacked</span>'); }
        return '<tr class="pks-row' + (row.mover > 0 ? ' is-mover' : '') + '">' +
            '<td class="pks-n">' + row.rank + '</td>' +
            '<th scope="row" class="pks-pkg"><a class="pks-name" href="' + esc(row.url) + '">' + esc(row.name) + '</a>' +
            (row.mover > 0 ? ' <span class="pks-badge">Top mover ' + row.mover + ': ' + esc(signed(row.delta_week)) + ' this week</span>' : '') +
            (row.description ? '<span class="pks-desc">' + esc(row.description) + '</span>' : '') +
            '<span class="pks-meta">' + meta.join('') + '</span>' +
            '<span class="pks-links"><a href="' + esc(row.url) + '">' + esc(label) + '</a>' + (row.repository ? '<a href="' + esc(row.repository) + '">Repository</a>' : '') + '</span>' +
            '<span class="pks-install"><code id="' + id + '">' + esc(row.install) + '</code><button type="button" class="pks-copy" data-pks-copy="#' + id + '" aria-label="Copy: ' + esc(row.install) + '">Copy</button></span></th>' +
            '<td class="pks-num" data-label="Last day">' + num(row.day) + '</td>' +
            '<td class="pks-num" data-label="Last 7 days">' + num(row.week) + '</td>' +
            '<td class="pks-num" data-label="Last 30 days">' + num(row.month) + '</td>' +
            '<td class="pks-num pks-total" data-label="All time">' + num(row.total) + '</td>' +
            '<td class="pks-trend" data-label="Last 12 weeks"><svg class="pks-spark" viewBox="0 0 100 24" preserveAspectRatio="none" aria-hidden="true" focusable="false"><polyline points="' + esc(row.spark) + '"/></svg></td>' +
            '</tr>';
    }

    function setup(section) {
        var src = section.getAttribute('data-pks');
        var url = section.getAttribute('data-pks-json');
        var unit = section.getAttribute('data-pks-unit') || 'downloads';
        var limit = parseInt(section.getAttribute('data-pks-limit'), 10) || 25;
        var label = src === 'npm' ? 'npm' : (src === 'packagist' ? 'Packagist' : src);
        var table = section.querySelector('[data-pks-table]');
        if (!table) { return; }
        var wrap = table.parentNode;
        var body = section.querySelector('[data-pks-rows]');
        var search = section.querySelector('[data-pks-search]');
        var count = section.querySelector('[data-pks-count]');
        var more = section.querySelector('[data-pks-more]');
        var state = { sort: 'rank', dir: 1, query: '', all: false };
        var data = null, loading = null;

        ['[data-pks-controls]', '[data-pks-tools]', '[data-pks-more]'].forEach(function (s) {
            var node = section.querySelector(s);
            if (node) { node.hidden = false; }
        });
        section.querySelectorAll('[data-pks-nojs]').forEach(function (n) { n.hidden = true; });

        function load() {
            if (!loading) {
                loading = fetch(url, { credentials: 'omit', headers: { Accept: 'application/json' } })
                    .then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.json(); })
                    .then(function (json) {
                        data = json;
                        new Chart(section, json, unit);
                        render();
                        return json;
                    })
                    .catch(function () {
                        var plot = section.querySelector('[data-pks-plot]');
                        if (plot) { plot.innerHTML = '<p class="pks-plot-note">The chart could not be loaded; every figure is in the table below.</p>'; }
                        if (more) { more.hidden = true; }
                        section.querySelectorAll('[data-pks-nojs]').forEach(function (n) { n.hidden = false; });
                    });
            }
            return loading;
        }

        function render() {
            if (!data) { return; }
            var rows = (data.packages || []).slice();
            var q = state.query.trim().toLowerCase();
            if (q) {
                rows = rows.filter(function (r) { return (r.name + ' ' + (r.description || '')).toLowerCase().indexOf(q) !== -1; });
            }
            var key = state.sort, dir = state.dir;
            rows.sort(function (a, b) {
                var va = a[key], vb = b[key];
                if (key === 'name') { va = String(va).toLowerCase(); vb = String(vb).toLowerCase(); }
                if (va < vb) { return -dir; }
                if (va > vb) { return dir; }
                return a.rank - b.rank;
            });
            var total = rows.length;
            var shown = q || state.all ? rows : rows.slice(0, limit);
            body.innerHTML = shown.length ? shown.map(function (r, i) { return rowHtml(r, src, label, i + 1); }).join('')
                : '<tr><td class="pks-empty" colspan="7">No package matches “' + esc(state.query) + '”.</td></tr>';
            var all = (data.packages || []).length;
            if (count) {
                count.textContent = q ? total + ' of ' + all + ' packages match' : 'Showing ' + shown.length + ' of ' + all + ' packages';
            }
            if (more) {
                more.hidden = !!q || all <= limit;
                more.textContent = state.all ? 'Show the top ' + limit + ' only' : 'Show all ' + num(all) + ' packages';
            }
        }

        // sortable headings
        table.querySelectorAll('thead th[data-pks-sort]').forEach(function (th) {
            var key = th.getAttribute('data-pks-sort');
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'pks-sort';
            button.textContent = th.textContent;
            th.textContent = '';
            th.appendChild(button);
            button.addEventListener('click', function () {
                var text = key === 'name' || key === 'rank';
                if (state.sort === key) { state.dir = -state.dir; } else { state.sort = key; state.dir = text ? 1 : -1; }
                table.querySelectorAll('thead th').forEach(function (o) { o.removeAttribute('aria-sort'); });
                th.setAttribute('aria-sort', state.dir === 1 ? 'ascending' : 'descending');
                load().then(render);
            });
        });

        if (search) {
            var timer = 0;
            search.addEventListener('input', function () {
                window.clearTimeout(timer);
                timer = window.setTimeout(function () { state.query = search.value; load().then(render); }, 120);
            });
        }
        if (more) {
            more.addEventListener('click', function () { state.all = !state.all; load().then(render); });
        }

        // table or cards
        var buttons = section.querySelectorAll('[data-pks-view]');
        function setView(view) {
            var cards = view === 'cards';
            table.classList.toggle('is-cards', cards);
            wrap.classList.toggle('is-cards', cards);
            buttons.forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-pks-view') === view ? 'true' : 'false'); });
        }
        var saved = null;
        try { saved = window.localStorage.getItem('pks-view'); } catch (e) { saved = null; }
        if (saved === 'cards') { setView('cards'); }
        buttons.forEach(function (b) {
            b.addEventListener('click', function () {
                var view = b.getAttribute('data-pks-view');
                setView(view);
                try { window.localStorage.setItem('pks-view', view); } catch (e) { /* private mode */ }
            });
        });

        if (count && body) {
            count.textContent = 'Showing ' + body.rows.length + ' packages';
        }

        if ('IntersectionObserver' in window) {
            var seen = new IntersectionObserver(function (entries) {
                if (entries.some(function (e) { return e.isIntersecting; })) { seen.disconnect(); load(); }
            }, { rootMargin: '600px 0px' });
            seen.observe(section);
        } else {
            load();
        }
    }

    /* ---------- setup wizard runs (templates exppackagestats/wizard.tpl) ---------- */
    function setupWizard(section) {
        var url = section.getAttribute('data-pks-json');
        var controls = section.querySelector('[data-pks-controls]');
        if (!url || !section.querySelector('[data-pks-plot]')) { return; }
        if (controls) { controls.hidden = false; }
        var started = false;
        function load() {
            if (started) { return; }
            started = true;
            fetch(url, { credentials: 'omit', headers: { Accept: 'application/json' } })
                .then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.json(); })
                .then(function (json) {
                    var data = { daily: json.daily };
                    var chart = new Chart(section, data, 'runs');
                    section.querySelectorAll('[data-pks-series]').forEach(function (b) {
                        b.addEventListener('click', function () {
                            var key = b.getAttribute('data-pks-series');
                            data.daily = json[key] || json.daily;
                            chart.unit = key === 'daily' ? 'runs' : 'installations';
                            section.querySelectorAll('[data-pks-series]').forEach(function (o) { o.setAttribute('aria-pressed', o === b ? 'true' : 'false'); });
                            chart.draw();
                        });
                    });
                })
                .catch(function () {
                    var plot = section.querySelector('[data-pks-plot]');
                    if (plot) { plot.innerHTML = '<p class="pks-plot-note">The chart could not be loaded; every figure is in the table below.</p>'; }
                    if (controls) { controls.hidden = true; }
                });
        }
        if ('IntersectionObserver' in window) {
            var seen = new IntersectionObserver(function (entries) {
                if (entries.some(function (e) { return e.isIntersecting; })) { seen.disconnect(); load(); }
            }, { rootMargin: '600px 0px' });
            seen.observe(section);
        } else {
            load();
        }
    }

    Array.prototype.forEach.call(sections, function (section) {
        if (section.hasAttribute('data-pks-wizard')) { setupWizard(section); return; }
        if (section.querySelector('[data-pks-table]')) { setup(section); }
    });
}());
