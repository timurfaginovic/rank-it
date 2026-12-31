const adminSections = {
  challenges: { title: 'Challenges', singular: 'challenge', columns: ['challenge_date', 'title', 'status'] },
  'challenge-items': { title: 'Challenge items', singular: 'challenge item', columns: ['challenge_id', 'item_text', 'correct_position'] },
  users: { title: 'Users', singular: 'user', columns: ['name', 'email', 'role'] },
  attempts: { title: 'Attempts', singular: 'attempt', columns: ['user_id', 'challenge_id', 'score', 'completed_at'] },
  'attempt-items': { title: 'Attempt items', singular: 'attempt item', columns: ['attempt_id', 'challenge_item_id', 'selected_position'] },
  ai: { title: 'Population drafts' }
};
const adminLabels = {
  challenge_date: 'Date', title: 'Title', status: 'Status', challenge_id: 'Challenge ID',
  item_text: 'Item', correct_position: 'Correct position', name: 'Name', email: 'Email',
  role: 'Role', user_id: 'User ID', score: 'Score', completed_at: 'Completed at',
  attempt_id: 'Attempt ID', challenge_item_id: 'Challenge item ID', selected_position: 'Selected position'
};
const challengeStatuses = ['Draft', 'Pending', 'Published'];
let adminEntity = 'challenges';
let adminRows = [];
let challengeFilter = 'All';
let attemptEditorItems = [];

async function loadAdmin(entity, version) {
  const rows = entity === 'ai' ? [] : await AdminService.list(entity);
  if (version !== routeVersion) return;
  adminEntity = entity;
  adminRows = rows;
  renderAdmin();
}

function renderAdmin() {
  const section = adminSections[adminEntity];
  document.querySelector('#admin-section').value = adminEntity;
  document.querySelectorAll('[data-admin]').forEach(link => {
    if (link.dataset.admin === adminEntity) link.setAttribute('aria-current', 'page');
    else link.removeAttribute('aria-current');
  });

  const container = document.querySelector('#admin-content');
  const newButton = adminEntity === 'ai' ? '' : `<button type="button" class="button button-purple button-small" data-action="new-record">+ New ${section.singular}</button>`;
  container.innerHTML = '<div class="section-heading admin-heading"><div>'
    + '<span class="eyebrow violet-text">ADMIN WORKSPACE</span>'
    + `<h1>${section.title}<span class="violet-text">.</span></h1></div>${newButton}</div>`;

  if (adminEntity === 'ai') {
    const year = new Date().getUTCFullYear();
    container.insertAdjacentHTML('beforeend',
      '<form id="population-form" class="panel ai-panel"><span class="ai-symbol" aria-hidden="true">✧</span>'
      + '<h2>Draft a population challenge</h2>'
      + '<p>Get population figures for five countries from the World Bank, then review and save the ranking as a draft.</p>'
      + '<label for="population-year">Population year</label>'
      + `<input type="number" name="year" id="population-year" min="1960" max="${year}" step="1" value="${year - 3}" required>`
      + '<button type="submit" class="button button-purple">Get population draft</button>'
      + '<p class="form-message" role="status"></p>'
      + '<a class="table-button" href="#/admin">Create a challenge manually</a></form>'
    );
    return;
  }

  if (adminEntity === 'challenges') {
    const filters = ['All', ...challengeStatuses].map(status => `<button type="button" data-filter="${status}" aria-pressed="${challengeFilter === status}">${status}</button>`).join('');
    container.insertAdjacentHTML('beforeend', `<div class="filter-tabs" aria-label="Challenge status filter">${filters}</div>`);
  }

  const visibleRows = adminRows.filter(row => adminEntity !== 'challenges' || challengeFilter === 'All' || row.status === challengeFilter);
  const headings = section.columns.map(column => `<th scope="col">${adminLabels[column]}</th>`).join('');
  const rows = visibleRows.map(row => {
    const id = Number(row.id);
    const cells = section.columns.map(column => {
      const className = ['name', 'title', 'item_text'].includes(column) ? 'record-title' : '';
      return `<td class="${className}" data-label="${adminLabels[column]}">${adminCell(row, column)}</td>`;
    }).join('');
    const editLabel = adminEntity === 'challenges' && row.status === 'Pending' ? 'Review' : 'Edit';
    return `<tr><td class="muted record-id" data-label="ID">#${id}</td>${cells}`
      + '<td class="record-actions" data-label="Actions"><div class="row-actions">'
      + `<button type="button" class="table-button" data-action="edit-record" data-id="${id}">${editLabel}</button>`
      + `<button type="button" class="table-button delete-button" data-action="delete-record" data-id="${id}">Delete</button>`
      + '</div></td></tr>';
  }).join('');
  const empty = `<tr><td colspan="${section.columns.length + 2}" class="empty-table">No matching records.</td></tr>`;
  container.insertAdjacentHTML('beforeend',
    '<div class="panel table-scroll admin-table"><table><thead><tr><th scope="col">ID</th>'
    + `${headings}<th scope="col">Actions</th></tr></thead><tbody>${rows || empty}</tbody></table></div>`
  );

  const notes = {
    challenges: 'Open a challenge to review its items and publication status.',
    'challenge-items': 'Individual items can be edited on Draft or Pending challenges without attempts.',
    attempts: 'The server calculates the score. Create an incomplete attempt to manage its answers one by one.',
    'attempt-items': 'Individual answers can be managed until the attempt has five answers.'
  };
  if (notes[adminEntity]) container.insertAdjacentHTML('beforeend', `<p class="table-note">${notes[adminEntity]}</p>`);
  if (adminEntity === 'challenges') {
    container.insertAdjacentHTML('beforeend',
      '<a class="ai-callout" href="#/admin/ai"><span>✧</span><div>'
      + '<strong>Draft from World Bank data</strong><p>Build a ranking from five population figures.</p>'
      + '</div><span>↗</span></a>'
    );
  }
}

