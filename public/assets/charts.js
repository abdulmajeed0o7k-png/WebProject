// Report charts (presentation only). Each .chart-canvas carries its rows in data-series as JSON
// ([{ "label": "...", "value": 3, "text": "3 items" }]) and the same rows stay in the report's data table,
// so the figures remain readable without scripts. Charts are drawn as SVG with DOM methods only, which the
// page's content security policy allows, and redraw when their container changes width.
const SVG = 'http://www.w3.org/2000/svg';
const INK = '#12282f';
const MUTED = '#536971';
const GRID = '#e3eaeb';
const SERIES = '#0a6b67'; // One series per chart, in the portal teal.
const SURFACE = '#ffffff';

function svgNode(name, attributes = {}, text = '') {
    const node = document.createElementNS(SVG, name);
    Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, String(value)));
    if (text !== '') node.textContent = text;
    return node;
}

// Clean axis ticks: 0, then whole steps of 1, 2 or 5 times a power of ten.
// Counts (whole numbers) never get fractional ticks.
function niceTicks(max, whole, count = 4) {
    if (max <= 0) return [0, 1];
    const raw = max / count;
    const power = 10 ** Math.floor(Math.log10(raw));
    let step = [1, 2, 5, 10].map((factor) => factor * power).find((candidate) => candidate >= raw);
    if (whole) step = Math.max(1, Math.round(step));
    const ticks = [];
    for (let tick = 0; tick <= max + step * 0.001; tick += step) ticks.push(Number(tick.toFixed(6)));
    if (ticks[ticks.length - 1] < max) ticks.push(Number((ticks[ticks.length - 1] + step).toFixed(6)));
    return ticks;
}

function tickText(value) {
    return value >= 10000 ? `${Math.round(value / 1000)}K` : value.toLocaleString('en-MY', { maximumFractionDigits: 2 });
}

// A bar path with a 4px rounded data end and a square baseline.
function barPath(x, y, width, height) {
    const r = Math.min(4, width / 2, height / 2);
    return `M${x},${y}H${x + width - r}Q${x + width},${y} ${x + width},${y + r}V${y + height - r}`
        + `Q${x + width},${y + height} ${x + width - r},${y + height}H${x}Z`;
}

function tooltipFor(holder) {
    let tip = holder.querySelector('.chart-tooltip');
    if (!tip) {
        tip = document.createElement('div');
        tip.className = 'chart-tooltip';
        tip.setAttribute('role', 'status');
        tip.hidden = true;
        holder.append(tip);
    }
    return {
        show(title, detail, x, y) {
            tip.replaceChildren();
            const heading = document.createElement('strong');
            heading.textContent = title;
            const line = document.createElement('span');
            line.textContent = detail;
            tip.append(heading, line);
            tip.hidden = false;
            const left = Math.min(Math.max(x, tip.offsetWidth / 2 + 4), holder.clientWidth - tip.offsetWidth / 2 - 4);
            tip.style.left = `${left}px`;
            tip.style.top = `${Math.max(y - tip.offsetHeight - 10, 0)}px`;
        },
        hide() { tip.hidden = true; },
    };
}

