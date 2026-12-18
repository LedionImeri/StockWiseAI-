/* StockWise AI – tiny SVG chart library (vanilla JS): line/area, grouped bars, horizontal bars, donut.
   Usage: <div class="chart" data-chart="line" data-source="json-script-id" data-height="260"></div> */
(function () {
  'use strict';
  const NS = 'http://www.w3.org/2000/svg';
  const css = (v) => getComputedStyle(document.documentElement).getPropertyValue(v).trim();
  const fmt = (n) => Number(n).toLocaleString('en-US', { maximumFractionDigits: 0 });
  const fmtMoney = (n) => '€' + Number(n).toLocaleString('en-US', { maximumFractionDigits: 0 });

  function el(name, attrs, parent) {
    const node = document.createElementNS(NS, name);
    for (const k in attrs) node.setAttribute(k, attrs[k]);
    if (parent) parent.appendChild(node);
    return node;
  }
  function niceMax(v) {
    if (v <= 0) return 10;
    const p = Math.pow(10, Math.floor(Math.log10(v)));
    const n = v / p;
    return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 2.5 ? 2.5 : n <= 5 ? 5 : 10) * p;
  }
  function tooltip(container) {
    let t = container.querySelector('.chart-tooltip');
    if (!t) { t = document.createElement('div'); t.className = 'chart-tooltip'; container.appendChild(t); }
    return t;
  }

  function lineChart(container, data) {
    const W = container.clientWidth || 600, H = Number(container.dataset.height || 260);
    const pad = { l: 44, r: 12, t: 12, b: 28 };
    const series = data.series;
    const n = data.labels.length;
    const max = niceMax(Math.max(1, ...series.flatMap(s => s.values)));
    const x = (i) => pad.l + (n <= 1 ? 0 : i * (W - pad.l - pad.r) / (n - 1));
    const y = (v) => pad.t + (H - pad.t - pad.b) * (1 - v / max);
    const svg = el('svg', { viewBox: `0 0 ${W} ${H}`, height: H, role: 'img', 'aria-label': data.title || 'Chart' });
    for (let i = 0; i <= 4; i++) {
      const v = max * i / 4, yy = y(v);
      el('line', { x1: pad.l, x2: W - pad.r, y1: yy, y2: yy, class: 'grid-line' }, svg);
      el('text', { x: pad.l - 8, y: yy + 4, 'text-anchor': 'end', class: 'axis-label' }, svg).textContent = fmt(v);
    }
    const step = Math.ceil(n / Math.max(1, Math.floor((W - pad.l) / 70)));
    // Regular ticks every `step` points; the last point always gets a label, replacing a tick that would overlap it.
    const ticks = [];
    for (let i = 0; i < n; i += step) ticks.push(i);
    if (ticks[ticks.length - 1] !== n - 1) {
      if (n - 1 - ticks[ticks.length - 1] < step * 0.6) ticks.pop();
      ticks.push(n - 1);
    }
    ticks.forEach(i => {
      el('text', { x: x(i), y: H - 8, 'text-anchor': i === n - 1 && n > 1 ? 'end' : (i === 0 ? 'start' : 'middle'), class: 'axis-label' }, svg).textContent = data.labels[i];
    });
    const defs = el('defs', {}, svg);
    series.forEach((s, si) => {
      const id = 'g' + Math.random().toString(36).slice(2);
      const g = el('linearGradient', { id, x1: 0, y1: 0, x2: 0, y2: 1 }, defs);
      el('stop', { offset: '0%', 'stop-color': s.color, 'stop-opacity': .28 }, g);
      el('stop', { offset: '100%', 'stop-color': s.color, 'stop-opacity': 0 }, g);
      const pts = s.values.map((v, i) => [x(i), y(v)]);
      const path = pts.map((p, i) => (i ? 'L' : 'M') + p[0].toFixed(1) + ' ' + p[1].toFixed(1)).join(' ');
      el('path', { d: path + ` L${x(n - 1)} ${y(0)} L${x(0)} ${y(0)} Z`, fill: `url(#${id})` }, svg);
      el('path', { d: path, fill: 'none', stroke: s.color, 'stroke-width': 2.2, 'stroke-linejoin': 'round', 'stroke-linecap': 'round' }, svg);
    });
    const guide = el('line', { y1: pad.t, y2: H - pad.b, stroke: css('--border-strong'), 'stroke-dasharray': '3 3', opacity: 0 }, svg);
    const dots = series.map(s => el('circle', { r: 4, fill: s.color, stroke: css('--surface'), 'stroke-width': 2, opacity: 0 }, svg));
    const tip = tooltip(container);
    const overlay = el('rect', { x: pad.l, y: pad.t, width: W - pad.l - pad.r, height: H - pad.t - pad.b, fill: 'transparent' }, svg);
    overlay.addEventListener('mousemove', (e) => {
      const r = svg.getBoundingClientRect();
      const px = (e.clientX - r.left) * (W / r.width);
      const i = Math.max(0, Math.min(n - 1, Math.round((px - pad.l) / ((W - pad.l - pad.r) / Math.max(1, n - 1)))));
      guide.setAttribute('x1', x(i)); guide.setAttribute('x2', x(i)); guide.setAttribute('opacity', 1);
      dots.forEach((d, si) => { d.setAttribute('cx', x(i)); d.setAttribute('cy', y(series[si].values[i])); d.setAttribute('opacity', 1); });
      tip.innerHTML = '<strong>' + data.labels[i] + '</strong><br>' + series.map(s => s.name + ': ' + fmt(s.values[i])).join('<br>');
      tip.style.left = (x(i) * r.width / W) + 'px';
      tip.style.top = (Math.min(...series.map(s => y(s.values[i]))) * r.height / H) + 'px';
      tip.classList.add('show');
    });
    overlay.addEventListener('mouseleave', () => { tip.classList.remove('show'); guide.setAttribute('opacity', 0); dots.forEach(d => d.setAttribute('opacity', 0)); });
    container.appendChild(svg);
  }

  function barChart(container, data) {
    const W = container.clientWidth || 600, H = Number(container.dataset.height || 260);
    const pad = { l: 48, r: 10, t: 12, b: 30 };
    const n = data.labels.length, series = data.series;
    const max = niceMax(Math.max(1, ...series.flatMap(s => s.values)));
    const y = (v) => pad.t + (H - pad.t - pad.b) * (1 - v / max);
    const svg = el('svg', { viewBox: `0 0 ${W} ${H}`, height: H, role: 'img' });
    const money = container.dataset.format === 'money';
    for (let i = 0; i <= 4; i++) {
      const v = max * i / 4;
      el('line', { x1: pad.l, x2: W - pad.r, y1: y(v), y2: y(v), class: 'grid-line' }, svg);
      el('text', { x: pad.l - 8, y: y(v) + 4, 'text-anchor': 'end', class: 'axis-label' }, svg).textContent = money ? fmtMoney(v) : fmt(v);
    }
    const groupW = (W - pad.l - pad.r) / n;
    const barW = Math.min(28, groupW * .7 / series.length);
    const tip = tooltip(container);
    const labelStep = Math.max(1, Math.ceil(62 / groupW));
    data.labels.forEach((lab, i) => {
      const gx = pad.l + groupW * i + groupW / 2;
      if (i % labelStep === 0) el('text', { x: gx, y: H - 10, 'text-anchor': 'middle', class: 'axis-label' }, svg).textContent = lab.length > 14 ? lab.slice(0, 13) + '…' : lab;
      series.forEach((s, si) => {
        const v = s.values[i];
        const bx = gx - (barW * series.length) / 2 + si * barW;
        const r = el('rect', { x: bx + 1, y: y(v), width: Math.max(2, barW - 2), height: Math.max(0, y(0) - y(v)), rx: 4, fill: s.color }, svg);
        r.addEventListener('mousemove', (e) => {
          const rr = svg.getBoundingClientRect();
          tip.innerHTML = '<strong>' + lab + '</strong><br>' + s.name + ': ' + (money ? fmtMoney(v) : fmt(v));
          tip.style.left = (e.clientX - rr.left) + 'px'; tip.style.top = (e.clientY - rr.top) + 'px';
          tip.classList.add('show');
        });
        r.addEventListener('mouseleave', () => tip.classList.remove('show'));
      });
    });
    container.appendChild(svg);
  }

  function donutChart(container, data) {
    const S = 190, R = 86, r = 58, cx = S / 2, cy = S / 2;
    const total = data.items.reduce((a, b) => a + Number(b.value), 0) || 1;
    const svg = el('svg', { viewBox: `0 0 ${S} ${S}`, height: S, role: 'img' });
    let angle = -Math.PI / 2;
    const tip = tooltip(container);
    data.items.forEach(it => {
      const frac = Number(it.value) / total;
      if (frac <= 0) return;
      const a2 = angle + frac * Math.PI * 2 - (frac < 1 ? 0.012 : 0);
      const large = a2 - angle > Math.PI ? 1 : 0;
      const p = (rad, a) => [cx + rad * Math.cos(a), cy + rad * Math.sin(a)];
      const [x1, y1] = p(R, angle), [x2, y2] = p(R, a2), [x3, y3] = p(r, a2), [x4, y4] = p(r, angle);
      const d = frac >= 0.999
        ? `M${cx} ${cy - R} A${R} ${R} 0 1 1 ${cx - 0.01} ${cy - R} L${cx - 0.01} ${cy - r} A${r} ${r} 0 1 0 ${cx} ${cy - r} Z`
        : `M${x1} ${y1} A${R} ${R} 0 ${large} 1 ${x2} ${y2} L${x3} ${y3} A${r} ${r} 0 ${large} 0 ${x4} ${y4} Z`;
      const path = el('path', { d, fill: it.color }, svg);
      path.addEventListener('mousemove', (e) => {
        const rr = svg.getBoundingClientRect();
        tip.innerHTML = '<strong>' + it.label + '</strong><br>' + (data.money ? fmtMoney(it.value) : fmt(it.value)) + ' (' + (frac * 100).toFixed(1) + '%)';
        tip.style.left = (e.clientX - rr.left) + 'px'; tip.style.top = (e.clientY - rr.top) + 'px'; tip.classList.add('show');
      });
      path.addEventListener('mouseleave', () => tip.classList.remove('show'));
      angle += frac * Math.PI * 2;
    });
    el('text', { x: cx, y: cy - 2, 'text-anchor': 'middle', 'font-size': 17, 'font-weight': 700, fill: css('--heading') }, svg).textContent = data.money ? fmtMoney(total) : fmt(total);
    el('text', { x: cx, y: cy + 16, 'text-anchor': 'middle', class: 'axis-label' }, svg).textContent = data.centerLabel || 'Total';
    container.appendChild(svg);
  }

  function render() {
    document.querySelectorAll('.chart[data-chart]').forEach(c => {
      const src = document.getElementById(c.dataset.source);
      if (!src) return;
      const data = JSON.parse(src.textContent);
      // Series colours may name a design token ("--chart-1") so charts follow the active theme
      const tok = (v) => (typeof v === "string" && v.startsWith("--")) ? (css(v) || v) : v;
      (data.series || []).forEach(s => { s.color = tok(s.color); });
      (data.items || []).forEach(it => { it.color = tok(it.color); });
      c.querySelectorAll('svg').forEach(s => s.remove());
      ({ line: lineChart, bar: barChart, donut: donutChart })[c.dataset.chart]?.(c, data);
    });
  }
  let t;
  window.addEventListener('resize', () => { clearTimeout(t); t = setTimeout(render, 150); });
  document.addEventListener('themechange', render);
  document.addEventListener('DOMContentLoaded', render);
  if (document.readyState !== 'loading') render();
})();
