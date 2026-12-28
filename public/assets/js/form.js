'use strict';

// ============================================================================
// Daily Work Form, Photo Evidence & Image Compression
// ============================================================================

function chosenSlots() {
  const old = db.reports.find((r) => r.id === editId);
  return old?.legacySchedule ? LEGACY_SLOTS : SLOTS;
}

function taskFields(task, index) {
  return '<div class="field wide"><label for="cat' + index + '">Main work category <span class="required">*</span></label>'
    + select('cat' + index, categoryNames(task), task?.category || '', 'Select main category') + '</div>'
    + '<div class="field wide"><label for="detail' + index + '">Work description <span class="required">*</span></label>'
    + '<textarea id="detail' + index + '" rows="2" placeholder="Describe the specific work done (e.g. collected rubbish and cleared walkways)">' + esc(task?.detail || '') + '</textarea></div>'
    + '<div class="field wide"><label for="remarks' + index + '">Work status / remarks</label>'
    + '<input id="remarks' + index + '" placeholder="Completed, ongoing, issues or remarks" value="' + esc(task?.remarks || '') + '"></div>';
}

function slotEvidenceMarkup(index) {
  return '<div class="slot-evidence">'
    + '<label class="evidence-title" for="upload' + index + '">Photo evidence <span class="required">*</span></label>'
    + '<label class="upload slot-upload" for="upload' + index + '">' + icon('image')
    + '<strong>Add activity photos</strong>'
    + '<span class="hint">At least one photo of work done in this slot</span>'
    + '<input type="file" id="upload' + index + '" accept="image/*" multiple aria-describedby="evidenceState' + index + '">'
    + '</label>'
    + '<div id="evidenceState' + index + '" class="evidence-state" role="status"></div>'
    + '<div id="slotPhotos' + index + '" class="photos"></div></div>';
}

function slotMarkup(index, task, enabled, isOt = false) {
  const [start, end] = isOt ? [task?.start || '17:00', task?.end || '18:00'] : chosenSlots()[index];
  const unavailable = !isOt && dur(start, end) !== 2 && !task;
  const durationHint = isOt
    ? 'Optional · flexible time'
    : hours(dur(start, end)) + (dur(start, end) === 2 ? ' · locked' : ' · historical');

  const otInputs = isOt
    ? field('OT start time', '<input id="otstart" type="time" min="17:00" value="' + esc(start) + '">')
      + field('OT end time', '<input id="otend" type="time" value="' + esc(end) + '">')
    : '';

  return '<div class="slot ' + (!enabled ? 'disabled' : '') + '" id="slot' + index + '">'
    + '<div class="slot-time">' + (isOt ? 'Overtime' : start + ' – ' + end) + '<small>' + durationHint + '</small></div>'
    + '<div class="slot-main">'
    + '<div class="slot-top"><span class="pill">' + (isOt ? 'OT' : 'Regular work') + '</span>'
    + '<label class="toggle"><input type="checkbox" id="use' + index + '" ' + (enabled ? 'checked' : '') + (unavailable ? ' disabled' : '') + '> '
    + (isOt ? 'Include overtime' : 'Worked this slot') + '</label></div>'
    + '<div class="slot-fields">' + otInputs + taskFields(task, index) + slotEvidenceMarkup(index) + '</div>'
    + '</div></div>';
}

function updateFormWorkers(project) {
  const list = projectWorkers(project);
  const selectWorker = $('#fw');
  const label = project ? (list.length ? 'Select worker' : 'No assigned workers') : 'Select project first';
  selectWorker.innerHTML = '<option value="">' + label + '</option>' + options(list, '', (w) => w.name + ' · ' + w.id);
  selectWorker.disabled = !list.length;
  updateSummary();
}

