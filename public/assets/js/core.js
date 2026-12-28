'use strict';

// ============================================================================
// Core Helpers, Constants, State, API & Shared UI Components
// ============================================================================

const $ = (selector) => document.querySelector(selector);

const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (ch) => ({
  '&': '&amp;',
  '<': '&lt;',
  '>': '&gt;',
  '"': '&quot;',
  "'": '&#39;',
}[ch]));

const money = (amount) => new Intl.NumberFormat('en-MY', {
  style: 'currency',
  currency: 'MYR',
  currencyDisplay: 'narrowSymbol',
}).format(amount).replace('MYR', 'RM');

const hours = (h) => Number(h.toFixed(2)) + ' h';
const today = window.SITEWAGE_BOOT.today;
const uid = () => Math.random().toString(36).slice(2);
const fmtdate = (iso) => new Date(iso + 'T00:00:00').toLocaleDateString('en-GB', {
  day: 'numeric',
  month: 'short',
  year: 'numeric',
});
const initials = (name) => name.split(' ').map((part) => part[0]).slice(0, 2).join('');
const minute = (time) => {
  const [h, m] = time.split(':').map(Number);
  return h * 60 + m;
};
const dur = (start, end) => (minute(end) - minute(start)) / 60;
const round = (n) => Math.round((n + Number.EPSILON) * 100) / 100;

const SLOTS = [['08:00', '10:00'], ['10:00', '12:00'], ['13:00', '15:00'], ['15:00', '17:00']];
const LEGACY_SLOTS = [['08:00', '10:00'], ['10:00', '12:00'], ['12:00', '14:00'], ['14:00', '17:00']];
const CATS = {
  'Housekeeping': [], 'JKR Site Office': [], 'Hoarding': [], 'Wash Trough': [],
  'Kongsi': [], 'Piling': [], 'Site Office': [], 'Safety': [], 'Formwork': [],
};
const CHART_COLORS = ['#4b644a', '#7da35d', '#b8863b', '#516b78', '#8c6d46', '#68846c', '#5e7a52', '#a67c52', '#46615d'];
const ADD_PROJECT_OPTION = '__add_project__';

let db = window.SITEWAGE_BOOT;
const baseUrl = window.SITEWAGE_BOOT.baseUrl || '';
const isAdmin = db.user.role === 'admin';
const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

let screen = isAdmin ? 'dashboard' : 'form';
let filters = { month: db.reports[0]?.date.slice(0, 7) || db.today.slice(0, 7), project: '', worker: '' };
let rf = { date: '', category: '', worker: '', project: '', search: '' };
let editId = null;
let photos = [];
let slotPhotos = Array.from({ length: 5 }, () => []);
let uploadEpoch = 0;
let navEpoch = 0;
let pendingUploads = 0;
let toastTimer;
let directoryProject = '';

async function api(path, method = 'GET', payload) {
  const res = await fetch(baseUrl + '/workspace/' + path, {
    method,
    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
    credentials: 'same-origin',
    ...(payload !== undefined ? { body: JSON.stringify(payload) } : {}),
  });

  if (res.status === 401 || res.status === 419) {
    location.href = baseUrl + '/login';
    throw Error('Please sign in again.');
  }

  const body = await res.json().catch(() => ({}));
  if (!res.ok) {
    const firstError = Object.values(body.errors || {}).flat()[0];
    throw Error(firstError || body.message || 'Could not save. Please retry.');
  }

  if (body.data) db = body.data;
  return body;
}

const icons = {
  dashboard: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
  form: '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2h6v2M9 10h6M9 14h6M9 18h4"/>',
  reports: '<path d="M4 6h16M4 12h16M4 18h16"/><circle cx="7" cy="6" r="1"/><circle cx="7" cy="12" r="1"/>',
  activities: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M9 9v11M3 14h18"/>',
  wages: '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="12" cy="12" r="3"/><path d="M3 9h3M18 15h3"/>',
  workers: '<circle cx="10" cy="7" r="3"/><path d="M4 20v-3a6 6 0 0 1 12 0v3M17 4a3 3 0 0 1 0 6M20 20v-3a5 5 0 0 0-3-4"/>',
  clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
  plus: '<path d="M12 5v14M5 12h14"/>',
  download: '<path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/>',
  eye: '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
  image: '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8" cy="8" r="2"/><path d="m3 17 6-5 4 4 3-3 5 4"/>',
  edit: '<path d="m4 20 4-1L20 7l-4-4L4 15v5Z M14 5l4 4"/>',
  check: '<path d="m5 12 4 4L19 6"/>',
  camera: '<path d="M4 7h4l2-3h4l2 3h4a1 1 0 0 1 1 1v12H3V8a1 1 0 0 1 1-1Z"/><circle cx="12" cy="13" r="3"/>',
};