function adminCell(row, column) {
  if (column === 'completed_at' && Number(row.answer_count) < 5) return 'Incomplete';
  if (column === 'score' && Number(row.answer_count) < 5) return '—';
  if (column === 'status' && challengeStatuses.includes(row.status)) {
    return `<span class="status-badge status-${row.status.toLowerCase()}">${row.status}</span>`;
  }
  return escapeHtml(row[column]);
}

function adminInput(name, label, type, value = '', attributes = 'required') {
  return `<div class="form-field"><label for="field-${name}">${label}</label><input id="field-${name}" name="${name}" type="${type}" value="${escapeHtml(value)}" ${attributes}></div>`;
}

function adminSelect(name, label, options, value = '', placeholder = '') {
  const firstOption = placeholder ? `<option value="">${escapeHtml(placeholder)}</option>` : '';
  const entries = options.map(option => `<option value="${escapeHtml(option.value)}" ${String(option.value) === String(value) ? 'selected' : ''}>${escapeHtml(option.label)}</option>`).join('');
  return `<div class="form-field"><label for="field-${name}">${label}</label><select id="field-${name}" name="${name}" required>${firstOption}${entries}</select></div>`;
}

function textOptions(values) {
  return values.map(value => ({ value, label: value }));
}

function renderItemFields(items) {
  const list = document.querySelector('#editor-items');
  list.innerHTML = items.map((value, index) =>
    `<div class="editor-item"><span class="mini-position">${index + 1}</span>`
    + `<label class="sr-only" for="editor-item-${index}">Item at correct position ${index + 1}</label>`
    + `<input id="editor-item-${index}" name="item" value="${escapeHtml(value)}" maxlength="100">`
    + `<button type="button" class="icon-button" data-action="editor-up" data-index="${index}"`
    + ` aria-label="Move item ${index + 1} up" ${index === 0 ? 'disabled' : ''}>↑</button>`
    + `<button type="button" class="icon-button delete-button" data-action="remove-item" data-index="${index}"`
    + ` aria-label="Remove item ${index + 1}">×</button></div>`
  ).join('');
  list.closest('form').querySelector('[data-action="add-item"]').disabled = items.length >= 5;
}

function openChallengeEditor(row = {}, items = []) {
  const fields =
    adminInput('title', 'Challenge title', 'text', row.title, 'required maxlength="200"')
    + adminInput('description', 'Instructions', 'text', row.description, 'required maxlength="2000"')
    + adminInput('challenge_date', 'Challenge date (UTC)', 'date', row.challenge_date ?? new Date().toISOString().slice(0, 10), 'required min="1000-01-01" max="9999-12-31"')
    + adminSelect('status', 'Status', textOptions(challengeStatuses), row.status ?? 'Draft');
  const extra = '<div class="section-subheading"><h3>Challenge items</h3><span class="muted">Correct order: 1 → 5</span></div>'
    + '<p class="form-hint">Save an empty Draft, or enter five different items. '
    + 'An empty list on an existing challenge leaves its items in place.</p><div id="editor-items"></div>'
    + '<button type="button" class="table-button" data-action="add-item">+ Add item</button>';
  recordDialog('challenges', row.id, fields, extra);
  document.querySelector('#record-form').dataset.originalItems = JSON.stringify(items);
  renderItemFields(items);
}

