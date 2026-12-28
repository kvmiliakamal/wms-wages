'use strict';

// ============================================================================
// Dashboard, Monthly Wages, Activity Summary & Work Reports Screens
// ============================================================================

function monthFilter(projectRequired = false) {
  const workerList = projectRequired && !hasSummaryProject() ? [] : projectWorkers(filters.project, true);
  const workerPlaceholder = projectRequired && !hasSummaryProject() ? 'Select project first' : 'All workers';

  return '<div class="filterbar">'
    + field('Project' + (projectRequired ? ' <span class="required">*</span>' : ''),
      select('projectFilter', db.projects, filters.project, projectRequired ? 'Select project' : 'All projects'))
    + field('Month', '<input id="month" type="month" value="' + esc(filters.month) + '">')
    + field('Worker', select('workerFilter', workerList, filters.worker, workerPlaceholder))
    + '</div>';
}

function summaryPrompt(title) {
  $('#content').innerHTML =
    head(title, 'Choose a project and month to view its workers and work records.')
    + monthFilter(true)
    + panel(
      'Select a project',
      'Reports are generated separately for each project.',
      '<div class="panel-body muted">Select a project above to view its report and export the Excel workbook.</div>'
    );
  hookMonth(true);
}

function summaryCaption() {
  return esc(filters.project) + ' · ' + esc(filters.month)
    + (filters.worker ? ' · ' + esc(worker(filters.worker).name) : ' · All workers');
}

function hookMonth(projectRequired = false) {
  if (projectRequired) {
    $('#projectFilter').required = true;
    $('#workerFilter').disabled = !hasSummaryProject();
  }
  for (const [id, prop] of [['month', 'month'], ['projectFilter', 'project'], ['workerFilter', 'worker']]) {
    $('#' + id).onchange = (e) => {
      filters[prop] = e.target.value || (prop === 'month' ? db.today.slice(0, 7) : '');
      if (prop === 'project') filters.worker = '';
      render();
    };
  }
}

function statCards(reportsList) {
  const s = sum(reportsList);
  return '<div class="stats">'
    + card('Workers', new Set(reportsList.map((r) => r.worker)).size, 'With recorded work', 'workers')
    + card('Regular hours', hours(s.n), 'Recorded this month', 'clock')
    + card('Overtime', hours(s.o), money(s.ot) + ' overtime wages', 'clock')
    + card('Total wages', money(s.total), 'Regular + overtime', 'wages', true)
    + '</div>';
}

function reportTable(reportsList) {
  const rows = reportsList.length
    ? reportsList.map((r) => {
        const c = calc(r);
        return '<tr>'
          + '<td><strong>' + esc(r.id) + '</strong><span class="sub">' + fmtdate(r.date) + '</span></td>'
          + '<td>' + workerCell(worker(r.worker)) + '</td>'
          + '<td>' + esc(r.project) + '</td>'
          + '<td class="num">' + r.tasks.length + '</td>'
          + '<td class="num">' + hours(c.n) + '</td>'
          + '<td class="num">' + money(r.rate) + '/h<span class="sub">OT ' + money(r.otRate) + '/h</span></td>'
          + '<td class="num"><strong>' + hours(c.n + c.o) + '</strong></td>'
          + '<td class="num">' + (c.o ? '<span class="status ot">' + hours(c.o) + '</span>' : '—') + '</td>'
          + '<td class="num"><strong>' + money(c.total) + '</strong></td>'
          + '<td><button class="iconbtn" aria-label="View report ' + esc(r.id) + '" onclick="viewReport(\'' + r.id + '\')">' + icon('eye') + '</button></td>'
          + '</tr>';
      }).join('')
    : '<tr><td colspan="10" class="empty">No work reports match these filters.</td></tr>';

  return '<div class="tablewrap"><table><thead><tr>'
    + '<th>Report / date</th><th>Worker</th><th>Project</th>'
    + '<th class="num">Tasks</th><th class="num">Regular</th><th class="num">Rate / hour</th>'
    + '<th class="num">Total hours</th><th class="num">OT</th><th class="num">Wages</th><th>Action</th>'
    + '</tr></thead><tbody>' + rows + '</tbody></table></div>';
}

function activityRows(reportsList) {
  return reportsList
    .flatMap((r) => r.tasks.map((t) => ({ r, t, w: worker(r.worker) })))
    .sort((a, b) => b.r.date.localeCompare(a.r.date) || a.w.name.localeCompare(b.w.name) || a.t.start.localeCompare(b.t.start));
}