const icon = (key) => '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true">' + (icons[key] || icons.form) + '</svg>';

const navs = [
  ['dashboard', 'Overview'],
  ['form', 'Daily Work Form'],
  ['reports', 'Work Reports'],
  ['activities', 'Activity Summary'],
  ['wages', 'Monthly Wages'],
  ['workers', 'Workers & Rates'],
].filter(([key]) => isAdmin || ['form', 'reports'].includes(key));

function nav() {
  $('#nav').innerHTML = navs.map(([key, title]) =>
    '<button class="' + (screen === key ? 'active' : '') + '" title="' + esc(title) + '" aria-label="' + esc(title) + '"'
    + (screen === key ? ' aria-current="page"' : '') + ' data-nav="' + key + '">'
    + icon(key) + '<span class="nav-text">' + esc(title) + '</span></button>'
  ).join('');
  document.querySelectorAll('[data-nav]').forEach((b) => { b.onclick = () => go(b.dataset.nav); });
  $('#crumb').textContent = 'Workspace / ' + navs.find((item) => item[0] === screen)[1];
}

async function go(nextScreen) {
  if (!navs.some((item) => item[0] === nextScreen)) return;
  const epoch = ++navEpoch;
  screen = nextScreen;
  uploadEpoch++;
  pendingUploads = 0;

  if (nextScreen === 'form') {
    editId = null;
    photos = [];
    slotPhotos = Array.from({ length: 5 }, () => []);
  }

  document.body.classList.remove('menu-open');
  syncMenu();

  try {
    const fresh = await api('data');
    if (epoch !== navEpoch) return;
    db = fresh;
  } catch (error) {
    if (epoch !== navEpoch) return;
    toast(error.message);
  }

  render();
  window.scrollTo({ top: 0, behavior: 'instant' });
}

function toast(message) {
  $('#toast').textContent = message;
  $('#toast').classList.add('show');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => $('#toast').classList.remove('show'), 3500);
}

function closeDialog() {
  $('#dialog').close();
}

function dialog(title, html) {
  $('#dialogContent').innerHTML =
    '<div class="dialog-head"><h2>' + esc(title) + '</h2>'
    + '<button class="iconbtn" onclick="closeDialog()" aria-label="Close">✕</button></div>'
    + '<div class="dialog-body">' + html + '</div>';
  $('#dialog').showModal();
}

function worker(id) {
  return db.workers.find((w) => w.id === id) || { name: 'Select a worker', id, role: '', rate: 0, ot: 0 };
}

function projectWorkers(project, includeHistorical = false) {
  if (!project) return includeHistorical ? db.workers : [];
  return db.workers.filter((w) =>
    w.project === project || (includeHistorical && db.reports.some((r) => r.worker === w.id && r.project === project))
  );
}

function options(items, selected, labelFn) {
  return items.map((item) => {
    const val = typeof item === 'string' ? item : item.id;
    const text = typeof item === 'string' ? item : (labelFn ? labelFn(item) : item.name);
    return '<option value="' + esc(val) + '" ' + (val === selected ? 'selected' : '') + '>' + esc(text) + '</option>';
  }).join('');
}

function select(id, items, selected, placeholder, labelFn) {
  return '<select id="' + id + '">'
    + (placeholder !== undefined ? '<option value="">' + esc(placeholder) + '</option>' : '')
    + options(items, selected, labelFn) + '</select>';
}

function field(label, inputHtml) {
  const match = inputHtml.match(/id="([^"]+)"/);
  return '<div class="field"><label' + (match ? ' for="' + esc(match[1]) + '"' : '') + '>' + label + '</label>' + inputHtml + '</div>';
}

function head(title, subtitle, actions = '') {
  return '<div class="heading"><div><h1>' + title + '</h1><p>' + subtitle + '</p></div><div class="btns">' + actions + '</div></div>';
}

function btn(text, iconKey, onclick, primary = false) {
  return '<button class="btn ' + (primary ? 'primary' : '') + '" onclick="' + onclick + '">' + icon(iconKey) + esc(text) + '</button>';
}