function recordDialog(entity, id, fields, extra = '') {
  const singular = adminSections[entity].singular;
  const publishButton = entity === 'challenges' ? '<button type="button" class="button button-gold button-small" data-action="approve-challenge">Approve &amp; publish</button>' : '';
  openDialog(
    `<form id="record-form" data-entity="${entity}" data-id="${id ? Number(id) : ''}">`
    + '<div class="dialog-heading"><div><span class="eyebrow violet-text">RECORD EDITOR</span>'
    + `<h2 id="dialog-title">${id ? 'Edit' : 'New'} ${singular}</h2></div>`
    + '<button type="button" class="icon-button" data-action="close-dialog" aria-label="Close dialog">×</button></div>'
    + `<div class="form-grid">${fields}</div>${extra}<p class="form-message" role="status"></p>`
    + '<div class="dialog-actions"><button type="button" class="button button-outline button-small" data-action="close-dialog">Cancel</button>'
    + `${publishButton}<button type="submit" class="button button-purple button-small">Save changes</button></div></form>`
  );
}

async function openAdminEditor(id, version, entity) {
  const row = id ? await AdminService.get(entity, id) : {};
  if (version !== routeVersion) return;

  if (entity === 'challenges') {
    let items = [];
    if (id) {
      const allItems = await AdminService.list('challenge-items');
      items = allItems.filter(item => Number(item.challenge_id) === id);
      items.sort((a, b) => Number(a.correct_position) - Number(b.correct_position));
      items = items.map(item => item.item_text);
    }
    if (version === routeVersion) openChallengeEditor(row, items.length ? items : ['', '', '', '', '']);
    return;
  }
  if (entity === 'attempts') {
    await openAttemptEditor(row, version);
    return;
  }

  let fields;
  if (entity === 'users') {
    const passwordRules = `${id ? '' : 'required '}autocomplete="new-password"`;
    fields = adminInput('name', 'Name', 'text', row.name, 'required maxlength="100"')
      + adminInput('email', 'Email', 'email', row.email, 'required maxlength="254" pattern=".+@.+\\..+" title="Enter an address like you@example.com"')
      + adminSelect('role', 'Role', textOptions(['user', 'admin']), row.role ?? 'user')
      + adminInput('password', id ? 'New password (optional)' : 'Password', 'password', '', passwordRules);
  } else if (entity === 'challenge-items') {
    fields = adminInput('challenge_id', 'Challenge ID', 'number', row.challenge_id, id ? 'readonly' : `min="1" max="${MAX_RECORD_ID}" step="1" required`)
      + adminInput('item_text', 'Item text', 'text', row.item_text, 'required maxlength="100"')
      + adminInput('correct_position', 'Correct position', 'number', row.correct_position, 'min="1" max="5" required');
  } else {
    const idRules = `min="1" max="${MAX_RECORD_ID}" step="1" required`;
    fields = adminInput('attempt_id', 'Attempt ID', 'number', row.attempt_id, id ? 'readonly' : idRules)
      + adminInput('challenge_item_id', 'Challenge item ID', 'number', row.challenge_item_id, idRules)
      + adminInput('selected_position', 'Selected position', 'number', row.selected_position, 'min="1" max="5" required');
  }
  recordDialog(entity, id, fields);
}

