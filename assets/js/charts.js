/* ==========================================================================
   Chart.js helpers — theme-aware defaults and rendering from API data
   ========================================================================== */
(function () {
  'use strict';
  if (!window.Chart) return;
  const CMS = window.CMS;
  const charts = [];
  CMS.palette = ['#2f5bea', '#7c5cf6', '#0ea5b7', '#12a05c', '#f59e0b', '#e0394a', '#db2777', '#64748b', '#4470f4', '#14b8a6'];

  function themeColors() {
    const cs = getComputedStyle(document.documentElement);
    return {
      text: cs.getPropertyValue('--text-muted').trim() || '#56627d',
      grid: cs.getPropertyValue('--border').trim() || '#e3e8f0',
      surface: cs.getPropertyValue('--surface').trim() || '#fff',
      primary: cs.getPropertyValue('--primary').trim() || '#2f5bea',
    };
  }
  function applyDefaults() {
    const c = themeColors();
    Chart.defaults.font.family = "'Inter', system-ui, sans-serif";
    Chart.defaults.font.size = 12;
    Chart.defaults.color = c.text;
    Chart.defaults.borderColor = c.grid;
    Chart.defaults.plugins.legend.labels.usePointStyle = true;
    Chart.defaults.plugins.legend.labels.boxWidth = 8;
    Chart.defaults.plugins.legend.labels.padding = 16;
    Chart.defaults.plugins.tooltip.backgroundColor = '#0b1736';
    Chart.defaults.plugins.tooltip.padding = 12;
    Chart.defaults.plugins.tooltip.cornerRadius = 10;
    Chart.defaults.plugins.tooltip.titleFont = { weight: '600' };
    Chart.defaults.maintainAspectRatio = false;
    Chart.defaults.animation.duration = 900;
  }
  applyDefaults();

  function gradient(ctx, color) {
    const g = ctx.createLinearGradient(0, 0, 0, ctx.canvas.clientHeight || 300);
    g.addColorStop(0, color + '55');
    g.addColorStop(1, color + '00');
    return g;
  }

  /** Render a chart. type: line|bar|doughnut|hbar ; data: {labels, datasets:[{label, data}]} */
  CMS.chart = function (canvas, type, data, extra = {}) {
    const el = typeof canvas === 'string' ? document.getElementById(canvas) : canvas;
    if (!el) return null;
    const box = el.closest('.chart-box');
    const loader = box && box.querySelector('.chart-loading');
    if (loader) loader.remove();
    const empty = !data.labels || !data.labels.length || data.datasets.every((d) => !d.data.some((v) => Number(v) > 0));
    if (empty && box) {
      box.innerHTML = '<div class="empty-state" style="padding:40px 10px"><div class="empty-icon"><i data-lucide="chart-no-axes-column"></i></div><h4>No data yet</h4><p>Activity will appear here once it is recorded.</p></div>';
      CMS.icons(box);
      return null;
    }
    const ctx = el.getContext('2d');
    const c = themeColors();
    const realType = type === 'hbar' ? 'bar' : type;
    const datasets = data.datasets.map((d, i) => {
      const color = d.color || CMS.palette[i % CMS.palette.length];
      if (realType === 'line') return Object.assign({ borderColor: color, backgroundColor: gradient(ctx, color), fill: true, tension: .4, borderWidth: 2.5, pointRadius: 3, pointHoverRadius: 6, pointBackgroundColor: color, pointBorderColor: c.surface, pointBorderWidth: 2 }, d);
      if (realType === 'bar') return Object.assign({ backgroundColor: data.datasets.length === 1 && d.multicolor ? data.labels.map((_, j) => CMS.palette[j % CMS.palette.length]) : color, borderRadius: 8, borderSkipped: false, maxBarThickness: 38 }, d);
      if (realType === 'doughnut' || realType === 'pie') return Object.assign({ backgroundColor: data.labels.map((_, j) => CMS.palette[j % CMS.palette.length]), borderColor: c.surface, borderWidth: 3, hoverOffset: 8 }, d);
      return d;
    });
    const scales = (realType === 'doughnut' || realType === 'pie') ? {} : {
      x: { grid: { display: type === 'hbar', drawBorder: false }, ticks: { maxRotation: 0, autoSkip: true } },
      y: { beginAtZero: true, grid: { color: c.grid, drawBorder: false }, border: { display: false }, ticks: { precision: 0 } },
    };
    if (type === 'hbar') { scales.x.grid = { color: c.grid }; scales.y.grid = { display: false }; }
    const options = Object.assign({
      responsive: true,
      indexAxis: type === 'hbar' ? 'y' : 'x',
      interaction: { mode: 'index', intersect: false },
      plugins: { legend: { display: datasets.length > 1 || realType === 'doughnut', position: realType === 'doughnut' ? 'bottom' : 'top', align: 'end' } },
      scales,
      cutout: realType === 'doughnut' ? '68%' : undefined,
    }, extra);
    const chart = new Chart(ctx, { type: realType, data: { labels: data.labels, datasets }, options });
    charts.push(chart);
    return chart;
  };

  /** Load chart datasets from an API endpoint and render all canvases with data-chart="key". */
  CMS.loadCharts = async function (endpoint) {
    const res = await CMS.api(endpoint);
    if (!res.ok) { CMS.toast(res.message || 'Could not load analytics.', 'error'); return; }
    document.querySelectorAll('canvas[data-chart]').forEach((cv) => {
      const spec = res.charts[cv.dataset.chart];
      if (spec) CMS.chart(cv, cv.dataset.type || spec.type || 'line', spec);
    });
    return res;
  };

  /** Render charts embedded as JSON in <script type="application/json" data-chart-data="canvasId"> */
  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('script[data-chart-data]').forEach((s) => {
      try { const spec = JSON.parse(s.textContent); CMS.chart(s.dataset.chartData, spec.type, spec); } catch (e) { console.error(e); }
    });
  });

  document.addEventListener('theme:change', () => {
    applyDefaults();
    const c = themeColors();
    charts.forEach((ch) => {
      Object.values(ch.options.scales || {}).forEach((s) => { if (s.grid && s.grid.display !== false) s.grid.color = c.grid; if (s.ticks) s.ticks.color = c.text; });
      if (ch.options.plugins.legend) ch.options.plugins.legend.labels.color = c.text;
      ch.data.datasets.forEach((d) => { if (ch.config.type === 'doughnut') d.borderColor = c.surface; });
      ch.update();
    });
  });
})();