function panel(title, subtitle, body, action = '') {
  return '<section class="panel"><div class="panel-head"><div><h2>' + title + '</h2>'
    + (subtitle ? '<p>' + subtitle + '</p>' : '') + '</div>' + action + '</div>' + body + '</section>';
}

function card(label, value, hint, iconKey, highlight = false) {
  return '<div class="stat ' + (highlight ? 'highlight' : '') + '">'
    + '<div class="stat-top">' + label + '<div class="stat-icon">' + icon(iconKey) + '</div></div>'
    + '<strong>' + value + '</strong><small>' + hint + '</small></div>';
}

function workerAvatar(w, size = '') {
  const sizeClass = size === 'large' ? 'worker-avatar-lg' : size === 'small' ? 'small' : '';
  const img = w.profilePhoto
    ? '<img src="' + esc(w.profilePhoto) + '" alt="" loading="lazy" decoding="async" onerror="this.remove()">'
    : '';
  return '<span class="avatar worker-avatar ' + sizeClass + '" aria-hidden="true">'
    + '<span>' + esc(initials(w.name || 'Worker')) + '</span>' + img + '</span>';
}

function workerCell(w, editablePhoto = false) {
  const avatar = workerAvatar(w);
  const photo = editablePhoto && isAdmin
    ? '<button type="button" class="worker-photo-button" data-worker-photo="' + esc(w.id)
      + '" title="Change profile picture" aria-label="Change profile picture for ' + esc(w.name) + '">'
      + avatar + '<span class="worker-camera-badge" aria-hidden="true">' + icon('camera') + '</span></button>'
    : avatar;
  return '<div class="worker-cell">' + photo
    + '<div><strong>' + esc(w.name) + '</strong><span class="sub">' + esc(w.id) + ' · ' + esc(w.role) + '</span></div></div>';
}

function calc(report) {
  if (report.calculation) return report.calculation;
  let n = 0;
  let o = 0;
  for (const task of report.tasks) {
    const h = dur(task.start, task.end);
    if (task.ot) o += h;
    else n += h;
  }
  const basic = round(n * report.rate);
  const ot = round(o * report.otRate);
  return { n, o, basic, ot, total: round(basic + ot) };
}

function sum(reportsList) {
  return reportsList.reduce((acc, r) => {
    const c = calc(r);
    acc.n += c.n;
    acc.o += c.o;
    acc.basic += c.basic;
    acc.ot += c.ot;
    acc.total += c.total;
    acc.tasks += r.tasks.length;
    return acc;
  }, { n: 0, o: 0, basic: 0, ot: 0, total: 0, tasks: 0 });
}

function periodReports() {
  return db.reports.filter((r) =>
    r.date.startsWith(filters.month)
    && (!filters.project || r.project === filters.project)
    && (!filters.worker || r.worker === filters.worker)
  );
}

function groups(reportsList) {
  return [...new Set(reportsList.map((r) => r.worker))].map((id) => {
    const entries = reportsList.filter((r) => r.worker === id);
    return { w: worker(id), entries, days: new Set(entries.map((r) => r.date)).size, ...sum(entries) };
  }).sort((a, b) => a.w.name.localeCompare(b.w.name));
}

function hasSummaryProject() { return !!filters.project && db.projects.includes(filters.project); }
function summaryReports() { return hasSummaryProject() ? periodReports() : []; }
function categoryNames(original = null) {
  const names = Object.keys(CATS);
  if (original?.category && !names.includes(original.category)) names.push(original.category);
  return names;
}
function categoryLabel(task, separator = ' · ') {
  return esc(task.category) + (task.type ? separator + esc(task.type) : '');
}
function taskGroups(reportsList) {
  const map = new Map();
  for (const r of reportsList) {
    for (const t of r.tasks) {
      if (!map.has(t.category)) map.set(t.category, { h: 0, c: 0 });
      const entry = map.get(t.category);
      entry.h += dur(t.start, t.end);
      entry.c++;
    }
  }
  return [...map.entries()].sort((a, b) => b[1].h - a[1].h);
}

function categoryBreakdown(reportsList) {
  const map = new Map(Object.keys(CATS).map((cat) => [cat, { h: 0, c: 0 }]));
  for (const r of reportsList) {
    for (const t of r.tasks) {
      if (!map.has(t.category)) continue;
      const entry = map.get(t.category);
      entry.h += dur(t.start, t.end);
      entry.c++;
    }
  }
  return [...map.entries()];
}