async function openAttemptEditor(row, version) {
  const editing = Boolean(row.id);
  const [items, answers, users, challenges] = await Promise.all([
    AdminService.list('challenge-items'),
    editing ? AdminService.list('attempt-items') : [],
    editing ? [] : AdminService.list('users'),
    editing ? [] : AdminService.list('challenges')
  ]);
  if (version !== routeVersion) return;
  attemptEditorItems = items;

  let fields;
  if (editing) {
    fields = adminInput('user_id', 'User ID', 'number', row.user_id, 'readonly')
      + adminInput('challenge_id', 'Challenge ID', 'number', row.challenge_id, 'readonly');
  } else {
    const players = users.map(user => ({ value: user.id, label: '#' + user.id + ' ' + user.name }));
    const choices = challenges.map(entry => ({ value: entry.id, label: '#' + entry.id + ' ' + entry.title + ' (' + entry.status + ')' }));
    fields = adminSelect('user_id', 'Player', players, '', 'Choose a player')
      + adminSelect('challenge_id', 'Challenge', choices, '', 'Choose a challenge')
      + adminSelect('attempt_mode', 'Create as', [{ value: 'complete', label: 'Complete ranking' }, { value: 'draft', label: 'Incomplete attempt' }]);
  }

  recordDialog('attempts', row.id, fields, '<div id="attempt-ranking" class="form-grid"></div>');
  const currentRanking = answers.filter(answer => Number(answer.attempt_id) === Number(row.id));
  const selectedItems = [];
  currentRanking.forEach(answer => { selectedItems[Number(answer.selected_position) - 1] = answer.challenge_item_id; });
  renderAttemptRanking(selectedItems);
}

function renderAttemptRanking(selectedItems = []) {
  const form = document.querySelector('#record-form');
  const container = document.querySelector('#attempt-ranking');
  const challengeId = Number(form.elements.challenge_id.value);
  const incomplete = form.elements.attempt_mode?.value === 'draft';
  if (incomplete || !challengeId) {
    container.innerHTML = '';
    return;
  }

  const choices = attemptEditorItems
    .filter(item => Number(item.challenge_id) === challengeId)
    .map(item => ({ value: item.id, label: item.item_text }));
  container.innerHTML = Array.from({ length: 5 }, (unused, index) =>
    adminSelect('ranking_' + index, 'Position ' + (index + 1), choices, selectedItems[index] ?? '', 'Choose a ranking item')
  ).join('');
}

function makeAdminPayload(entity, id, data, originalItems) {
  if (entity === 'challenges') {
    const record = {
      title: requiredText(data.get('title'), 'a challenge title', 200),
      description: requiredText(data.get('description'), 'ranking instructions', 2000),
      challenge_date: data.get('challenge_date'),
      status: data.get('status')
    };
    const items = data.getAll('item').map(item => item.trim());
    if (items.some(Boolean) && (!id || JSON.stringify(items) !== originalItems)) {
      if (items.length !== 5 || items.some(item => !item)) throw new Error('Add five item names, or leave all item fields empty.');
      record.items = items.map(item => requiredText(item, 'each item name', 100));
      if (new Set(items.map(item => item.toLowerCase())).size !== 5) throw new Error('Use five different item names.');
    }
    if (record.status === 'Published' && !record.items) {
      const savedItems = id ? JSON.parse(originalItems) : [];
      if (savedItems.length !== 5 || savedItems.some(item => !item.trim())) {
        throw new Error('Add five different items before publishing.');
      }
    }
    return record;
  }
  if (entity === 'users') {
    const record = { name: requiredText(data.get('name'), 'a name', 100), email: data.get('email').trim(), role: data.get('role') };
    const password = data.get('password');
    if (password) {
      validatePassword(password, true);
      record.password = password;
    }
    return record;
  }
  if (entity === 'attempts') {
    const record = {};
    if (!id) {
      record.user_id = Number(data.get('user_id'));
      record.challenge_id = Number(data.get('challenge_id'));
      if (data.get('attempt_mode') === 'draft') {
        record.draft = true;
        return record;
      }
    }
    record.ranking = Array.from({ length: 5 }, (unused, index) => Number(data.get('ranking_' + index)));
    const challengeId = Number(data.get('challenge_id'));
    const available = attemptEditorItems.filter(item => Number(item.challenge_id) === challengeId).map(item => Number(item.id));
    if (new Set(record.ranking).size !== 5 || record.ranking.some(itemId => !available.includes(itemId))) {
      throw new Error('Choose each of the five challenge items once.');
    }
    return record;
  }
  if (entity === 'challenge-items') {
    const record = { item_text: requiredText(data.get('item_text'), 'item text', 100), correct_position: Number(data.get('correct_position')) };
    if (!id) record.challenge_id = Number(data.get('challenge_id'));
    return record;
  }
  const record = { challenge_item_id: Number(data.get('challenge_item_id')), selected_position: Number(data.get('selected_position')) };
  if (!id) record.attempt_id = Number(data.get('attempt_id'));
  return record;
}