function horizontalBars(holder, rows, width) {
    const labelWidth = Math.min(Math.max(width * 0.34, 90), 190);
    const valueRoom = 64;
    const band = 34;
    const thickness = 18;
    const height = rows.length * band + 26;
    const plot = Math.max(width - labelWidth - valueRoom, 40);
    const max = Math.max(...rows.map((row) => row.value));
    const ticks = niceTicks(max, rows.every((row) => Number.isInteger(row.value)));
    const top = ticks[ticks.length - 1] || 1;
    const scale = (value) => (value / top) * plot;
    const svg = svgNode('svg', { viewBox: `0 0 ${width} ${height}`, width, height, class: 'chart-svg', 'aria-hidden': 'true' });
    ticks.forEach((tick) => {
        const x = labelWidth + scale(tick);
        svg.append(svgNode('line', { x1: x, x2: x, y1: 0, y2: rows.length * band, stroke: GRID, 'stroke-width': 1 }));
        svg.append(svgNode('text', { x, y: rows.length * band + 18, 'text-anchor': 'middle', fill: MUTED, 'font-size': 12 }, tickText(tick)));
    });
    const tip = tooltipFor(holder);
    rows.forEach((row, index) => {
        const y = index * band + (band - thickness) / 2;
        const group = svgNode('g', { class: 'chart-mark', tabindex: 0, role: 'img', 'aria-label': `${row.label}: ${row.text}` });
        group.append(svgNode('rect', { x: 0, y: index * band, width, height: band, fill: 'transparent' })); // Hit area.
        group.append(svgNode('text', { x: labelWidth - 10, y: y + thickness / 2 + 4, 'text-anchor': 'end', fill: INK, 'font-size': 13 },
            row.label.length > 26 ? `${row.label.slice(0, 25)}…` : row.label));
        group.append(svgNode('path', { d: barPath(labelWidth, y, Math.max(scale(row.value), 2), thickness), fill: SERIES }));
        group.append(svgNode('text', { x: labelWidth + scale(row.value) + 8, y: y + thickness / 2 + 4, fill: INK, 'font-size': 13, 'font-weight': 600 },
            row.short ?? tickText(row.value)));
        const show = () => tip.show(row.label, row.text, labelWidth + scale(row.value) / 2, y);
        group.addEventListener('pointerenter', show);
        group.addEventListener('focus', show);
        group.addEventListener('pointerleave', tip.hide);
        group.addEventListener('blur', tip.hide);
        svg.append(group);
    });
    return svg;
}

function lineChart(holder, rows, width) {
    const height = 220;
    const pad = { left: 40, right: 22, top: 18, bottom: 30 };
    const plotWidth = Math.max(width - pad.left - pad.right, 60);
    const plotHeight = height - pad.top - pad.bottom;
    const max = Math.max(...rows.map((row) => row.value));
    const ticks = niceTicks(max, rows.every((row) => Number.isInteger(row.value)));
    const top = ticks[ticks.length - 1] || 1;
    const x = (index) => pad.left + (rows.length === 1 ? plotWidth / 2 : (index / (rows.length - 1)) * plotWidth);
    const y = (value) => pad.top + plotHeight - (value / top) * plotHeight;
    const svg = svgNode('svg', { viewBox: `0 0 ${width} ${height}`, width, height, class: 'chart-svg', 'aria-hidden': 'true' });
    ticks.forEach((tick) => {
        svg.append(svgNode('line', { x1: pad.left, x2: pad.left + plotWidth, y1: y(tick), y2: y(tick), stroke: GRID, 'stroke-width': 1 }));
        svg.append(svgNode('text', { x: pad.left - 8, y: y(tick) + 4, 'text-anchor': 'end', fill: MUTED, 'font-size': 12 }, tickText(tick)));
    });
    // Label every month when they fit, otherwise every second or third one, counting back from the latest.
    const every = Math.ceil(rows.length / Math.max(Math.floor(plotWidth / 64), 1));
    rows.forEach((row, index) => {
        if ((rows.length - 1 - index) % every === 0) {
            const anchor = index === rows.length - 1 && rows.length > 1 ? 'end' : (index === 0 && rows.length > 1 ? 'start' : 'middle');
            svg.append(svgNode('text', { x: x(index) + (anchor === 'end' ? 6 : 0), y: height - 8, 'text-anchor': anchor, fill: MUTED, 'font-size': 12 }, row.label));
        }
    });
    const points = rows.map((row, index) => `${x(index)},${y(row.value)}`);
    svg.append(svgNode('path', { d: `M${x(0)},${y(0)}L${points.join('L')}L${x(rows.length - 1)},${y(0)}Z`, fill: SERIES, 'fill-opacity': 0.1 }));
    svg.append(svgNode('path', { d: `M${points.join('L')}`, fill: 'none', stroke: SERIES, 'stroke-width': 2, 'stroke-linejoin': 'round', 'stroke-linecap': 'round' }));
    const last = rows.length - 1;
    svg.append(svgNode('circle', { cx: x(last), cy: y(rows[last].value), r: 4, fill: SERIES, stroke: SURFACE, 'stroke-width': 2 }));
    svg.append(svgNode('text', { x: x(last) - 8, y: Math.max(y(rows[last].value) - 8, 12), 'text-anchor': 'end', fill: INK, 'font-size': 13, 'font-weight': 600 },
        tickText(rows[last].value)));

    // Crosshair and tooltip follow the nearest month; arrow keys move it when the chart has focus.
    const crosshair = svgNode('line', { y1: pad.top, y2: pad.top + plotHeight, stroke: MUTED, 'stroke-width': 1, visibility: 'hidden' });
    const marker = svgNode('circle', { r: 5, fill: SERIES, stroke: SURFACE, 'stroke-width': 2, visibility: 'hidden' });
    svg.append(crosshair, marker);
    const tip = tooltipFor(holder);
    let current = last;
    const focus = (index) => {
        current = Math.min(Math.max(index, 0), last);
        const row = rows[current];
        crosshair.setAttribute('x1', x(current));
        crosshair.setAttribute('x2', x(current));
        marker.setAttribute('cx', x(current));
        marker.setAttribute('cy', y(row.value));
        crosshair.setAttribute('visibility', 'visible');
        marker.setAttribute('visibility', 'visible');
        tip.show(row.label, row.text, x(current), y(row.value));
    };
    const clear = () => {
        crosshair.setAttribute('visibility', 'hidden');
        marker.setAttribute('visibility', 'hidden');
        tip.hide();
    };
    const hit = svgNode('rect', { x: pad.left - 10, y: 0, width: plotWidth + 20, height, fill: 'transparent' });
    hit.addEventListener('pointermove', (event) => {
        const box = svg.getBoundingClientRect();
        const position = ((event.clientX - box.left) / box.width) * width;
        focus(Math.round(((position - pad.left) / plotWidth) * last));
    });
    hit.addEventListener('pointerleave', clear);
    svg.append(hit);
    holder.tabIndex = 0;
    holder.setAttribute('role', 'img');
    holder.addEventListener('focus', () => focus(current));
    holder.addEventListener('blur', clear);
    holder.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            focus(current + (event.key === 'ArrowRight' ? 1 : -1));
        }
    });
    return svg;
}

