'use strict';

// ============================================================================
// Workers Directory, Worker Profile Picture Editor & Projects
// ============================================================================

function directoryProjectSelect() {
  const countLabel = (n) => n + ' ' + (n === 1 ? 'worker' : 'workers');
  const projectOptions = db.projects.map((p) => {
    const count = db.workers.filter((w) => w.project === p).length;
    return '<option value="' + esc(p) + '" ' + (p === directoryProject ? 'selected' : '') + '>'
      + esc(p) + ' (' + countLabel(count) + ')</option>';
  }).join('');

  return '<select id="directoryProject">'
    + '<option value="">All projects (' + countLabel(db.workers.length) + ')</option>'
    + (projectOptions ? '<optgroup label="Projects">' + projectOptions + '</optgroup>' : '')
    + '<optgroup label="Manage"><option value="' + ADD_PROJECT_OPTION + '">+ Add project…</option></optgroup>'
    + '</select>';
}

function workers() {
  const shown = db.workers.filter((w) => !directoryProject || w.project === directoryProject);
  const rows = shown.length
    ? shown.map((w) =>
        '<tr>'
        + '<td>' + workerCell(w, true) + '</td>'
        + '<td>' + esc(w.project) + '</td>'
        + '<td class="num">' + money(w.rate) + '/h</td>'
        + '<td class="num">' + money(w.ot) + '/h</td>'
        + '<td><button class="iconbtn" aria-label="Edit ' + esc(w.name) + '" onclick="workerForm(\'' + w.id + '\')">' + icon('edit') + '</button></td>'
        + '</tr>'
      ).join('')
    : '<tr><td colspan="5" class="empty">No workers assigned to this project yet.</td></tr>';

  $('#content').innerHTML =
    head('Workers & rates', 'Manage worker details, projects and standard hourly wage rates.', btn('Add worker', 'plus', 'workerForm()', true))
    + '<div class="filterbar">' + field('Project', directoryProjectSelect()) + '</div>'
    + panel(
      'Worker directory',
      shown.length + ' registered ' + (shown.length === 1 ? 'worker' : 'workers') + ' · click a profile picture to change it',
      '<div class="tablewrap"><table><thead><tr>'
      + '<th>Worker</th><th>Assigned project</th><th class="num">Regular rate</th><th class="num">Overtime rate</th><th>Action</th>'
      + '</tr></thead><tbody>' + rows + '</tbody></table></div>'
    )
    + '<div class="info">Changing a worker’s project or rates affects new daily reports only. Previously saved reports retain their original project and rates.</div>';

  $('#directoryProject').onchange = (e) => {
    if (e.target.value === ADD_PROJECT_OPTION) {
      e.target.value = directoryProject;
      addProject((name) => { directoryProject = name; });
      return;
    }
    directoryProject = e.target.value;
    render();
  };

  document.querySelectorAll('[data-worker-photo]').forEach((button) => {
    button.onclick = () => workerPhotoForm(button.dataset.workerPhoto);
  });
}

function workerPhotoFields(w) {
  return '<div class="worker-photo-editor">'
    + '<div id="workerPhotoPreview">' + workerAvatar(w || { name: 'New worker' }, 'large') + '</div>'
    + '<div class="worker-photo-controls">'
    + '<label for="workerPhotoInput">Profile picture <span class="hint">(optional)</span></label>'
    + '<input id="workerPhotoInput" type="file" accept="image/jpeg,image/png,image/webp">'
    + '<p id="workerPhotoStatus" class="hint" role="status">JPEG, PNG or WebP · up to 10 MB before compression.</p>'
    + '<div class="worker-photo-actions">'
    + '<button type="button" id="workerRemovePhoto" class="btn" ' + (w?.profilePhoto ? '' : 'hidden') + '>Remove photo</button>'
    + '<button type="button" id="workerRestorePhoto" class="btn" hidden>Restore previous photo</button>'
    + '</div></div></div>';
}