function activityTable(reportsList) {
  const entries = activityRows(reportsList);
  const rows = entries.length
    ? entries.map(({ r, t, w }) => {
        const taskHours = dur(t.start, t.end);
        const taskWage = t.wage ?? round(taskHours * (t.ot ? r.otRate : r.rate));
        const badge = (t.photos || []).length ? '<span class="evidence-count">' + icon('image') + ' ' + t.photos.length + '</span>' : '—';

        return '<tr>'
          + '<td>' + fmtdate(r.date) + '</td><td>' + workerCell(w) + '</td><td>' + esc(r.project) + '</td>'
          + '<td><span class="activity-time">' + esc(t.start) + ' – ' + esc(t.end) + '</span></td>'
          + '<td class="activity-description"><strong>' + categoryLabel(t) + '</strong><div>' + esc(t.detail) + '</div>'
          + '<div class="muted">Status / remarks: ' + esc(t.remarks || '—') + '</div></td>'
          + '<td>' + (t.ot ? '<span class="status ot">Overtime</span>' : '<span class="status">Regular</span>') + '</td>'
          + '<td class="num">' + hours(taskHours) + '</td><td class="num">' + money(taskWage) + '</td>'
          + '<td>' + badge + '</td><td><button class="link" onclick="viewReport(\'' + r.id + '\')">' + esc(r.id) + '</button></td></tr>';
      }).join('')
    : '<tr><td class="empty" colspan="10">No work activities recorded for the selected period.</td></tr>';

  return '<div class="tablewrap"><table><thead><tr>'
    + '<th>Date</th><th>Worker</th><th>Project</th><th>Time slot</th><th>Work activity / details</th>'
    + '<th>Type</th><th class="num">Hours</th><th class="num">Wages</th><th>Evidence</th><th>Report</th>'
    + '</tr></thead><tbody>' + rows + '</tbody></table></div>';
}

function dashboard() {
  const rs = periodReports();
  const g = groups(rs);
  const tg = categoryBreakdown(rs);
  const maxWage = Math.max(1, ...g.map((a) => a.total));

  const wageBars = g.length
    ? g.map((a) =>
        '<div class="barrow"><span>' + esc(a.w.name.split(' ')[0]) + '</span>'
        + '<div class="bartrack"><div class="barfill" style="width:' + (a.total / maxWage * 100) + '%"></div></div>'
        + '<strong>' + money(a.total) + '</strong></div>'
      ).join('')
    : '<p class="empty">No wages recorded.</p>';

  const categoryRows = tg.map(([cat, x], i) =>
    '<div class="taskrow"><span class="tasklabel"><span class="colored" style="background:'
    + CHART_COLORS[i % CHART_COLORS.length] + '"></span>' + esc(cat) + '</span>'
    + '<strong class="' + (x.h ? '' : 'muted') + '">' + hours(x.h) + '</strong></div>'
  ).join('');

  const recent = [...rs].sort((a, b) => b.date.localeCompare(a.date)).slice(0, 6);

  $('#content').innerHTML =
    head('Workforce overview', 'Monitor daily work, working hours and monthly labour costs.', btn('New work report', 'plus', "go('form')", true))
    + monthFilter() + statCards(rs)
    + '<div class="charts">'
    + panel('Wages by worker', 'Total wages for the selected period', '<div class="panel-body">' + wageBars + '</div>', '<button class="link" onclick="go(\'wages\')">View summary</button>')
    + panel('Work breakdown', 'Hours by work category', '<div class="panel-body">' + categoryRows + '</div>')
    + '</div>'
    + panel('Recent work reports', 'Latest saved daily reports', reportTable(recent), '<button class="link" onclick="go(\'reports\')">All reports</button>');

  hookMonth();
}

