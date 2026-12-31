import {
  Chart,
  BarController,
  BarElement,
  CategoryScale,
  LinearScale,
  LineController,
  LineElement,
  PointElement,
  Filler,
  Tooltip,
  Legend,
} from 'chart.js';

Chart.register(
  BarController,
  BarElement,
  CategoryScale,
  LinearScale,
  LineController,
  LineElement,
  PointElement,
  Filler,
  Tooltip,
  Legend
);

const MINT = {
  bar: '#5FE6AE',
  barPeak: '#3CC998',
  line: '#3CC998',
  fill: 'rgba(60, 201, 152, 0.35)',
  grid: '#EAF3EF',
  ink2: '#33334A',
  ink3: '#5C5C77',
};

/** Chart instances must NOT live on Alpine reactive state — proxies break bar/line drawing. */
const chartInstances = new WeakMap();

function getCharts(root) {
  let store = chartInstances.get(root);
  if (!store) {
    store = { enrol: null, status: null, sales: null };
    chartInstances.set(root, store);
  }
  return store;
}

const chartDefaults = {
  responsive: true,
  maintainAspectRatio: false,
  animation: { duration: 700, easing: 'easeOutQuart' },
  plugins: {
    legend: { display: false },
    tooltip: {
      backgroundColor: '#98FBCB',
      titleColor: '#0F0E1A',
      bodyColor: '#33334A',
      titleFont: { weight: '700', size: 12.5 },
      bodyFont: { weight: '600', size: 11 },
      padding: { top: 8, right: 12, bottom: 8, left: 12 },
      cornerRadius: 10,
      displayColors: false,
      caretSize: 0,
    },
  },
  scales: {
    x: {
      grid: { display: false },
      ticks: {
        color: MINT.ink2,
        font: { size: 12, weight: '600' },
        maxRotation: 0,
        autoSkip: true,
        maxTicksLimit: 10,
      },
      border: { display: false },
    },
    y: {
      beginAtZero: true,
      grace: '12%',
      grid: { color: MINT.grid },
      ticks: {
        color: MINT.ink3,
        font: { size: 12, weight: '600' },
        precision: 0,
      },
      border: { display: false },
    },
  },
};

function formatNumber(value) {
  return Number(value || 0).toLocaleString();
}

function formatDelta(pct, absolute, i18n) {
  if (pct === null || pct === undefined || Number.isNaN(Number(pct))) {
    const n = Number(absolute) || 0;
    const sign = n > 0 ? '+' : '';
    return `${sign}${n}`;
  }
  const n = Number(pct) || 0;
  const sign = n > 0 ? '+' : '';
  return `${sign}${n}%`;
}

function csvEscape(value) {
  return `"${String(value ?? '').replace(/"/g, '""')}"`;
}

function downloadBlob(filename, lines) {
  const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  link.click();
  URL.revokeObjectURL(url);
}

function destroyChart(chart) {
  if (chart && typeof chart.destroy === 'function') {
    chart.destroy();
  }
}

function barColors(values) {
  const max = Math.max(...values, 0);
  return values.map((v) => (v === max && max > 0 ? MINT.barPeak : MINT.bar));
}

function parseDayKey(key) {
  const raw = String(key || '');
  if (!/^\d{4}-\d{2}-\d{2}$/.test(raw)) {
    return null;
  }
  const date = new Date(`${raw}T12:00:00`);
  return Number.isNaN(date.getTime()) ? null : date;
}

/** Monday-based ISO week id (YYYY-Www). */
function isoWeekId(date) {
  const d = new Date(date.getTime());
  d.setHours(12, 0, 0, 0);
  d.setDate(d.getDate() + 3 - ((d.getDay() + 6) % 7));
  const week1 = new Date(d.getFullYear(), 0, 4);
  const weekNo =
    1 + Math.round(((d.getTime() - week1.getTime()) / 86400000 - 3 + ((week1.getDay() + 6) % 7)) / 7);
  return `${d.getFullYear()}-W${String(weekNo).padStart(2, '0')}`;
}

function formatWeekRangeLabel(weekBars) {
  if (!weekBars.length) {
    return '';
  }
  const first = parseDayKey(weekBars[0].key);
  const last = parseDayKey(weekBars[weekBars.length - 1].key);
  if (!first || !last) {
    return `${weekBars[0].label || ''} – ${weekBars[weekBars.length - 1].label || ''}`.trim();
  }
  const start = first.toLocaleDateString(undefined, { month: 'short', day: 'numeric' });
  const end = last.toLocaleDateString(undefined, {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  });
  return `${start} – ${end}`;
}