function form() {
  const existing = db.reports.find((r) => r.id === editId);
  const schedule = chosenSlots();

  if (!db.workers.length) {
    $('#content').innerHTML = head(
      'Daily work form',
      'Ask an administrator to add a worker before recording work.',
      isAdmin ? btn('Add worker', 'plus', "go('workers')", true) : ''
    );
    return;
  }

  const assigned = existing ? [worker(existing.worker)] : [];
  const scheduleInfo = existing?.legacySchedule
    ? 'Historical schedule retained so previously recorded hours and wages are not reduced. New reports use two-hour blocks.'
    : '08:00–10:00, 10:00–12:00, 13:00–15:00 and 15:00–17:00. No slot is preselected. 12:00–13:00 is a break; optional overtime starts at 17:00.';

  const regularSlots = schedule.map(([a, b], i) => {
    const t = existing?.tasks.find((x) => !x.ot && x.start === a && x.end === b);
    return slotMarkup(i, t, !!t);
  }).join('');

  const otTask = existing?.tasks.find((t) => t.ot);
  const legacyPanel = (existing?.photos || []).length
    ? panel('Historical report-level evidence', 'Previously uploaded photos without a specific activity. New photos are added within each slot.', '<div class="panel-body"><div id="legacyPhotos" class="photos"></div></div>')
    : '';

  $('#content').innerHTML =
    head(existing ? 'Edit daily work report' : 'Daily work form', 'Record work in two-hour blocks. One report per worker per day.', btn('View reports', 'reports', "go('reports')"))
    + '<form id="workform"><div class="form-layout"><div>'
    + panel('Project & worker', 'Select the project first to see only its assigned workers.',
      '<div class="panel-body"><div class="form-grid">'
      + field('Project <span class="required">*</span>', select('fp', db.projects, existing?.project || '', 'Select project'))
      + field('Worker <span class="required">*</span>', select('fw', assigned, existing?.worker || '', existing ? 'Select worker' : 'Select project first', (w) => w.name + ' · ' + w.id))
      + field('Work date <span class="required">*</span>', '<input id="fd" type="date" required value="' + esc(existing?.date || today) + '">')
      + field('Supervisor / PIC', '<input id="pic" required value="' + esc(existing?.pic || db.user.name) + '">')
      + '</div>'
      + (existing ? '<p class="hint">Report project, worker and date are fixed to preserve recorded history.</p>' : '<p class="hint">Workers are assigned to one project at a time in Workers & Rates.</p>')
      + '</div>')
    + panel('Daily work activities', 'Tick only the slots worked. Enter the activity and attach at least one photo to each selected slot, including overtime.',
      '<div class="panel-body"><div class="info">' + scheduleInfo + '</div>' + regularSlots + slotMarkup(4, otTask, !!otTask, true) + '</div>')
    + legacyPanel + '</div>'
    + '<div class="panel summary-box"><div class="panel-head"><h2>Daily wage summary</h2></div>'
    + '<div class="panel-body" id="liveSummary"></div>'
    + '<div class="panel-body" style="padding-top:0">'
    + '<button type="submit" class="btn primary" style="width:100%">' + icon('check') + ' Save work report</button>'
    + '<p class="hint">Saving updates activity and wage summaries. Up to 5 activity photos per report.</p>'
    + '<p class="hint" id="photoCount" role="status"></p>'
    + '<p id="evidenceSummary" class="evidence-summary" role="status"></p></div></div></div></form>';

  for (let i = 0; i < 5; i++) {
    const toggle = $('#use' + i);
    toggle.onchange = () => {
      if (!toggle.checked && slotPhotos[i].length) toast('This activity and its photos will be excluded when you save.');
      $('#slot' + i).classList.toggle('disabled', !toggle.checked);
      updateSummary();
    };
    $('#upload' + i).onchange = (e) => addPhotos(e, i);
  }

  $('#fp').required = true;
  $('#fw').required = true;
  $('#fw').disabled = true;

  if (existing) {
    $('#fp').disabled = true;
    $('#fd').readOnly = true;
  } else {
    $('#fp').onchange = (e) => updateFormWorkers(e.target.value);
    $('#fw').onchange = updateSummary;
  }

  $('#otstart').oninput = updateSummary;
  $('#otend').oninput = updateSummary;
  $('#workform').onsubmit = saveReport;
  renderPhotos();
  updateSummary();
}

function ratesForForm() {
  const w = worker($('#fw').value);
  const old = db.reports.find((r) => r.id === editId);
  return old && old.worker === w.id ? { rate: old.rate, ot: old.otRate } : { rate: w.rate, ot: w.ot };
}

function activeSlots() { return slotPhotos.map((_, i) => i).filter((i) => $('#use' + i)?.checked); }
function selectedPhotoCount() { return activeSlots().reduce((n, i) => n + slotPhotos[i].length, 0); }
function missingPhotoSlots() { return activeSlots().filter((i) => slotPhotos[i].length === 0); }
function remainingPhotoPlaces(slot) { return Math.max(0, 5 - selectedPhotoCount() - missingPhotoSlots().filter((i) => i !== slot).length); }