function mountWorkerPhotoEditor(w, formSelector, getName, requireChange = false) {
  const formElement = $(formSelector);
  const fileInput = $('#workerPhotoInput');
  const submitButton = $(formSelector + ' button[type=submit]');

  let pendingPhoto = false;
  let newPhoto = null;
  let removePhotoFlag = false;
  let photoSaved = false;

  const hasPicture = () => !!(newPhoto || (!removePhotoFlag && w?.profilePhoto));
  const stillOpen = () => $(formSelector) === formElement && $('#dialog').open;

  function updatePicture() {
    const photo = newPhoto || (!removePhotoFlag ? w?.profilePhoto : null);
    $('#workerPhotoPreview').innerHTML = workerAvatar({ name: getName(), profilePhoto: photo }, 'large');
    $('#workerPhotoStatus').textContent = pendingPhoto
      ? 'Preparing photo…'
      : newPhoto ? 'New profile picture selected.'
      : removePhotoFlag ? 'Photo will be removed when you save.'
      : w?.profilePhoto ? 'Current profile picture. Select an image to replace it.'
      : 'JPEG, PNG or WebP · up to 10 MB before compression.';

    $('#workerRemovePhoto').hidden = !hasPicture() || pendingPhoto || photoSaved;
    $('#workerRestorePhoto').hidden = !(w?.profilePhoto && (newPhoto || removePhotoFlag)) || pendingPhoto || photoSaved;
    fileInput.disabled = pendingPhoto || photoSaved;
    submitButton.disabled = pendingPhoto || photoSaved || (requireChange && !newPhoto && !removePhotoFlag);
  }

  fileInput.onchange = async (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 10000000) {
      fileInput.value = '';
      toast('Choose a JPEG, PNG or WebP image up to 10 MB.');
      return;
    }

    pendingPhoto = true;
    updatePicture();
    try {
      const data = await compress(file);
      if (stillOpen()) { newPhoto = data; removePhotoFlag = false; }
    } catch {
      if (stillOpen()) toast('This image could not be opened. Try another picture.');
    } finally {
      if (stillOpen()) { pendingPhoto = false; fileInput.value = ''; updatePicture(); }
    }
  };

  $('#workerRemovePhoto').onclick = () => { newPhoto = null; removePhotoFlag = !!w?.profilePhoto; updatePicture(); };
  $('#workerRestorePhoto').onclick = () => { newPhoto = null; removePhotoFlag = false; updatePicture(); };
  updatePicture();

  return {
    formElement,
    stillOpen,
    updatePicture,
    busy: () => pendingPhoto || photoSaved,
    changes: () => (newPhoto ? { profilePhoto: newPhoto } : removePhotoFlag ? { removePhoto: true } : {}),
    setSaving: (value) => { photoSaved = value; updatePicture(); },
  };
}

function workerPhotoForm(id) {
  if (!isAdmin) return;
  const w = db.workers.find((x) => x.id === id);
  if (!w) return;

  dialog(
    'Change profile picture',
    '<form id="workerphotoform">'
    + '<div class="photo-dialog-worker"><strong>' + esc(w.name) + '</strong><span class="sub">' + esc(w.id) + ' · ' + esc(w.project) + '</span></div>'
    + workerPhotoFields(w)
    + '<div class="dialog-actions"><button type="button" class="btn" onclick="closeDialog()">Cancel</button>'
    + '<button type="submit" class="btn primary">Save photo</button></div></form>'
  );

  const editor = mountWorkerPhotoEditor(w, '#workerphotoform', () => w.name, true);
  editor.formElement.onsubmit = async (e) => {
    e.preventDefault();
    if (editor.busy()) return;
    const payload = editor.changes();
    if (!Object.keys(payload).length) return;

    editor.setSaving(true);
    try {
      await api('workers/' + encodeURIComponent(w.id) + '/photo', 'PUT', payload);
      if (editor.stillOpen()) closeDialog();
      render();
      toast(payload.removePhoto ? 'Profile picture removed.' : 'Profile picture updated.');
    } catch (error) {
      if (editor.stillOpen()) editor.setSaving(false);
      toast(error.message);
    }
  };
}