function formatWeekDayLabel(bar) {
  const date = parseDayKey(bar?.key);
  if (!date) {
    return String(bar?.label || '');
  }
  return date.toLocaleDateString(undefined, { weekday: 'short', day: 'numeric' });
}

function buildEnrolWeeks(bars) {
  const list = Array.isArray(bars) ? bars : [];
  if (!list.length) {
    return [];
  }

  const groups = new Map();
  list.forEach((bar, index) => {
    const date = parseDayKey(bar.key);
    const id = date ? isoWeekId(date) : `chunk-${Math.floor(index / 7)}`;
    if (!groups.has(id)) {
      groups.set(id, []);
    }
    groups.get(id).push(bar);
  });

  return Array.from(groups.entries()).map(([id, weekBars]) => ({
    id,
    label: formatWeekRangeLabel(weekBars),
    bars: weekBars,
  }));
}

function mintAdminDashboard(config = {}) {
  const i18n = config.i18n || {};
  const ranges = config.ranges && typeof config.ranges === 'object' ? config.ranges : {};
  const rangeKeys = Object.keys(ranges).length ? Object.keys(ranges) : ['7d', '30d', '90d'];
  const titles = {
    dashboard: i18n.overview || 'Overview',
    students: i18n.students || 'Students',
    enrolments: i18n.enrolments || 'Enrollments',
    sales: i18n.sales || 'Sales',
  };

  return {
    view: 'dashboard',
    range: config.defaultRange && ranges[config.defaultRange] ? config.defaultRange : rangeKeys[0] || '30d',
    ranges,
    rangeKeys,
    enrolWeekKey: '',
    enrolWeekOpen: false,
    totals: config.totals || { students: 0, courses: 0, enrollments: 0 },
    status: config.status || { published: 0, draft: 0, archived: 0 },
    courses: Array.isArray(config.courses) ? config.courses : [],
    students: Array.isArray(config.students) ? config.students : [],
    enrolments: Array.isArray(config.enrolments) ? config.enrolments : [],
    sales: config.sales || { available: false, orders: [], series: [], currencySymbol: '$' },
    links: config.links || {},
    eyebrow: config.eyebrow || 'Admin dashboard',
    i18n,

    get tabs() {
      return [
        { id: 'dashboard', label: i18n.tabDashboard || 'Dashboard', href: null },
        { id: 'courses', label: i18n.courses || 'Courses', href: this.links.courses || null },
        { id: 'students', label: i18n.students || 'Students', href: null },
        { id: 'enrolments', label: i18n.enrolments || 'Enrollments', href: null },
        { id: 'sales', label: i18n.sales || 'Sales', href: null },
      ];
    },

    get pageEyebrow() {
      return this.eyebrow;
    },

    get pageTitle() {
      return titles[this.view] || titles.dashboard;
    },

    get activeRange() {
      return this.ranges[this.range] || { bars: [], best: [], studentsDeltaPct: 0, enrolDeltaPct: 0, salesSeries: [] };
    },

    get bestCourses() {
      return Array.isArray(this.activeRange.best) ? this.activeRange.best : [];
    },

    get chartBars() {
      return Array.isArray(this.activeRange.bars) ? this.activeRange.bars : [];
    },

    get enrolWeeks() {
      return buildEnrolWeeks(this.chartBars);
    },

    get activeEnrolWeek() {
      const weeks = this.enrolWeeks;
      if (!weeks.length) {
        return { id: '', label: '', bars: [] };
      }
      return weeks.find((week) => week.id === this.enrolWeekKey) || weeks[weeks.length - 1];
    },

    get visibleEnrolBars() {
      return Array.isArray(this.activeEnrolWeek.bars) ? this.activeEnrolWeek.bars : [];
    },

    get chartRangeText() {
      const note = this.activeRange.chartNote || '';
      const weekLabel = this.activeEnrolWeek.label || '';
      if (note && weekLabel) {
        return `${note} · ${weekLabel}`;
      }
      return weekLabel || note;
    },

    get statusTiles() {
      const parts = [
        { key: 'published', label: i18n.statusPublished || 'Published', value: this.status.published || 0, hint: i18n.statusPubHint || '' },
        { key: 'draft', label: i18n.statusDraft || 'Draft', value: this.status.draft || 0, hint: i18n.statusDraftHint || '' },
        { key: 'archived', label: i18n.statusArchived || 'Archived', value: this.status.archived || 0, hint: i18n.statusArchHint || '' },
      ];
      const total = Math.max(1, parts.reduce((s, p) => s + p.value, 0));
      return parts.map((p) => ({ ...p, pct: Math.round((p.value / total) * 100) }));
    },

    get statusNote() {
      const d = this.status.draft || 0;
      if (d <= 0) return i18n.draftNoteNone || '';
      if (d === 1) return i18n.draftNoteOne || '';
      return (i18n.draftNoteMany || '%d drafts').replace('%d', String(d));
    },

    get coursesShowingLabel() {
      const n = this.courses.length;
      const t = this.totals.courses || n;
      return (i18n.showingOf || 'Showing %1$d of %2$d courses')
        .replace('%1$d', String(n))
        .replace('%2$d', String(t));
    },

    get hasSalesActivity() {
      const series = this.activeSalesSeries;
      const orders = this.sales.orders || [];
      return orders.length > 0 || series.some((v) => Number(v) > 0);
    },

    get activeSalesSeries() {
      if (Array.isArray(this.activeRange.salesSeries) && this.activeRange.salesSeries.length) {
        return this.activeRange.salesSeries;
      }
      return Array.isArray(this.sales.series) ? this.sales.series : [];
    },

    formatNumber,
    formatDelta,

    init() {
      this.ensureEnrolWeek();
      this.scheduleCharts();
    },

    ensureEnrolWeek() {
      const weeks = this.enrolWeeks;
      if (!weeks.length) {
        this.enrolWeekKey = '';
        return;
      }
      if (!weeks.some((week) => week.id === this.enrolWeekKey)) {
        // Default: current week (last chunk in the selected period).
        this.enrolWeekKey = weeks[weeks.length - 1].id;
      }
    },

    setRange(key) {
      if (this.ranges[key]) {
        this.range = key;
        this.enrolWeekKey = '';
        this.ensureEnrolWeek();
        this.scheduleCharts();
      }
    },

    setEnrolWeek(id) {
      const next = String(id || '');
      if (!this.enrolWeeks.some((week) => week.id === next)) {
        return;
      }
      this.enrolWeekKey = next;
      this.enrolWeekOpen = false;
      this.scheduleCharts();
    },

    showView(id) {
      this.view = id;
      this.scheduleCharts();
      window.scrollTo({ top: 0, behavior: 'smooth' });
    },

    saleTagClass(status) {
      if (status === 'Paid') return 'is-ok';
      if (status === 'Refunded') return 'is-ref';
      return 'is-wait';
    },

    scheduleCharts() {
      this.$nextTick(() => {
        requestAnimationFrame(() => {
          requestAnimationFrame(() => this.redrawCharts());
        });
      });
    },

    redrawCharts() {
      const store = getCharts(this.$el);
      if (this.view === 'dashboard') {
        this.renderEnrolChart(store);
        this.renderStatusChart(store);
        store.enrol?.resize();
        store.status?.resize();
      }
      if (this.view === 'sales' && this.sales.available && this.hasSalesActivity) {
        this.renderSalesChart(store);
        store.sales?.resize();
      }
    },

    renderEnrolChart(store) {
      const canvas = this.$refs.enrolChart;
      if (!canvas) return;

      destroyChart(store.enrol);

      const weekBars = this.visibleEnrolBars;
      const labels = weekBars.map((b) => formatWeekDayLabel(b));
      const values = weekBars.map((b) => Number(b.value) || 0);
      const tipSuffix = i18n.enrolmentsWord || 'enrollments';

      store.enrol = new Chart(canvas.getContext('2d'), {
        type: 'bar',
        data: {
          labels,
          datasets: [
            {
              data: values,
              backgroundColor: barColors(values),
              hoverBackgroundColor: MINT.line,
              borderColor: barColors(values),
              borderWidth: 1,
              borderRadius: 6,
              borderSkipped: false,
              maxBarThickness: 36,
              categoryPercentage: 0.7,
              barPercentage: 0.8,
            },
          ],
        },
        options: {
          ...chartDefaults,
          scales: {
            ...chartDefaults.scales,
            x: {
              ...chartDefaults.scales.x,
              ticks: {
                ...chartDefaults.scales.x.ticks,
                autoSkip: false,
                maxTicksLimit: 7,
              },
            },
          },
          plugins: {
            ...chartDefaults.plugins,
            tooltip: {
              ...chartDefaults.plugins.tooltip,
              callbacks: {
                title: (items) => (items[0] ? String(items[0].label) : ''),
                label: (item) => `${item.parsed.y} ${tipSuffix}`,
              },
            },
          },
        },
      });
    },

    renderStatusChart(store) {
      const canvas = this.$refs.statusChart;
      if (!canvas) return;

      destroyChart(store.status);

      const tiles = this.statusTiles;
      const labels = tiles.map((t) => t.label);
      const values = tiles.map((t) => Number(t.value) || 0);
      const max = Math.max(...values, 0);

      store.status = new Chart(canvas.getContext('2d'), {
        type: 'bar',
        data: {
          labels,
          datasets: [
            {
              data: values,
              backgroundColor: values.map((v) => (v === max && max > 0 ? MINT.barPeak : MINT.bar)),
              borderColor: values.map((v) => (v === max && max > 0 ? MINT.barPeak : MINT.bar)),
              borderWidth: 1,
              borderRadius: 8,
              borderSkipped: false,
              barThickness: 22,
            },
          ],
        },
        options: {
          indexAxis: 'y',
          responsive: true,
          maintainAspectRatio: false,
          animation: { duration: 700, easing: 'easeOutQuart' },
          plugins: {
            legend: { display: false },
            tooltip: {
              ...chartDefaults.plugins.tooltip,
              callbacks: {
                title: (items) => (items[0] ? String(items[0].label) : ''),
                label: (item) => String(item.parsed.x),
              },
            },
          },
          scales: {
            x: {
              beginAtZero: true,
              grace: '8%',
              grid: { color: MINT.grid },
              ticks: { color: MINT.ink3, font: { size: 12, weight: '600' }, precision: 0 },
              border: { display: false },
            },
            y: {
              grid: { display: false },
              ticks: { color: MINT.ink2, font: { size: 13, weight: '600' } },
              border: { display: false },
            },
          },
        },
      });
    },

    renderSalesChart(store) {
      const canvas = this.$refs.salesChart;
      if (!canvas) return;

      destroyChart(store.sales);

      const bars = this.chartBars;
      const series = this.activeSalesSeries.map(Number);
      const labels =
        bars.length === series.length
          ? bars.map((b) => String(b.label || ''))
          : series.map((_, i) => String(i + 1));
      const sym = this.sales.currencySymbol || '$';

      store.sales = new Chart(canvas.getContext('2d'), {
        type: 'line',
        data: {
          labels,
          datasets: [
            {
              data: series,
              borderColor: MINT.line,
              backgroundColor: MINT.fill,
              borderWidth: 3,
              pointRadius: (ctx) => {
                const vals = ctx.chart.data.datasets[0].data.map(Number);
                const peak = Math.max(...vals, 0);
                const v = Number(ctx.raw) || 0;
                if (v === peak && peak > 0) return 6;
                return ctx.dataIndex % 5 === 0 ? 4 : 0;
              },
              pointHoverRadius: 6,
              pointBackgroundColor: MINT.bar,
              pointBorderColor: '#fff',
              pointBorderWidth: 2,
              fill: true,
              tension: 0.35,
            },
          ],
        },
        options: {
          ...chartDefaults,
          plugins: {
            ...chartDefaults.plugins,
            tooltip: {
              ...chartDefaults.plugins.tooltip,
              callbacks: {
                title: (items) => (items[0] ? String(items[0].label) : ''),
                label: (item) => `${sym}${item.parsed.y} revenue`,
              },
            },
          },
          scales: {
            ...chartDefaults.scales,
            y: {
              ...chartDefaults.scales.y,
              ticks: {
                ...chartDefaults.scales.y.ticks,
                callback: (value) => `${sym}${value}`,
              },
            },
          },
        },
      });
    },

    exportCsv() {
      const bars = this.chartBars;
      if (!bars.length) {
        window.MintLMS?.toast?.error(i18n.exportEmpty || 'Nothing to export yet.');
        return;
      }
      const lines = ['date,enrolments'];
      bars.forEach((b) => lines.push(`${csvEscape(b.label).slice(1, -1)},${Number(b.value) || 0}`));
      downloadBlob('mint-lms-enrolments.csv', lines);
      window.MintLMS?.toast?.success(i18n.csvReady || 'CSV downloaded');
    },
  };
}

export { mintAdminDashboard };