async function wages() {
  if (!hasSummaryProject()) { summaryPrompt('Monthly wages'); return; }

  const rs = summaryReports();
  const filterKey = JSON.stringify(filters);
  $('#content').innerHTML = head('Monthly wages', summaryCaption()) + monthFilter(true) + '<div class="panel"><div class="panel-body">Loading monthly records…</div></div>';
  hookMonth(true);

  let g;
  let s;
  try {
    const result = await api('monthly-summary?' + new URLSearchParams(filters).toString());
    if (screen !== 'wages' || filterKey !== JSON.stringify(filters)) return;

    g = result.workers.map((x) => ({
      w: worker(x.worker), entries: rs.filter((r) => r.worker === x.worker),
      days: x.days, tasks: x.tasks, n: x.normalHours, o: x.overtimeHours,
      basic: x.basicWages, ot: x.overtimeWages, total: x.totalWages,
    }));
    s = g.reduce((a, x) => ({
      n: a.n + x.n, o: a.o + x.o, basic: a.basic + x.basic, ot: a.ot + x.ot, total: a.total + x.total, tasks: a.tasks + x.tasks,
    }), { n: 0, o: 0, basic: 0, ot: 0, total: 0, tasks: 0 });
  } catch (error) {
    if (screen !== 'wages' || filterKey !== JSON.stringify(filters)) return;
    $('#content').innerHTML = head('Monthly wages', summaryCaption()) + monthFilter(true)
      + '<div class="panel"><div class="panel-body">' + esc(error.message) + ' <button class="btn" onclick="render()">Retry</button></div></div>';
    hookMonth(true);
    return;
  }

  const rows = g.map((a) =>
    '<tr><td>' + workerCell(a.w) + '</td><td class="num">' + a.days + '</td><td class="num">' + a.tasks + '</td>'
    + '<td class="num">' + hours(a.n) + '</td><td class="num">' + hours(a.o) + '</td>'
    + '<td class="num">' + money(a.basic) + '</td><td class="num">' + money(a.ot) + '</td>'
    + '<td class="num"><strong>' + money(a.total) + '</strong></td>'
    + '<td><button class="link" onclick="workerDetail(\'' + a.w.id + '\')">Details</button></td></tr>'
  ).join('');

  const workRows = categoryBreakdown(rs).map(([c, x]) =>
    '<tr><td>' + esc(c) + '</td><td class="num">' + x.c + '</td><td class="num' + (x.h ? '' : ' muted') + '">' + hours(x.h) + '</td></tr>'
  ).join('');

  $('#content').innerHTML =
    head('Monthly wages', summaryCaption(), btn('Activity summary', 'activities', "go('activities')") + btn('Export Excel', 'download', 'exportWorkbook()', true))
    + monthFilter(true) + statCards(rs)
    + panel('Worker wage summary', 'Only workers with saved records in ' + esc(filters.project) + '.',
      '<div class="tablewrap"><table><thead><tr><th>Worker</th><th class="num">Days worked</th><th class="num">Tasks</th>'
      + '<th class="num">Regular hours</th><th class="num">OT hours</th><th class="num">Basic wages</th><th class="num">OT wages</th>'
      + '<th class="num">Total wages</th><th>Action</th></tr></thead><tbody>'
      + (rows || '<tr><td colspan="9" class="empty">No work reports for this period.</td></tr>')
      + '<tr class="total"><td>' + (filters.worker ? 'Worker total' : 'Project total') + '</td>'
      + '<td class="num">' + g.reduce((a, b) => a + b.days, 0) + '</td><td class="num">' + s.tasks + '</td>'
      + '<td class="num">' + hours(s.n) + '</td><td class="num">' + hours(s.o) + '</td>'
      + '<td class="num">' + money(s.basic) + '</td><td class="num">' + money(s.ot) + '</td>'
      + '<td class="num">' + money(s.total) + '</td><td></td></tr></tbody></table></div>')
    + panel('Work summary', 'Separate from wages: hours and frequency by task category.',
      '<div class="tablewrap"><table><thead><tr><th>Work category</th><th class="num">Task entries</th><th class="num">Total hours</th></tr></thead><tbody>'
      + (workRows || '<tr><td colspan="3" class="empty">No work recorded.</td></tr>') + '</tbody></table></div>')
    + '<p class="notice">Wage calculations use the historical rate stored with each report. Actual payroll rules and break schedules must be confirmed before production use.</p>';

  hookMonth(true);
}