// Shortens labels that are wider than their column. Only charts inside [data-fit-labels] use it.
function fitLabels(chart) {
    chart.querySelectorAll('.chart-mark text:first-of-type').forEach((node) => {
        const room = Number(node.getAttribute('x'));
        let text = node.textContent.replace('…', '');
        while (text.length > 1 && node.getComputedTextLength() > room) {
            text = text.slice(0, -1).trimEnd();
            node.textContent = `${text}…`;
        }
    });
}

function draw(holder) {
    let rows;
    try {
        rows = JSON.parse(holder.dataset.series || '[]');
    } catch {
        return; // Leave the server-rendered list and table in place.
    }
    rows = rows.filter((row) => typeof row.value === 'number' && Number.isFinite(row.value));
    if (!rows.length || Math.max(...rows.map((row) => row.value)) <= 0) {
        holder.hidden = true; // The report already shows its empty-state message.
        return;
    }
    const width = Math.max(Math.floor(holder.clientWidth), 240);
    const chart = holder.dataset.chart === 'line' ? lineChart(holder, rows, width) : horizontalBars(holder, rows, width);
    holder.querySelector('svg')?.remove();
    holder.prepend(chart);
    if (holder.closest('[data-fit-labels]')) fitLabels(chart);
    if (!holder.hasAttribute('aria-label')) {
        holder.setAttribute('aria-label', `${holder.dataset.title ?? 'Chart'}. The data table below lists every value.`);
    }
    // The meter list is the no-script version of the same figures.
    holder.closest('.report-chart')?.querySelector(':scope > ul')?.setAttribute('hidden', '');
}

const charts = [...document.querySelectorAll('.chart-canvas[data-chart]')];
charts.forEach(draw);
if ('ResizeObserver' in window) {
    const widths = new WeakMap();
    const observer = new ResizeObserver((entries) => entries.forEach((entry) => {
        const width = Math.floor(entry.contentRect.width);
        if (widths.has(entry.target) && Math.abs(widths.get(entry.target) - width) > 8) draw(entry.target);
        widths.set(entry.target, width);
    }));
    charts.forEach((chart) => observer.observe(chart));
}
