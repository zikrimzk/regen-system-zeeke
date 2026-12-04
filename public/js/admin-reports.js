/* Admin v3 phase A10: overview, reports, traffic and health. Charts are drawn at their real width (no scaled text),
   carry one series each (no legend needed), have a hover/keyboard tooltip and always a table view. */
window.ReGenAdminReports = context => {
  const {root, api, safe, formatDate, toast} = context;
  const t = (key, values = {}) => Object.entries(values).reduce(
    (text, [name, value]) => text.replaceAll('{' + name + '}', String(value)),
    ReGenText.get('ins.' + key, key));
  const tc = (key, values) => Number(values.count) === 1 && ReGenText.get('ins.' + key + '_one', '') ? t(key + '_one', values) : t(key, values);
  const number = value => new Intl.NumberFormat(ReGenText.locale).format(Number(value || 0));
  const compact = value => new Intl.NumberFormat(ReGenText.locale, {notation: 'compact', maximumFractionDigits: 1}).format(Number(value || 0));
  const money = minor => new Intl.NumberFormat(ReGenText.locale, {style: 'currency', currency: 'MYR'}).format(Number(minor || 0) / 100);
  const dayLabel = day => new Intl.DateTimeFormat(ReGenText.locale, {day: 'numeric', month: 'short'}).format(new Date(day + 'T00:00:00+08:00'));
  const badge = (label, tone) => `<span class="badge k-badge is-${tone}">${safe(label)}</span>`;
  const stats = items => `<dl class="k-stats">${items.filter(Boolean).map(([label, value, note]) => `<div class="k-stat"><dt>${safe(label)}</dt><dd>${safe(value)}</dd>${note ? `<p class="k-muted mb-0">${safe(note)}</p>` : ''}</div>`).join('')}</dl>`;
  const SVG = 'http://www.w3.org/2000/svg';

  /* ---------- Charts ---------- */
  let chartId = 0;
  // Shared gradients for every chart (one definition, themed through CSS custom properties).
  if (!document.getElementById('k-chart-defs')) {
    document.body.insertAdjacentHTML('beforeend', `<svg id="k-chart-defs" width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false"><defs>
      <linearGradient id="k-area-fill" x1="0" x2="0" y1="0" y2="1"><stop offset="0" style="stop-color:var(--k-chart-1);stop-opacity:.28"/><stop offset="1" style="stop-color:var(--k-chart-1);stop-opacity:0"/></linearGradient>
      <linearGradient id="k-bar-fill" x1="0" x2="0" y1="0" y2="1"><stop offset="0" style="stop-color:var(--k-chart-1)"/><stop offset="1" style="stop-color:var(--k-chart-1);stop-opacity:.55"/></linearGradient>
    </defs></svg>`);
  }
  const chart = (title, rows, key, {type = 'line', format = number, note = '', hero = false, caption = true} = {}) => {
    const id = 'k-chart-' + (++chartId);
    const data = rows.map(r => ({day: r.day, value: Number(r[key] ?? r.value ?? 0)}));
    return `<figure class="k-chart${hero ? ' is-hero' : ''}" data-chart="${id}" data-type="${type}"><figcaption class="${caption ? '' : 'visually-hidden'}"><strong>${safe(title)}</strong>${note ? `<span class="k-muted"> · ${safe(note)}</span>` : ''}</figcaption>
      <div class="k-chart-plot" tabindex="0" role="img" aria-label="${safe(t('chartLabel', {title, count: data.length}))}"><div class="k-chart-tip" role="status" hidden></div></div>
      <details class="k-details"><summary>${safe(t('showTable'))}</summary><div class="table-responsive"><table class="table k-table"><thead><tr><th scope="col">${safe(t('day'))}</th><th scope="col">${safe(title)}</th></tr></thead>
        <tbody>${data.map(d => `<tr><td>${safe(dayLabel(d.day))}</td><td class="k-num">${safe(format(d.value))}</td></tr>`).join('')}</tbody></table></div></details>
      <script type="application/json">${JSON.stringify({data, format: format === money ? 'money' : 'number'}).replace(/</g, '\\u003c')}</script></figure>`;
  };
  const niceMax = max => { if (max <= 0) return 1; const p = 10 ** Math.floor(Math.log10(max)); const n = max / p; return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * p; };
  const el = (name, attrs) => { const node = document.createElementNS(SVG, name); for (const [k, v] of Object.entries(attrs)) node.setAttribute(k, v); return node; };
  function draw(figure) {
    const plot = figure.querySelector('.k-chart-plot');
    const {data, format} = JSON.parse(figure.querySelector('script').textContent);
    const fmt = format === 'money' ? money : number;
    const axisFmt = format === 'money' ? v => compact(v / 100) : compact;
    const type = figure.dataset.type;
    plot.querySelector('svg')?.remove();
    plot.querySelectorAll('.k-chart-axis').forEach(n => n.remove());
    const W = Math.max(240, plot.clientWidth), H = plot.clientHeight || 176, left = 44, right = 12, top = 10, bottom = 26;
    const max = Math.max(format === 'money' ? 100 : 2, niceMax(Math.max(...data.map(d => d.value), 0)));
    const x = i => left + (data.length <= 1 ? (W - left - right) / 2 : i * (W - left - right) / (data.length - 1));
    const band = (W - left - right) / Math.max(1, data.length);
    const xb = i => left + band * i + band / 2;
    const y = v => top + (H - top - bottom) * (1 - v / max);
    const svg = el('svg', {width: W, height: H, viewBox: `0 0 ${W} ${H}`, 'aria-hidden': 'true'});
    for (const v of [0, max / 2, max].filter(v => format === 'money' || Number.isInteger(v))) {
      svg.append(el('line', {x1: left, x2: W - right, y1: y(v), y2: y(v), class: 'k-chart-grid'}));
      const label = document.createElement('span');
      label.className = 'k-chart-axis is-y'; label.style.top = (y(v) - 8) + 'px'; label.textContent = axisFmt(v);
      plot.append(label);
    }
    const ticks = data.length > 2 ? [0, Math.floor((data.length - 1) / 2), data.length - 1] : data.map((_, i) => i);
    for (const i of ticks) {
      const label = document.createElement('span');
      label.className = 'k-chart-axis is-x'; label.style.left = (type === 'bar' ? xb(i) : x(i)) + 'px'; label.textContent = dayLabel(data[i].day);
      plot.append(label);
    }
    const hover = el('line', {y1: top, y2: H - bottom, class: 'k-chart-cross', visibility: 'hidden'});
    if (type === 'bar') {
      const width = Math.max(2, Math.min(22, band * .56));
      // A quiet track behind each bar keeps empty days readable as zero rather than missing.
      if (width >= 8) data.forEach((d, i) => svg.append(el('rect', {class: 'k-chart-track', x: xb(i) - width / 2, y: top, width, height: H - bottom - top, rx: Math.min(6, width / 2)})));
      data.forEach((d, i) => {
        if (!d.value) return;
        const x0 = xb(i) - width / 2, y0 = y(d.value), h = H - bottom - y0, r = Math.min(6, width / 2, h);
        svg.append(el('path', {class: 'k-chart-bar', 'data-i': i, d: `M${x0},${H - bottom}V${y0 + r}Q${x0},${y0} ${x0 + r},${y0}H${x0 + width - r}Q${x0 + width},${y0} ${x0 + width},${y0 + r}V${H - bottom}Z`}));
      });
    } else {
      const points = data.map((d, i) => `${x(i)},${y(d.value)}`);
      svg.append(el('path', {class: 'k-chart-area', d: `M${x(0)},${H - bottom}L${points.join('L')}L${x(data.length - 1)},${H - bottom}Z`}));
      svg.append(el('path', {class: 'k-chart-line', d: `M${points.join('L')}`}));
      const last = data.length - 1;
      svg.append(el('circle', {class: 'k-chart-dot', cx: x(last), cy: y(data[last].value), r: 4}));
      svg.append(hover);
    }
    plot.prepend(svg);
    const tip = plot.querySelector('.k-chart-tip');
    let current = -1;
    const show = i => {
      current = Math.max(0, Math.min(data.length - 1, i));
      const px = type === 'bar' ? xb(current) : x(current);
      tip.hidden = false;
      tip.replaceChildren(Object.assign(document.createElement('strong'), {textContent: fmt(data[current].value)}), document.createTextNode(' ' + dayLabel(data[current].day)));
      tip.style.left = Math.min(Math.max(px, 70), W - 70) + 'px';
      if (type === 'bar') svg.querySelectorAll('.k-chart-bar').forEach(b => b.classList.toggle('is-active', Number(b.dataset.i) === current));
      else { hover.setAttribute('x1', px); hover.setAttribute('x2', px); hover.setAttribute('visibility', 'visible'); }
    };
    const hide = () => { tip.hidden = true; hover.setAttribute('visibility', 'hidden'); svg.querySelectorAll('.k-chart-bar.is-active').forEach(b => b.classList.remove('is-active')); };
    const nearest = event => { const box = plot.getBoundingClientRect(); const px = event.clientX - box.left; return type === 'bar' ? Math.floor((px - left) / band) : Math.round((px - left) / ((W - left - right) / Math.max(1, data.length - 1))); };
    plot.onpointermove = event => show(nearest(event));
    plot.onpointerleave = hide;
    plot.onblur = hide;
    plot.onkeydown = event => { if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return; event.preventDefault(); show(event.key === 'Home' ? 0 : event.key === 'End' ? data.length - 1 : (current < 0 ? data.length - 1 : current + (event.key === 'ArrowRight' ? 1 : -1))); };
  }
  let observer = null;
  const drawAll = () => {
    observer?.disconnect();
    const figures = root.querySelectorAll('.k-chart');
    figures.forEach(draw);
    observer = new ResizeObserver(entries => entries.forEach(entry => { const f = entry.target.closest('.k-chart'); if (f) draw(f); }));
    figures.forEach(f => observer.observe(f.querySelector('.k-chart-plot')));
  };

  /* ---------- Overview ---------- */
  const levelTone = {critical: 'danger', warning: 'warning', info: 'info'};
  async function overview() {
    // Activity is optional context: it loads alongside and never blocks the overview.
    const [data, activity] = await Promise.all([
      api('/api/admin/insights/overview'),
      context.can('audit.view') ? api('/api/admin/audit/entries?actor=admin') : Promise.resolve(null),
    ]);
    if (context.active() !== 'overview') return;
    if (!data.success) return context.fail(data.message);
    const today = data.today;
    const sandbox = data.paymentMode === 'sandbox';
    const critical = data.attention.filter(a => a.level === 'critical').length;
    const status = critical ? ['danger', tc('statusCritical', {count: critical})]
      : data.attention.length ? ['warning', tc('statusWarning', {count: data.attention.length})]
      : ['success', t('statusClear')];
    const admin = context.admin?.() || {};
    const hour = Number(new Date().toLocaleString('en-GB', {timeZone: 'Asia/Kuala_Lumpur', hour: '2-digit', hour12: false}));
    const greeting = t(hour < 12 ? 'greetMorning' : hour < 14 ? 'greetAfternoon' : hour < 19 ? 'greetEvening' : 'greetNight', {name: admin.first_name || ''}).replace(/,\s*$/, '');
    const dateLine = new Intl.DateTimeFormat(ReGenText.locale, {timeZone: 'Asia/Kuala_Lumpur', weekday: 'long', day: 'numeric', month: 'long', year: 'numeric'}).format(new Date());
    const sum = rows => rows.reduce((total, row) => total + Number(row.value || 0), 0);
    const tile = (label, value, rows, {format = number, note = ''} = {}) => `<div class="k-kpi">
        <dt>${safe(label)}</dt><dd class="k-kpi-value">${safe(value)}</dd>
        ${rows ? `<dd class="k-kpi-spark">${spark(rows)}</dd><dd class="k-kpi-foot">${safe(t('total14', {value: format(sum(rows))}))}</dd>` : `<dd class="k-kpi-foot">${safe(note || t('todayHelp'))}</dd>`}
      </div>`;
    const tiles = [
      tile(t('activeAccounts'), number(today.active), data.trends.active),
      tile(t('newAccounts'), number(today.registrations), data.trends.registrations),
      today.revenueMinor !== undefined && tile(t('revenueToday') + (sandbox ? ' · ' + t('testPayments') : ''), money(today.revenueMinor), data.trends.revenue, {format: money}),
      tile(t('aiUses'), number(today.aiUses), null),
      today.supportOpened !== undefined && tile(t('supportOpened'), number(today.supportOpened), null),
    ].filter(Boolean);
    const shortcutViews = ['support', 'users', 'broadcasts', 'packages', 'features', 'reports'];
    const shortcuts = shortcutViews.map(view => document.querySelector(`#k-nav [data-view="${view}"]:not([hidden])`)).filter(Boolean).slice(0, 4)
      .map(link => `<a class="k-shortcut" href="${safe(link.getAttribute('href'))}" data-go="${safe(link.dataset.view)}"><span data-icon>${shortcutIcon(link)}</span>${safe(link.querySelector('.k-nav-label')?.textContent || '')}</a>`);
    const levelIcon = {critical: '<path d="M12 3 2 20h20Z"/><path d="M12 10v4M12 17h.01"/>', warning: '<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/>', info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>'};
    const queue = data.attention.length
      ? `<ul class="k-queue">${data.attention.map(a => `<li class="is-${a.level}">
          <span class="k-queue-mark" aria-hidden="true"><svg viewBox="0 0 24 24">${levelIcon[a.level] || levelIcon.info}</svg></span>
          <div class="k-queue-copy"><span class="k-queue-level">${safe(t('level_' + a.level))}</span><p>${safe(tc('attn_' + a.key, {count: a.count, date: a.values?.date ? formatDate(a.values.date) : ''}))}</p></div>
          <a class="btn btn-secondary btn-sm" href="/admin/${safe(a.view)}" data-go="${safe(a.view)}">${safe(t('open'))}</a></li>`).join('')}</ul>`
      : `<div class="k-queue-clear"><span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m6 12 4 4 8-9"/></svg></span><p><strong>${safe(t('allClear'))}</strong></p><p class="k-muted">${safe(t('queueEmpty'))}</p></div>`;
    const recent = activity?.success ? activity.items.slice(0, 6) : null;
    const peak = rows => { const max = rows.reduce((best, row) => Number(row.value) > Number(best.value) ? row : best, rows[0] || {value: 0}); return Number(max.value) > 0 ? t('peakDay', {day: dayLabel(max.day)}) : ''; };
    root.innerHTML = `
      <section class="k-hero" aria-labelledby="k-hero-title">
        <div class="k-hero-copy">
          <p class="k-hero-date">${safe(dateLine)}</p>
          <h2 id="k-hero-title">${safe(greeting)}</h2>
          <p class="k-hero-status is-${status[0]}" role="status"><span aria-hidden="true"></span>${safe(status[1])}</p>
        </div>
        ${shortcuts.length ? `<nav class="k-shortcuts" aria-label="${safe(t('shortcuts'))}">${shortcuts.join('')}</nav>` : ''}
      </section>
      <section class="k-kpis" aria-label="${safe(t('today'))}"><h2 class="visually-hidden">${safe(t('today'))}</h2><dl>${tiles.join('')}</dl></section>
      <div class="k-overview-grid">
        <section class="card custom-card k-ov-main"><div class="card-header k-card-head"><div><h2 class="card-title">${safe(t('activeAccounts'))}</h2><p class="k-muted mb-0">${safe(t('trend14'))}${peak(data.trends.active) ? ' · ' + safe(peak(data.trends.active)) : ''}</p></div></div>
          <div class="card-body">${chart(t('activeAccounts'), data.trends.active, 'value', {hero: true, caption: false})}</div></section>
        <section class="card custom-card k-ov-side"><div class="card-header k-card-head"><div><h2 class="card-title">${safe(t('attention'))}</h2></div>${data.attention.length ? `<span class="k-count-pill">${safe(number(data.attention.length))}</span>` : ''}</div>${queue}</section>
        <section class="card custom-card k-ov-half"><div class="card-header"><div><h2 class="card-title">${safe(t('newAccounts'))}</h2><p class="k-muted mb-0">${safe(t('trend14'))}</p></div></div>
          <div class="card-body">${chart(t('newAccounts'), data.trends.registrations, 'value', {type: 'bar', caption: false})}</div></section>
        ${data.trends.revenue ? `<section class="card custom-card k-ov-half"><div class="card-header"><div><h2 class="card-title">${safe(t('netRevenue'))}</h2><p class="k-muted mb-0">${safe(t('trend14'))}${sandbox ? ' · ' + safe(t('testPayments')) : ''}</p></div></div>
          <div class="card-body">${chart(t('netRevenue'), data.trends.revenue, 'value', {type: 'bar', format: money, caption: false})}</div></section>` : ''}
        ${recent ? `<section class="card custom-card k-ov-full"><div class="card-header k-card-head"><h2 class="card-title">${safe(t('recentActivity'))}</h2><a class="btn btn-secondary btn-sm" href="/admin/audit" data-go="audit">${safe(t('viewAll'))}</a></div>
          ${recent.length ? `<ol class="k-timeline">${recent.map(item => `<li><time datetime="${safe(item.createdAt)}">${safe(formatDate(item.createdAt))}</time><p>${safe(item.sentence)}</p>${item.result && item.result !== 'success' ? badge(ReGenText.get('activity.result_' + item.result, item.result), item.result === 'denied' ? 'warning' : 'danger') : ''}</li>`).join('')}</ol>`
            : `<div class="card-body k-empty"><p class="k-muted">${safe(t('noActivity'))}</p></div>`}</section>` : ''}
      </div>
      <p class="k-muted k-ov-note">${safe(t('last14'))}</p>`;
    root.querySelectorAll('[data-go]').forEach(link => link.onclick = event => { if (event.button || event.metaKey || event.ctrlKey) return; event.preventDefault(); context.show(link.dataset.go, true); });
    drawAll();
    context.stamp();
  }
  // Decorative 14-day sparkline; the figure and the charts below carry the same data accessibly.
  function spark(rows) {
    const values = rows.map(row => Number(row.value || 0));
    const max = Math.max(...values, 1), w = 96, h = 28;
    const points = values.map((v, i) => `${(i * w / Math.max(1, values.length - 1)).toFixed(1)},${(h - 2 - (v / max) * (h - 4)).toFixed(1)}`);
    return `<svg class="k-spark" viewBox="0 0 ${w} ${h}" width="${w}" height="${h}" aria-hidden="true" preserveAspectRatio="none"><path class="k-spark-area" d="M0,${h} L${points.join(' L')} L${w},${h} Z"/><path class="k-spark-line" d="M${points.join(' L')}"/></svg>`;
  }
  function shortcutIcon(link) {
    const source = link.querySelector('[data-icon] svg') || link.closest('[data-parent]')?.querySelector('[data-icon] svg');
    return source ? source.outerHTML : '';
  }

  /* ---------- Period control (shared by Reports and Traffic) ---------- */
  const malaysiaToday = () => new Date().toLocaleString('sv-SE', {timeZone: 'Asia/Kuala_Lumpur'}).slice(0, 10);
  const daysAgo = n => new Date(Date.now() - n * 86400000).toLocaleString('sv-SE', {timeZone: 'Asia/Kuala_Lumpur'}).slice(0, 10);
  const readPeriod = () => { const q = new URLSearchParams(location.search); return {from: q.get('from') || daysAgo(29), to: q.get('to') || malaysiaToday()}; };
  const periodBar = (period, exportKind) => {
    const preset = [7, 30, 90].find(n => period.from === daysAgo(n - 1) && period.to === malaysiaToday());
    return `<section class="card custom-card"><form class="card-body k-period" data-period novalidate>
      <div class="k-segmented" role="group" aria-label="${safe(t('period'))}">${[7, 30, 90].map(n => `<button type="button" data-days="${n}" aria-pressed="${preset === n}">${safe(t('lastDays', {count: n}))}</button>`).join('')}</div>
      <div class="k-period-dates"><div><label class="form-label" for="k-p-from">${safe(t('from'))}</label><input class="form-control" id="k-p-from" name="from" type="date" required value="${safe(period.from)}" max="${malaysiaToday()}"></div>
      <div><label class="form-label" for="k-p-to">${safe(t('to'))}</label><input class="form-control" id="k-p-to" name="to" type="date" required value="${safe(period.to)}" max="${malaysiaToday()}"></div>
      <button class="btn btn-secondary" type="submit">${safe(t('apply'))}</button></div>
      ${exportKind && context.can('reports.export') ? `<a class="btn btn-secondary" href="/api/admin/insights/${exportKind}/export?from=${period.from}&to=${period.to}" data-export>${safe(t('exportCsv'))}</a>` : ''}
      <p class="k-error w-100" role="alert"></p></form></section>`;
  };
  const bindPeriod = (reload, extra = {}) => {
    const form = root.querySelector('[data-period]');
    const go = (from, to) => { const q = new URLSearchParams({...extra(), from, to}); history.replaceState(null, '', location.pathname + '?' + q); reload(); };
    form.querySelectorAll('[data-days]').forEach(b => b.onclick = () => go(daysAgo(Number(b.dataset.days) - 1), malaysiaToday()));
    form.onsubmit = event => { event.preventDefault(); if (form.from.value > form.to.value) { form.querySelector('.k-error').textContent = t('fromBeforeTo'); return; } go(form.from.value, form.to.value); };
    // Export needs a fresh authenticator code: confirm one first, then download.
    form.querySelector('[data-export]')?.addEventListener('click', async event => {
      event.preventDefault();
      const button = event.currentTarget;
      if (button.getAttribute('aria-disabled') === 'true') return;
      button.setAttribute('aria-disabled', 'true');
      try {
        const href = button.getAttribute('href');
        const get = () => fetch(href, {credentials: 'same-origin', headers: {Accept: 'text/csv'}});
        let response = await get();
        if (response.status === 428 && context.stepUp) {
          if (!await context.stepUp()) return;
          response = await get();
        }
        if (!response.ok) { toast(t('exportFailed')); return; }
        const name = /filename="([^"]+)"/.exec(response.headers.get('Content-Disposition') || '')?.[1] || 'kerjayaku-report.csv';
        const url = URL.createObjectURL(await response.blob());
        Object.assign(document.createElement('a'), {href: url, download: name}).click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
        toast(t('exported'));
      } catch { toast(t('exportFailed')); }
      finally { button.removeAttribute('aria-disabled'); }
    });
  };

  /* ---------- Reports ---------- */
  async function reports() {
    const q = new URLSearchParams(location.search);
    const kinds = ['growth', ...(context.can('pricing.view') ? ['revenue'] : []), 'usage', 'retention', 'care'];
    const kind = kinds.includes(q.get('report')) ? q.get('report') : 'growth';
    const period = readPeriod();
    const data = await api(`/api/admin/insights/${kind}?from=${period.from}&to=${period.to}`);
    if (context.active() !== 'reports') return;
    const head = `<div class="k-toolbar"><div class="k-segmented" role="tablist" aria-label="${safe(t('report'))}">${kinds.map(k => `<button type="button" role="tab" data-report="${k}" aria-selected="${k === kind}" aria-pressed="${k === kind}">${safe(t('report_' + k))}</button>`).join('')}</div></div>
      ${periodBar(period, kind)}`;
    if (!data.success) { root.innerHTML = head + `<p class="k-callout is-warning is-page">${safe(data.message)}</p>`; bind(kind); return; }
    const limited = data.trailLimited ? `<p class="k-callout is-info is-page">${safe(t('trailLimited'))}</p>` : '';
    const body = {growth: growthView, revenue: revenueView, usage: usageView, retention: retentionView, care: careView}[kind](data);
    root.innerHTML = head + limited + body;
    bind(kind);
    drawAll();
    context.stamp();
  }
  const bind = kind => {
    root.querySelectorAll('[data-report]').forEach(b => b.onclick = () => { const q = new URLSearchParams(location.search); q.set('report', b.dataset.report); history.replaceState(null, '', '/admin/reports?' + q); reports(); });
    bindPeriod(reports, () => ({report: kind}));
  };
  const card = html => `<section class="card custom-card"><div class="card-body k-stack">${html}</div></section>`;
  const table = (headers, rows) => rows.length ? `<div class="table-responsive"><table class="table k-table"><thead><tr>${headers.map(h => `<th scope="col">${safe(h)}</th>`).join('')}</tr></thead><tbody>${rows.map(r => `<tr>${r.map((c, i) => `<td${i ? ' class="k-num"' : ''}>${safe(c)}</td>`).join('')}</tr>`).join('')}</tbody></table></div>` : `<p class="k-muted mb-0">${safe(t('noData'))}</p>`;

  function growthView(d) {
    const top = Math.max(1, d.funnel[0].count);
    return card(stats([[t('newAccounts'), number(d.totals.registrations)], [t('activeAccounts'), number(d.totals.activeAccounts), t('activeHelp')], [t('avgDailyActive'), number(d.totals.averageDailyActive)], [t('verifiedShare'), d.totals.verifiedShare + '%']]))
      + `<div class="k-split">${card(chart(t('newAccounts'), d.daily, 'registrations', {type: 'bar'}))}${card(chart(t('activeAccounts'), d.daily, 'active'))}</div>`
      + card(`<h3 class="k-subtitle mb-0">${safe(t('funnel'))}</h3><p class="k-muted mb-0">${safe(t('funnelHelp'))}</p>
        <ol class="k-funnel">${d.funnel.map(s => `<li><span class="k-funnel-label">${safe(t('step_' + s.step))}</span><span class="k-funnel-track"><span class="k-funnel-bar" style="width:${Math.max(s.count ? 2 : 0, Math.round(100 * s.count / top))}%"></span></span><span class="k-funnel-value"><strong>${safe(number(s.count))}</strong> <span class="k-muted">${Math.round(100 * s.count / top)}%</span></span></li>`).join('')}</ol>`);
  }
  function revenueView(d) {
    const tt = d.totals;
    return (d.mode === 'sandbox' ? `<p class="k-callout is-warning is-page">${safe(t('sandboxNote'))}</p>` : '')
      + card(stats([[t('netRevenue'), money(tt.netMinor), t('afterRefunds')], [t('orders'), number(tt.orders)], [t('averageOrder'), money(tt.averageMinor)], [t('buyers'), number(tt.buyers)], [t('refunds'), money(tt.refundedMinor)], [t('discountGiven'), money(tt.discountMinor), t('withPromotion', {count: number(tt.promotedOrders)})]]))
      + card(chart(t('netRevenue'), d.daily, 'netMinor', {type: 'bar', format: money}))
      + `<div class="k-split">${card(`<h3 class="k-subtitle mb-0">${safe(t('byPackage'))}</h3>` + table([t('package'), t('orders'), t('netRevenue')], d.packages.map(p => [p.name, number(p.orders), money(p.netMinor)])))}
        ${card(`<h3 class="k-subtitle mb-0">${safe(t('byPromotion'))}</h3>` + table([t('promotion'), t('orders'), t('netRevenue'), t('discountGiven')], d.promotions.map(p => [p.name + (p.code ? ' (' + p.code + ')' : ''), number(p.orders), money(p.netMinor), money(p.discountMinor)])))}</div>`;
  }
  function usageView(d) {
    const tt = d.totals;
    return card(stats([[t('aiUses'), number(tt.ai)], [t('pdfDownloads'), number(tt.pdf_download)], [t('resumesCreated'), number(tt.resume_create)], [t('lettersCreated'), number(tt.cover_letter_create)]]))
      + card(chart(t('aiUses'), d.daily, 'ai', {type: 'bar'}))
      + `<div class="k-split">${card(`<h3 class="k-subtitle mb-0">${safe(t('aiByTool'))}</h3>` + table([t('tool'), t('uses')], ['ai_review', 'ai_refine', 'ai_assist', 'ai_cover_letter'].map(k => [t('tool_' + k), number(tt[k])])))}
        ${card(`<h3 class="k-subtitle mb-0">${safe(t('templateChoices'))}</h3>` + table([t('design'), t('selections')], d.templates.map(r => [r.name, number(r.selections)])))}</div>`
      + card(`<h3 class="k-subtitle mb-0">${safe(t('coinSpend'))}</h3>` + table([t('item'), t('purchases'), t('coin')], d.coin.map(r => [r.name, number(r.purchases), number(r.coin)])));
  }
  function retentionView(d) {
    const cell = v => v === null ? `<td class="k-heat is-future"><span class="visually-hidden">${safe(t('notYet'))}</span>—</td>` : `<td class="k-heat" style="--k-heat:${v}">${v}%</td>`;
    return card(`<h3 class="k-subtitle mb-0">${safe(t('retentionTitle'))}</h3><p class="k-muted mb-0">${safe(t('retentionHelp'))}</p>`
      + (d.cohorts.length ? `<div class="table-responsive"><table class="table k-table k-heat-table"><thead><tr><th scope="col">${safe(t('weekStarting'))}</th><th scope="col">${safe(t('accounts'))}</th>${[1, 2, 3, 4].map(n => `<th scope="col">${safe(t('weekN', {n}))}</th>`).join('')}</tr></thead>
        <tbody>${d.cohorts.map(c => `<tr><td>${safe(dayLabel(c.week))}</td><td class="k-num">${safe(number(c.size))}</td>${c.weeks.map(cell).join('')}</tr>`).join('')}</tbody></table></div>` : `<p class="k-muted mb-0">${safe(t('noData'))}</p>`));
  }
  function careView(d) {
    const s = d.satisfaction, sp = d.support;
    const pct = v => v === null || v === undefined ? '—' : v + '%';
    return card(stats([[t('avgRating'), s.averageRating ? s.averageRating.toFixed(1) + ' / 5' : '—'], [t('responses'), number(s.responses)], [t('positive'), s.responses ? Math.round(100 * (s.positive || 0) / s.responses) + '%' : '—'],
        [t('supportOpened'), number(sp.opened)], [t('medianFirstReply'), sp.medianFirstReplyMinutes === null ? '—' : t('minutes', {count: number(sp.medianFirstReplyMinutes)})], [t('firstReplyMet'), pct(sp.firstReplyMet)], [t('resolutionMet'), pct(sp.resolutionMet)]]))
      + `<div class="k-split">${card(chart(t('feedbackResponses'), d.daily, 'responses', {type: 'bar'}))}
        ${card(`<h3 class="k-subtitle mb-0">${safe(t('ratings'))}</h3><p class="k-muted mb-0">${safe(t('ratingsHelp'))}</p>` + (() => { const r = d.ratings || []; const top = Math.max(1, ...r.map(x => Number(x.count))); return `<ol class="k-funnel">${[5, 4, 3, 2, 1].map(n => { const c = Number(r.find(x => Number(x.rating) === n)?.count || 0); return `<li><span class="k-funnel-label">${safe(t('stars', {count: n}))}</span><span class="k-funnel-track"><span class="k-funnel-bar" style="width:${Math.round(100 * c / top)}%"></span></span><span class="k-funnel-value"><strong>${safe(number(c))}</strong></span></li>`; }).join('')}</ol>`; })())}
        ${card(`<h3 class="k-subtitle mb-0">${safe(t('byArea'))}</h3>` + table([t('area'), t('responses'), t('avgRating')], (d.areas || []).map(a => [ReGenText.get('care.area_' + a.area, a.area), number(a.count), Number(a.rating).toFixed(1)])))}</div>`;
  }

  /* ---------- Traffic ---------- */
  // Where visits come from: tagged links, search, social apps, other sites or direct. Only names are stored, never addresses.
  const sources = (rows, totalViews) => {
    const head = `<h3 class="k-subtitle mb-0">${safe(t('sources'))}</h3><p class="k-muted">${safe(t('sourcesHelp'))}</p>`;
    if (!rows.length) return head + `<div class="k-empty"><p><strong>${safe(t('noSources'))}</strong></p><p class="k-muted mb-0">${safe(t('noSourcesHelp'))}</p><code class="k-link-example">?utm_source=instagram&amp;utm_medium=bio&amp;utm_campaign=launch</code></div>`;
    const total = Math.max(1, rows.reduce((sum, r) => sum + r.views, 0) || totalViews || 1);
    return head + table([t('source'), t('medium'), t('campaign'), t('visitors'), t('pageViews'), t('share')], rows.map(r => [
      r.source, ReGenText.get('ins.medium_' + r.medium, r.medium), r.campaign || '—', number(r.visitors), number(r.views), Math.round(100 * r.views / total) + '%']));
  };
  async function analytics() {
    const period = readPeriod();
    const data = await api(`/api/admin/insights/traffic?from=${period.from}&to=${period.to}`);
    if (context.active() !== 'analytics') return;
    if (!data.success) return context.fail(data.message);
    const tt = data.totals;
    root.innerHTML = periodBar(period, 'traffic')
      + card(stats([[t('visitors'), number(tt.visitors), t('visitorsHelp')], [t('pageViews'), number(tt.views)], [t('newAccounts'), number(tt.registrations)], [t('conversion'), tt.conversion === null ? '—' : tt.conversion + '%', t('conversionHelp')]]))
      + `<div class="k-split">${card(chart(t('visitors'), data.daily, 'visitors'))}${card(chart(t('newAccounts'), data.daily, 'registrations', {type: 'bar'}))}</div>`
      + card(sources(data.sources || [], tt.views))
      + `<p class="k-muted">${safe(t('trafficHelp'))}</p>`;
    bindPeriod(analytics);
    drawAll();
    context.stamp();
  }

  /* ---------- Health ---------- */
  const statusTone = {ok: 'success', warning: 'warning', failed: 'danger', unknown: 'neutral'};
  const detail = c => {
    const v = c.values;
    switch (c.key) {
      case 'database': return t('d_database', {ms: v.ms, size: compact(v.size / 1048576) + ' MB'});
      case 'schema': return v.count ? t('d_schemaMissing', {count: v.count, list: v.missing.join(', ')}) : t('d_schemaOk');
      case 'storage': return v.share === null ? t('d_unknown') : t('d_storage', {free: compact(v.free / 1073741824) + ' GB', share: v.share});
      case 'runtime': return t('d_runtime', {php: v.php, memory: v.memory});
      case 'worker': return v.minutes === null ? t('d_workerNever') : t('d_worker', {minutes: number(v.minutes)});
      case 'schedules': return t('d_schedules', {overdue: v.overdue, failed: v.failed});
      case 'broadcasts': return v.waiting ? t('d_broadcastsWaiting', {count: v.waiting}) : t('d_broadcastsOk');
      case 'mailConfig': return c.status === 'ok' ? t('d_mailOk') : t('d_mailMissing', {count: number(v.pending)});
      case 'mailDelivery': return t('d_mailDelivery', {accepted: number(v.accepted), failed: number(v.failed), attention: number(v.attention)});
      case 'payments': return v.configured === null ? t('d_paymentsSeparate') : v.configured ? t('d_payments', {mode: t('mode_' + v.mode), stuck: v.stuck}) : t('d_paymentsOff');
      case 'lastPayment': return v.at ? t('d_lastPayment', {date: formatDate(v.at)}) : t('d_noPayment');
      case 'realtime': return t('d_realtime_' + v.state) + (v.state === 'retrying' && v.lastSuccessAt ? ' ' + t('d_realtime_last', {date: formatDate(v.lastSuccessAt)}) : '');
      case 'errors': return c.status === 'ok' ? t('d_errorsNone') : t('d_errors', {count: number(v.count), rate: v.rate});
      case 'speed': return v.p95 === null ? t('d_unknown') : t('d_speed', {ms: number(v.p95), count: number(v.requests)});
      case 'maintenance': return t('d_maintenance_' + v.state);
      case 'features': return v.downtime.length || v.off.length ? t('d_featuresOff', {list: [...v.downtime, ...v.off].join(', ')}) : t('d_featuresOk');
      default: return '';
    }
  };
  async function testLive(button) {
    button.disabled = true; button.textContent = t('testing');
    const result = await api('/api/admin/monitoring/realtime-test', {method: 'POST', body: '{}'});
    if (context.active() !== 'health') return;
    await health();
    const note = root.querySelector('[data-live-result]');
    if (!note) return;
    // The server test covers sending; the live badge tells whether this browser is also receiving.
    const browser = result.ok ? ' ' + t(window.ReGenLive?.state === 'live' ? 'browserLive' : 'browserPolling') : '';
    note.textContent = (result.message || t('testFailed')) + browser;
    note.classList.add(result.ok ? 'is-success' : 'is-warning');
    note.hidden = false;
    root.querySelector('[data-test-live]')?.focus({preventScroll: true});
  }
  async function health() {
    const data = await api('/api/admin/monitoring');
    if (context.active() !== 'health') return;
    if (!data.success) return context.fail(data.message);
    const areas = ['platform', 'jobs', 'email', 'payments', 'requests', 'service'];
    const extra = c => (c.key === 'errors' || c.key === 'speed') && c.values.paths?.length
      ? `<details class="k-details mt-2"><summary>${safe(t(c.key === 'errors' ? 'topErrors' : 'slowest'))}</summary><ul class="k-list">${c.values.paths.map(p => `<li><code class="k-code">${safe(p.path)}</code><span class="k-num">${safe(c.key === 'errors' ? number(p.count) : t('ms', {count: number(p.p95)}))}</span></li>`).join('')}</ul></details>` : '';
    root.innerHTML = `
      <section class="card custom-card"><div class="card-body k-row"><div class="k-row is-start">${badge(t('overall_' + data.overall), statusTone[data.overall])}<span>${safe(t('summary', {failed: data.summary.failed, warning: data.summary.warning, ok: data.summary.ok}))}</span></div>
        <div class="k-row is-start"><span class="k-muted">${safe(t('checkedAt', {date: formatDate(data.checkedAt)}))}</span><button type="button" class="btn btn-secondary btn-sm" data-refresh>${safe(t('checkAgain'))}</button></div></div></section>
      ${areas.map(area => { const list = data.checks.filter(c => c.area === area); return list.length ? `<section class="card custom-card"><div class="card-header"><h2 class="card-title">${safe(t('area_' + area))}</h2></div>
        <ul class="k-list k-checks">${list.map(c => `<li><div class="k-check-row">${badge(t('status_' + c.status), statusTone[c.status])}<div><strong>${safe(t('check_' + c.key))}</strong><p class="k-muted mb-0">${safe(detail(c))}</p>${extra(c)}${c.key === 'realtime' ? '<p class="k-callout mt-2 mb-0" role="status" data-live-result hidden></p>' : ''}</div></div>
          ${c.key === 'realtime' && context.can('operations.manage') ? `<button type="button" class="btn btn-secondary btn-sm k-test-live" data-test-live>${safe(t('testLive'))}</button>` : ''}
          ${c.view && c.status !== 'ok' ? `<a class="btn btn-secondary btn-sm" href="/admin/${safe(c.view)}" data-go="${safe(c.view)}">${safe(t('open'))}</a>` : ''}</li>`).join('')}</ul></section>` : ''; }).join('')}
      <p class="k-muted">${safe(t('healthPrivacy'))}</p>`;
    root.querySelector('[data-refresh]').onclick = () => { toast(t('checking')); health(); };
    root.querySelector('[data-test-live]')?.addEventListener('click', event => testLive(event.currentTarget));
    root.querySelectorAll('[data-go]').forEach(link => link.onclick = event => { if (event.button || event.metaKey || event.ctrlKey) return; event.preventDefault(); context.show(link.dataset.go, true); });
    context.stamp();
  }

  return {views: {overview, reports, analytics, health}};
};