function activities() {
  if (!hasSummaryProject()) { summaryPrompt('Activity summary report'); return; }

  const rs = summaryReports();
  const g = groups(rs);
  const s = sum(rs);

  const rollup = g.map((a) =>
    '<tr><td>' + workerCell(a.w) + '</td><td>' + esc([...new Set(a.entries.map((r) => r.project))].join(', ')) + '</td>'
    + '<td class="num">' + a.days + '</td><td class="num">' + a.tasks + '</td>'
    + '<td class="num">' + hours(a.n) + '</td><td class="num">' + hours(a.o) + '</td>'
    + '<td class="num"><strong>' + money(a.total) + '</strong></td></tr>'
  ).join('');

  const detailPanels = g.length
    ? g.map((a) => panel(
        'Activities · ' + esc(a.w.name) + ' (' + esc(a.w.id) + ')',
        a.tasks + ' activities · ' + a.days + ' days · ' + hours(a.n + a.o) + ' · ' + money(a.total),
        activityTable(a.entries)
      )).join('')
    : panel('Recorded activities', '', activityTable([]));

  $('#content').innerHTML =
    head('Activity summary report', summaryCaption(), btn('Export Excel', 'download', 'exportWorkbook()', true))
    + monthFilter(true)
    + '<div class="stats">'
    + card('Workers', g.length, 'With recorded activities', 'workers')
    + card('Daily reports', rs.length, 'Saved worker records', 'reports')
    + card('Work activities', s.tasks, 'Individual task entries', 'activities')
    + card('Total hours', hours(s.n + s.o), 'Regular + overtime', 'clock', true)
    + '</div>'
    + panel('Summary by worker', 'One row per worker within the selected project.',
      '<div class="tablewrap"><table><thead><tr><th>Worker</th><th>Project</th><th class="num">Days</th><th class="num">Activities</th>'
      + '<th class="num">Regular hours</th><th class="num">OT hours</th><th class="num">Total wages</th></tr></thead><tbody>'
      + (rollup || '<tr><td colspan="7" class="empty">No matching workers with saved activities.</td></tr>')
      + '<tr class="total"><td>' + (filters.worker ? 'Worker total' : 'Project total') + '</td><td></td>'
      + '<td class="num">' + g.reduce((a, b) => a + b.days, 0) + '</td><td class="num">' + s.tasks + '</td>'
      + '<td class="num">' + hours(s.n) + '</td><td class="num">' + hours(s.o) + '</td>'
      + '<td class="num">' + money(s.total) + '</td></tr></tbody></table></div>')
    + detailPanels;

  hookMonth(true);
}

function workerDetail(id) {
  if (!hasSummaryProject()) return;
  const rs = summaryReports().filter((r) => r.worker === id);
  const s = sum(rs);
  const w = worker(id);

  dialog(
    w.name + ' · ' + filters.project + ' · ' + filters.month,
    '<div class="detail-grid">'
    + '<div><small>Regular hours</small><strong>' + hours(s.n) + '</strong></div>'
    + '<div><small>Overtime hours</small><strong>' + hours(s.o) + '</strong></div>'
    + '<div><small>Tasks recorded</small><strong>' + s.tasks + '</strong></div>'
    + '<div><small>Total wages</small><strong>' + money(s.total) + '</strong></div></div>'
    + '<h3>Daily work records</h3>' + reportTable(rs.sort((a, b) => a.date.localeCompare(b.date)))
    + '<h3>Recorded activities</h3>' + activityTable(rs)
    + '<h3>Work category summary</h3>'
    + categoryBreakdown(rs).map(([c, x]) =>
      '<div class="calc-line"><span>' + esc(c) + ' · ' + x.c + ' entries</span><strong class="' + (x.h ? '' : 'muted') + '">' + hours(x.h) + '</strong></div>'
    ).join('')
  );
}

function reports() {
  const rs = db.reports.filter((r) =>
    (!rf.date || r.date === rf.date)
    && (!rf.worker || r.worker === rf.worker)
    && (!rf.project || r.project === rf.project)
    && (!rf.category || r.tasks.some((t) => t.category === rf.category))
    && (!rf.search || [r.id, worker(r.worker).name, ...r.tasks.map((t) => (t.type || '') + ' ' + t.detail)].join(' ').toLowerCase().includes(rf.search.toLowerCase()))
  ).sort((a, b) => b.date.localeCompare(a.date));

  const allCategories = [...new Set([...Object.keys(CATS), ...db.reports.flatMap((r) => r.tasks.map((t) => t.category))])];

  $('#content').innerHTML =
    head('Work reports', 'View and manage individual daily work records.', btn('New work report', 'plus', "go('form')", true))
    + '<div class="filterbar">'
    + field('Date', '<input type="date" id="rdate" value="' + esc(rf.date) + '">')
    + field('Worker', select('rworker', projectWorkers(rf.project, true), rf.worker, 'All workers'))
    + field('Project', select('rproject', db.projects, rf.project, 'All projects'))
    + field('Work category', select('rcategory', allCategories, rf.category, 'All work'))
    + field('Search', '<input id="rsearch" placeholder="Report, worker, work..." value="' + esc(rf.search) + '">')
    + '<button class="btn" onclick="clearReportFilters()">Clear</button></div>'
    + panel('Daily reports', rs.length + ' records · select a report to review task details', reportTable(rs));

  for (const [id, key] of [['rdate', 'date'], ['rworker', 'worker'], ['rproject', 'project'], ['rcategory', 'category'], ['rsearch', 'search']]) {
    $('#' + id).onchange = (e) => {
      rf[key] = e.target.value;
      if (key === 'project' && !projectWorkers(rf.project, true).some((w) => w.id === rf.worker)) rf.worker = '';
      render();
    };
  }
}