function updateSummary() {
  const n = chosenSlots().reduce((a, [s, e], i) => a + ($('#use' + i).checked ? dur(s, e) : 0), 0);
  const ot = $('#use4').checked ? Math.max(0, dur($('#otstart').value, $('#otend').value) || 0) : 0;
  const rate = ratesForForm();
  const selected = !!$('#fw').value;
  const w = worker($('#fw').value);

  $('#liveSummary').innerHTML =
    '<div class="calc-line"><span>Worker</span><strong class="summary-worker">' + (selected ? workerAvatar(w, 'small') : '') + esc(w.name) + '</strong></div>'
    + '<div class="calc-line"><span>Hourly rate</span><strong>' + money(rate.rate) + '</strong></div>'
    + '<div class="calc-line"><span>OT rate</span><strong>' + money(rate.ot) + '</strong></div>'
    + '<hr style="border:0;border-top:1px solid var(--line)">'
    + '<div class="calc-line"><span>Regular hours</span><strong>' + hours(n) + '</strong></div>'
    + '<div class="calc-line"><span>OT hours</span><strong>' + hours(ot) + '</strong></div>'
    + '<div class="calc-line"><span>Regular wages</span><strong>' + money(round(n * rate.rate)) + '</strong></div>'
    + '<div class="calc-line"><span>Overtime wages</span><strong>' + money(round(ot * rate.ot)) + '</strong></div>'
    + '<div class="calc-line total"><span>Total wages</span><strong>' + money(round(n * rate.rate) + round(ot * rate.ot)) + '</strong></div>';

  updateEvidenceState();

  $('#workform button[type="submit"]').disabled =
    !selected || !(n + ot > 0) || selectedPhotoCount() > 5 || pendingUploads > 0 || missingPhotoSlots().length > 0;
}

function updateEvidenceState() {
  const active = activeSlots();
  const missing = missingPhotoSlots();

  for (let i = 0; i < 5; i++) {
    const state = $('#evidenceState' + i);
    if (!state) continue;
    const count = slotPhotos[i].length;
    const needed = active.includes(i) && !count;
    state.textContent = needed ? 'Photo required — attach at least one image.' : count ? count + ' photo(s) attached' : '';
    state.classList.toggle('evidence-missing', needed);
    state.classList.toggle('evidence-complete', active.includes(i) && count > 0);
    $('#upload' + i).setAttribute('aria-invalid', String(needed));
  }

  $('#photoCount').textContent = selectedPhotoCount() + ' / 5 activity photos attached'
    + (photos.length ? ' · ' + photos.length + ' historical photo(s) retained' : '')
    + (pendingUploads ? ' · preparing photos…' : '');

  const summary = $('#evidenceSummary');
  summary.textContent = missing.length
    ? missing.length + ' selected slot(s) still need photo evidence.'
    : active.length ? 'All selected slots have photo evidence.' : 'Select a worked slot to add photo evidence.';
  summary.classList.toggle('evidence-missing', missing.length > 0);
  summary.classList.toggle('evidence-complete', active.length > 0 && missing.length === 0);
}

function previewPhotos(items, slot) {
  return items.map((p, i) =>
    '<div class="photo-thumb"><img src="' + esc(p.data) + '" alt="' + esc(p.name) + '">'
    + '<button type="button" aria-label="Remove photo ' + esc(p.name) + '" onclick="removePhoto(' + slot + ',' + i + ')">×</button></div>'
  ).join('');
}

function renderPhotos() {
  for (let i = 0; i < 5; i++) {
    const el = $('#slotPhotos' + i);
    if (el) el.innerHTML = previewPhotos(slotPhotos[i], i);
  }
  const legacy = $('#legacyPhotos');
  if (legacy) legacy.innerHTML = previewPhotos(photos, -1) || '<p class="muted">No historical photos kept. Save to confirm removal.</p>';
}

function removePhoto(slot, index) {
  (slot === -1 ? photos : slotPhotos[slot]).splice(index, 1);
  renderPhotos();
  updateSummary();
}