function saveAdminRecord(form) {
  const version = routeVersion;
  const entity = form.dataset.entity;
  const id = Number(form.dataset.id);
  return submitForm(form, async data => {
    const payload = makeAdminPayload(entity, id, data, form.dataset.originalItems);
    await AdminService.save(entity, id, payload);
    if (version !== routeVersion) return;
    dialog.close();
    showToast(id ? 'Changes saved.' : 'Record created.');
    if (adminEntity === 'ai' && entity === 'challenges') {
      challengeFilter = 'All';
      location.hash = '#/admin';
    } else {
      await loadAdmin(adminEntity, version).catch(error => showToast(error.message));
    }
  });
}

function loadPopulationDraft(form) {
  const version = routeVersion;
  return submitForm(form, async data => {
    const year = Number(data.get('year'));
    const currentYear = new Date().getUTCFullYear();
    if (!Number.isInteger(year) || year < 1960 || year > currentYear) {
      throw new Error(`Enter a whole year from 1960 to ${currentYear}.`);
    }
    try {
      const draft = await AdminService.populationDraft(year);
      if (version === routeVersion) {
        openChallengeEditor(draft, draft.items.map(item => item.item_text));
      }
    } catch (error) {
      if (error.status === 502 || error.status === 503) {
        throw new Error('World Bank data is unavailable for that year. Try another year or create a challenge manually.');
      }
      throw error;
    }
  });
}

async function deleteAdminRecord(button) {
  const entity = adminEntity;
  const id = Number(button.dataset.id);
  const version = routeVersion;
  button.disabled = true;
  const message = dialogContent.querySelector('.form-message');
  message.textContent = '';
  try {
    await AdminService.delete(entity, id);
    if (version !== routeVersion) return;
    dialog.close();
    showToast('Record deleted.');
    await loadAdmin(entity, version).catch(error => showToast(error.message));
  } catch (error) {
    if (version === routeVersion && error.status !== 401) message.textContent = error.message;
  } finally {
    button.disabled = false;
  }
}

async function handleAdminClick(button) {
  if (!document.querySelector('#admin-content')) return;
  if (button.dataset.filter) {
    challengeFilter = button.dataset.filter;
    renderAdmin();
    document.querySelector(`[data-filter="${challengeFilter}"]`)?.focus();
  }

  const action = button.dataset.action;
  const id = Number(button.dataset.id);
  if (action === 'new-record' || action === 'edit-record') {
    button.disabled = true;
    const version = routeVersion;
    try {
      await openAdminEditor(id, version, adminEntity);
    } catch (error) {
      if (version === routeVersion && error.status !== 401) showToast(error.message);
    } finally {
      button.disabled = false;
    }
  }
  if (action === 'approve-challenge') {
    const form = document.querySelector('#record-form');
    form.elements.status.value = 'Published';
    form.requestSubmit();
  }
  if (['add-item', 'remove-item', 'editor-up'].includes(action)) {
    const items = [...document.querySelectorAll('#editor-items input')].map(input => input.value);
    const index = Number(button.dataset.index);
    if (action === 'add-item' && items.length < 5) items.push('');
    if (action === 'remove-item') items.splice(index, 1);
    if (action === 'editor-up' && index > 0) {
      [items[index - 1], items[index]] = [items[index], items[index - 1]];
    }
    renderItemFields(items);
  }
  if (action === 'delete-record') {
    openDialog(
      `<div class="dialog-heading"><h2 id="dialog-title">Delete record #${id}?</h2></div>`
      + '<p>Remove this record from Rank It?</p><p class="form-message" role="status"></p>'
      + '<div class="dialog-actions"><button type="button" class="button button-outline button-small" data-action="close-dialog">Cancel</button>'
      + `<button type="button" class="button button-danger button-small" data-action="confirm-delete" data-id="${id}">Delete record</button></div>`
    );
  }
  if (action === 'confirm-delete') await deleteAdminRecord(button);
}

function handleAdminChange(event) {
  const input = event.target;
  if (input.id === 'admin-section') location.hash = '#/admin/' + input.value;
  if (input.form?.dataset.entity === 'attempts' && ['challenge_id', 'attempt_mode'].includes(input.name)) {
    renderAttemptRanking();
  }
}