function clearReportFilters() {
  rf = { date: '', category: '', worker: '', project: '', search: '' };
  render();
}

function evidenceGallery(items) {
  if (!items?.length) return '<p class="muted evidence-empty">No photo evidence attached.</p>';
  return '<div class="photos evidence-gallery">'
    + items.map((p) => '<a href="' + esc(p.data) + '" target="_blank" rel="noopener"><img loading="lazy" src="' + esc(p.data) + '" alt="' + esc(p.name) + '"></a>').join('')
    + '</div>';
}

function viewReport(id) {
  const r = db.reports.find((x) => x.id === id);
  if (!r) return;
  const c = calc(r);
  const w = worker(r.worker);
  if ($('#dialog').open) closeDialog();

  const tasksHtml = r.tasks.map((t) =>
    '<div class="task-detail"><span class="pill">' + esc(t.start) + ' – ' + esc(t.end) + ' · ' + hours(dur(t.start, t.end)) + '</span> '
    + (t.ot ? '<span class="status ot">OT</span>' : '')
    + '<h3>' + categoryLabel(t, ' / ') + '</h3><p>' + esc(t.detail) + '</p>'
    + '<p class="muted">Status / remarks: ' + esc(t.remarks || '—') + '</p>'
    + '<div class="task-evidence-label">Photo evidence · ' + (t.photos || []).length + ' photo(s)</div>'
    + evidenceGallery(t.photos || []) + '</div>'
  ).join('');

  const legacyHtml = (r.photos || []).length
    ? '<h3>Historical report-level evidence</h3><p class="muted">These earlier photos were not assigned to an individual activity.</p>' + evidenceGallery(r.photos)
    : '';

  dialog(
    r.id + ' · ' + w.name,
    '<div class="detail-grid">'
    + '<div><small>Date / Project</small><strong>' + fmtdate(r.date) + '</strong>' + esc(r.project) + '</div>'
    + '<div><small>Submitted by</small><strong>' + esc(r.pic) + '</strong></div>'
    + '<div><small>Regular / OT</small><strong>' + hours(c.n) + ' / ' + hours(c.o) + '</strong></div>'
    + '<div><small>Total wages</small><strong>' + money(c.total) + '</strong><small>' + money(r.rate) + '/h · ' + money(r.otRate) + '/h OT</small></div></div>'
    + '<h3>Work details</h3>' + tasksHtml + legacyHtml
    + '<div class="dialog-actions"><button class="btn danger" id="deleteReportBtn" onclick="deleteReport(\'' + id + '\')">Delete</button>'
    + btn('Edit report', 'edit', "editReport('" + id + "')", true) + '</div>'
  );
}

async function deleteReport(id) {
  if (!confirm('Delete this daily report? Monthly wages will be recalculated.')) return;
  const deleteBtn = $('#deleteReportBtn');
  if (deleteBtn) deleteBtn.disabled = true;
  try {
    await api('reports/' + encodeURIComponent(id), 'DELETE');
    closeDialog();
    render();
    toast('Report deleted. Wages recalculated.');
  } catch (error) {
    if (deleteBtn) deleteBtn.disabled = false;
    toast(error.message);
  }
}

function editReport(id) {
  closeDialog();
  screen = 'form';
  editId = id;
  uploadEpoch++;
  pendingUploads = 0;

  const r = db.reports.find((item) => item.id === id);
  photos = [...(r.photos || [])];
  slotPhotos = chosenSlots().map(([a, b]) => [...(r.tasks.find((t) => !t.ot && t.start === a && t.end === b)?.photos || [])]);
  slotPhotos.push([...(r.tasks.find((t) => t.ot)?.photos || [])]);
  render();
  window.scrollTo(0, 0);
}