async function addPhotos(e, slot) {
  const input = e.target;
  const epoch = uploadEpoch;
  const dest = slotPhotos[slot];
  const files = [...input.files];
  const remaining = remainingPhotoPlaces(slot);

  if (pendingUploads) { input.value = ''; toast('Please wait for the current photos to finish preparing.'); return; }
  if (!$('#use' + slot)?.checked || !remaining) { input.value = ''; toast('Select the activity first, or remove extra photos to leave one place for every selected slot.'); return; }
  if (files.length > remaining) toast('Only ' + remaining + ' more photo(s) can be attached here. Keep one place for each selected activity.');

  pendingUploads++;
  updateSummary();
  try {
    for (const file of files.slice(0, remaining)) {
      if (!file.type.startsWith('image/')) { toast('Only image files are supported.'); continue; }
      try {
        const data = await compress(file);
        if (epoch !== uploadEpoch || screen !== 'form') return;
        dest.push({ name: file.name.slice(0, 180), data });
      } catch {
        toast('One image could not be loaded.');
      }
    }
  } finally {
    input.value = '';
    if (epoch === uploadEpoch && screen === 'form') {
      pendingUploads = Math.max(0, pendingUploads - 1);
      renderPhotos();
      updateSummary();
    }
  }
}

function compress(file) {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onerror = reject;
    reader.onload = () => {
      const img = new Image();
      img.onerror = reject;
      img.onload = () => {
        const scale = Math.min(1, 1000 / Math.max(img.width, img.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(img.width * scale);
        canvas.height = Math.round(img.height * scale);
        canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
        resolve(canvas.toDataURL('image/jpeg', 0.65));
      };
      img.src = reader.result;
    };
    reader.readAsDataURL(file);
  });
}

async function saveReport(e) {
  e.preventDefault();
  if (pendingUploads) { toast('Wait for the photos to finish preparing.'); return; }
  if (selectedPhotoCount() > 5) { toast('Keep the total to 5 activity photos per report.'); return; }
  if (missingPhotoSlots().length) {
    toast('Attach at least one photo to every selected slot, including overtime.');
    $('#upload' + missingPhotoSlots()[0]).focus();
    return;
  }

  const project = $('#fp').value;
  const wid = $('#fw').value;
  const date = $('#fd').value;
  const pic = $('#pic').value.trim();

  if (!project || !wid) { toast('Select a project and an assigned worker.'); return; }
  if (!editId && worker(wid).project !== project) { toast('Worker is not assigned to this project.'); return; }
  if (!pic) { toast('Enter the supervisor or PIC.'); return; }

  const tasks = [];
  for (let i = 0; i < 5; i++) {
    if (!$('#use' + i).checked) continue;
    const isOt = i === 4;
    const start = isOt ? $('#otstart').value : chosenSlots()[i][0];
    const end = isOt ? $('#otend').value : chosenSlots()[i][1];
    if (!start || !end || !(dur(start, end) > 0) || (isOt && minute(start) < 17 * 60)) {
      toast('Overtime must start at or after 17:00 and end later on the same day.');
      return;
    }
    const category = $('#cat' + i).value;
    if (!category) { toast('Select the main work category for ' + start + ' – ' + end + '.'); $('#cat' + i).focus(); return; }
    const detail = $('#detail' + i).value.trim();
    if (!detail) { toast('Enter the work description for ' + start + ' – ' + end + '.'); $('#detail' + i).focus(); return; }
    tasks.push({ start, end, category, detail, remarks: $('#remarks' + i).value.trim(), ot: isOt, photos: [...slotPhotos[i]] });
  }

  if (!tasks.length) { toast('No worked slots selected. Skip the date if no work was done.'); return; }
  if (db.reports.some((r) => r.id !== editId && r.worker === wid && r.date === date)) {
    toast('A daily report already exists for this worker and date. Edit the existing report.');
    return;
  }

  const rate = ratesForForm();
  const payload = { id: editId || 'R' + uid().slice(0, 8).toUpperCase(), worker: wid, project, date, pic, rate: rate.rate, otRate: rate.ot, tasks, photos: [...photos] };
  const submitBtn = e.submitter || $('#workform button[type=submit]');
  submitBtn.disabled = true;

  try {
    const saved = await api(editId ? 'reports/' + encodeURIComponent(editId) : 'reports', editId ? 'PUT' : 'POST', payload);
    filters.month = date.slice(0, 7);
    filters.project = project;
    filters.worker = '';
    rf = { date, category: '', worker: wid, project, search: '' };
    await go('reports');
    toast('Work report saved. Activity and wage summaries updated.');
    viewReport(saved.id);
  } catch (error) {
    toast(error.message);
    submitBtn.disabled = false;
  }
}