function workerForm(id) {
  const w = db.workers.find((x) => x.id === id);
  const nextId = w?.id || 'W' + String(db.workers.length + 1).padStart(3, '0');

  dialog(
    w ? 'Edit worker' : 'Register worker',
    '<form id="workerform">' + workerPhotoFields(w) + '<div class="form-grid">'
    + field('Worker ID', '<input id="wid" required ' + (w ? 'readonly' : '') + ' value="' + esc(nextId) + '">')
    + field('Full name', '<input id="wn" required value="' + esc(w?.name || '') + '">')
    + field('Designation', '<input id="wr" required value="' + esc(w?.role || 'General worker') + '">')
    + field('Project', select('wp', db.projects, w?.project || directoryProject || '', 'Select assigned project'))
    + field('Regular rate (RM / hour)', '<input id="wRate" type="number" min="0" step=".01" required value="' + esc(w?.rate ?? 10) + '">')
    + field('OT rate (RM / hour)', '<input id="wOt" type="number" min="0" step=".01" required value="' + esc(w?.ot ?? 15) + '">')
    + '</div><div class="dialog-actions"><button type="button" class="btn" onclick="closeDialog()">Cancel</button>'
    + '<button class="btn primary" type="submit">Save worker</button></div></form>'
  );

  $('#wp').required = true;
  const photoEditor = mountWorkerPhotoEditor(w, '#workerform', () => $('#wn').value.trim() || 'New worker');
  $('#wn').oninput = photoEditor.updatePicture;

  photoEditor.formElement.onsubmit = async (e) => {
    e.preventDefault();
    if (photoEditor.busy()) return;

    const workerId = $('#wid').value.trim();
    if (!/^[A-Za-z0-9_-]+$/.test(workerId)) { toast('Worker ID can contain letters, numbers, underscores or hyphens only.'); return; }
    if (!w && db.workers.some((x) => x.id === workerId)) { toast('Worker ID must be unique.'); return; }

    const entry = {
      id: workerId,
      name: $('#wn').value.trim(),
      role: $('#wr').value.trim(),
      project: $('#wp').value,
      rate: +$('#wRate').value,
      ot: +$('#wOt').value,
      ...photoEditor.changes(),
    };

    if (!entry.name || !entry.role || !entry.project) { toast('Enter a worker name, designation and assigned project.'); return; }

    photoEditor.setSaving(true);
    try {
      await api(w ? 'workers/' + encodeURIComponent(workerId) : 'workers', w ? 'PUT' : 'POST', entry);
      if (photoEditor.stillOpen()) closeDialog();
      render();
      toast('Worker details saved.');
    } catch (error) {
      if (photoEditor.stillOpen()) photoEditor.setSaving(false);
      toast(error.message);
    }
  };
}

function addProject(onAdded = null) {
  dialog(
    'Add project',
    '<form id="projectform">'
    + field('Project name', '<input id="newproject" required placeholder="Project name">')
    + '<div class="dialog-actions"><button type="button" class="btn" onclick="closeDialog()">Cancel</button>'
    + '<button type="submit" class="btn primary">Save project</button></div></form>'
  );

  $('#newproject').focus?.();
  let saving = false;

  $('#projectform').onsubmit = async (e) => {
    e.preventDefault();
    if (saving) return;

    const name = $('#newproject').value.trim();
    if (!name || name === ADD_PROJECT_OPTION || db.projects.some((p) => p.toLowerCase() === name.toLowerCase())) {
      toast('Enter a unique project name.');
      return;
    }

    const submitBtn = $('#projectform button[type=submit]');
    saving = true;
    if (submitBtn) submitBtn.disabled = true;

    try {
      await api('projects', 'POST', { name });
      onAdded?.(name);
      closeDialog();
      render();
      toast('Project added.');
    } catch (error) {
      saving = false;
      if (submitBtn) submitBtn.disabled = false;
      toast(error.message);
    }
  };
}
