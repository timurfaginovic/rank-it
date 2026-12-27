const app = document.querySelector('#app');
const dialog = document.querySelector('#admin-dialog');
const dialogContent = document.querySelector('#dialog-content');
const routes = { home: 'Home', play: 'Daily challenge', results: 'Results', leaderboard: 'Leaderboard', profile: 'Profile', login: 'Log in', register: 'Sign up', admin: 'Admin' };
let routeVersion = 0;
let ranking = [];
let challenge = null;
let gameLocked = true;
let submittingRanking = false;
let leaderboardPeriod = 'today';
let leaderboardRequest = 0;
let draggedItem = null;
let toastTimer;
let pendingLoginRoute = '#/play';
const menuMedia = window.matchMedia('(max-width: 850px)');
const navigation = document.querySelector('#site-navigation');
const menuToggle = document.querySelector('.menu-toggle');

function setMobileMenu(open, restoreFocus = true) {
  const wasOpen = menuToggle.getAttribute('aria-expanded') === 'true';
  document.body.classList.toggle('menu-open', open);
  navigation.hidden = menuMedia.matches && !open;
  menuToggle.setAttribute('aria-expanded', open);
  menuToggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
  app.inert = open;
  document.querySelector('.site-footer').inert = open;
  document.querySelector('.skip-link').inert = open;
  if (open) navigation.querySelector('a:not([hidden])').focus();
  else if (wasOpen && restoreFocus) menuToggle.focus();
}

function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, character => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[character]);
}

function art(name, className = '') {
  return `<svg class="${className}" aria-hidden="true"><use href="assets/art.svg#${name}"></use></svg>`;
}

function displayDate(date) {
  return new Intl.DateTimeFormat('en', { dateStyle: 'medium', timeZone: 'UTC' }).format(new Date(date.slice(0, 10) + 'T00:00:00Z'));
}

function showToast(message) {
  const toast = document.querySelector('#toast');
  clearTimeout(toastTimer);
  toast.textContent = message;
  toast.hidden = false;
  toastTimer = setTimeout(() => { toast.hidden = true; }, 4200);
}

function showPageError(message) {
  app.innerHTML = '<section class="empty-state page-width">'
    + '<h1>Couldn’t load this view.</h1>'
    + `<p>${escapeHtml(message)}</p>`
    + '<button class="button button-purple" data-action="retry-view">Try again</button>'
    + '</section>';
}

function openDialog(html) {
  dialogContent.innerHTML = html;
  if (!dialog.open) dialog.showModal();
}

function updateNavigation(route) {
  document.querySelectorAll('[data-nav]').forEach(link => {
    const page = link.dataset.nav;
    if (page === 'admin') link.hidden = Auth.user?.role !== 'admin';
    if (page === 'profile') link.hidden = !Auth.user;
    if (page === 'login' || page === 'register') link.hidden = Boolean(Auth.user);
    if (page === route || (route === 'results' && page === 'play')) link.setAttribute('aria-current', 'page');
    else link.removeAttribute('aria-current');
  });
  document.querySelector('[data-action="logout"]').hidden = !Auth.user;
}

async function renderRoute() {
  setMobileMenu(false, false);
  const version = ++routeVersion;
  const [route, detail, extra] = location.hash.slice(2).split('/');
  dialog.close();
  updateNavigation(route);
  document.title = `${routes[route] || 'Page not found'} · Rank It`;

  const validDetail = detail === undefined
    || (route === 'admin' && Object.hasOwn(adminSections, detail))
    || (route === 'results' && /^\d{1,10}$/.test(detail) && isRecordId(Number(detail)));
  if (!location.hash.startsWith('#/') || !Object.hasOwn(routes, route) || extra !== undefined || !validDetail) {
    app.removeAttribute('aria-busy');
    showPageError('That page is off the board.');
    app.focus();
    return;
  }

  if (['profile', 'results', 'admin'].includes(route) && !Auth.user) {
    pendingLoginRoute = location.hash;
    location.hash = '#/login';
    return;
  }
  if (route === 'admin' && Auth.user.role !== 'admin') {
    app.innerHTML = '<section class="empty-state page-width">'
      + '<h1>Access restricted</h1><p>Only admins can manage Rank It records.</p>'
      + '<a class="button button-purple" href="#/home">Back to home</a>'
      + '</section>';
    app.removeAttribute('aria-busy');
    app.focus();
    return;
  }

  app.setAttribute('aria-busy', 'true');
  try {
    const response = await fetch(`views/${route}.html`);
    if (!response.ok) throw new Error('The page could not be loaded. Please try again.');
    const html = await response.text();
    if (version !== routeVersion) return;
    app.innerHTML = html;
    app.querySelectorAll('[data-art]').forEach(placeholder => {
      placeholder.outerHTML = art(placeholder.dataset.art, placeholder.className);
    });
    if (route === 'home') await loadHome(version);
    if (route === 'play') await loadPlay(version);
    if (route === 'results') await loadResults(detail, version);
    if (route === 'leaderboard') await loadLeaderboard(version);
    if (route === 'profile') await loadProfile(version);
    if (route === 'admin') await loadAdmin(detail || 'challenges', version);
  } catch (error) {
    if (version === routeVersion && error.status !== 401) showPageError(error.message);
  } finally {
    if (version === routeVersion) {
      app.removeAttribute('aria-busy');
      app.focus({ preventScroll: true });
      window.scrollTo(0, 0);
    }
  }
}

async function loadHome(version) {
  const title = document.querySelector('#home-challenge-title');
  const stats = document.querySelector('#home-challenge-stats');
  let today;
  try {
    today = await PlayerService.today();
  } catch (error) {
    if (version === routeVersion) title.textContent = error.message;
    return;
  }

  if (version !== routeVersion) return;
  title.textContent = today?.title ?? 'No challenge is published today.';
  if (!today) return;

  try {
    const players = await PlayerService.leaderboard('today');
    if (version !== routeVersion) return;
    const count = players.length;
    const rankingLabel = count === 1 ? 'ranking' : 'rankings';
    stats.textContent = count === 0
      ? 'No completed rankings yet.'
      : `${count.toLocaleString()} completed ${rankingLabel} · Best score: ${players[0].points} points`;
    stats.hidden = false;
  } catch {
    if (version !== routeVersion) return;
    stats.textContent = 'Challenge statistics are temporarily unavailable.';
    stats.hidden = false;
  }
}

async function loadPlay(version) {
  const today = await (Auth.user ? PlayerService.play() : PlayerService.today());
  if (version !== routeVersion) return;
  challenge = today;
  gameLocked = true;
  ranking = [];
  draggedItem = null;
  const notice = document.querySelector('#play-notice');

  if (!today) {
    document.querySelector('#challenge-title').textContent = 'No challenge today';
    document.querySelector('#challenge-description').textContent = 'Come back when the next challenge is published.';
    return;
  }

  document.querySelector('#challenge-date').textContent = displayDate(today.challenge_date);
  document.querySelector('#challenge-title').textContent = today.title;
  document.querySelector('#challenge-description').textContent = today.description;
  const number = document.querySelector('#daily-number');
  number.textContent = 'DAILY #' + today.id;
  number.hidden = false;

  if (!Auth.user) {
    notice.innerHTML = '<a class="button button-purple" href="#/login">Log in to play →</a>';
    notice.hidden = false;
    return;
  }
  if (today.attempt_id) {
    notice.innerHTML = `<a class="button button-purple" href="#/results/${Number(today.attempt_id)}">View your result →</a>`;
    notice.hidden = false;
    return;
  }
  if (today.attempt_in_progress) {
    notice.textContent = 'An incomplete attempt already exists for this challenge. Contact an admin to complete or remove it.';
    notice.hidden = false;
    return;
  }

  ranking = today.items.map((item, index) => index);
  gameLocked = false;
  document.querySelector('.ranking-layout').hidden = false;
  document.querySelector('.game-actions').hidden = false;
  renderRanking();
}

function renderRanking(movedId) {
  document.querySelector('#ranking-list').innerHTML = ranking.map((id, index) => {
    const text = escapeHtml(challenge.items[id]);
    const locked = gameLocked || submittingRanking;
    return `<li class="ranking-row ${id === movedId ? 'just-moved' : ''}" data-id="${id}" draggable="${!locked}">`
      + `<span class="position">${index + 1}</span>${art('globe', 'item-art')}`
      + `<div class="item-name"><strong>${text}</strong></div>`
      + '<span class="drag-handle" aria-hidden="true">⠿</span><div class="move-controls">'
      + `<button type="button" data-action="move-up" data-id="${id}" aria-label="Move ${text} up" ${index === 0 || locked ? 'disabled' : ''}>↑</button>`
      + `<button type="button" data-action="move-down" data-id="${id}" aria-label="Move ${text} down" ${index === ranking.length - 1 || locked ? 'disabled' : ''}>↓</button>`
      + '</div></li>';
  }).join('');
}

function moveItem(id, direction) {
  if (gameLocked || submittingRanking) return;
  const index = ranking.indexOf(id);
  const newIndex = index + direction;
  if (index < 0 || newIndex < 0 || newIndex >= ranking.length) return;
  ranking.splice(index, 1);
  ranking.splice(newIndex, 0, id);
  renderRanking(id);
  const action = direction < 0 ? 'move-up' : 'move-down';
  const button = document.querySelector(`[data-action="${action}"][data-id="${id}"]`);
  if (!button.disabled) button.focus();
  else document.querySelector(`[data-id="${id}"] .move-controls button:not(:disabled)`)?.focus();
  document.querySelector('#game-status').textContent = `${challenge.items[id]} moved to position ${newIndex + 1}.`;
}

async function submitRanking(button) {
  if (gameLocked || submittingRanking) return;
  const version = routeVersion;
  const status = document.querySelector('#game-status');
  const challengeId = Number(challenge.id);
  const choices = ranking.map(index => challenge.items[index]);
  if (!isRecordId(challengeId) || choices.length !== 5 || new Set(choices).size !== 5
    || choices.some(item => typeof item !== 'string' || !item.trim())) {
    status.textContent = 'Rank each of the five challenge items once before submitting.';
    return;
  }
  const shuffleButton = document.querySelector('[data-action="shuffle"]');
  submittingRanking = true;
  button.disabled = true;
  shuffleButton.disabled = true;
  status.textContent = 'Saving your ranking…';
  renderRanking();

  try {
    const result = await PlayerService.submitRanking(challengeId, choices);
    if (version === routeVersion) {
      gameLocked = true;
      location.hash = '#/results/' + Number(result.id);
    }
  } catch (error) {
    if (version === routeVersion && error.status !== 401) status.textContent = error.message;
  } finally {
    submittingRanking = false;
    if (version === routeVersion && !gameLocked) {
      button.disabled = false;
      shuffleButton.disabled = false;
      renderRanking();
    }
  }
}

async function loadResults(id, version) {
  let attemptId = id;
  if (!attemptId) {
    const today = await PlayerService.play();
    attemptId = today?.attempt_id;
  }
  if (version !== routeVersion) return;
  const container = document.querySelector('#results-content');
  if (!attemptId) {
    container.innerHTML = '<div class="empty-state"><h1>Your score is waiting.</h1>'
      + '<p>Complete today’s challenge to see your result.</p>'
      + '<a href="#/play" class="button button-gold">Play today →</a></div>';
    return;
  }

  const result = await PlayerService.result(Number(attemptId));
  if (version !== routeVersion) return;
  const score = Number(result.score);
  const feedback = score === 100 ? 'Perfect order!' : score >= 60 ? 'Nice work!' : 'A tricky one!';
  const cards = result.order.map(item => {
    const selected = Number(item.selected_position);
    const correctPosition = Number(item.correct_position);
    const correct = selected === correctPosition;
    return `<li class="result-card ${correct ? 'is-correct' : 'is-incorrect'}">`
      + `<span class="result-position">${selected}</span>${art('globe', 'result-art')}`
      + `<strong>${escapeHtml(item.item_text)}</strong>`
      + `<span class="result-indicator">${correct ? '✓ Correct' : `× Correct: #${correctPosition}`}</span></li>`;
  }).join('');
  const correct = result.correct_order.map((text, index) => `<li><span class="mini-position">${index + 1}</span>${escapeHtml(text)}</li>`).join('');
  container.innerHTML = `<div class="result-heading">${art('trophy', 'result-trophy')}`
    + `<span class="eyebrow">YOUR SCORE</span><h1><span>${score}</span><small>/ 100</small></h1>`
    + `<h2>${feedback}</h2><p>${escapeHtml(result.challenge.title)} · ${score / 20} of 5 correct</p>`
    + '<span class="confetti confetti-one" aria-hidden="true">✦</span>'
    + '<span class="confetti confetti-two" aria-hidden="true">✧</span></div>'
    + `<h3 class="ranking-caption">YOUR CHOSEN ORDER</h3><ol class="result-cards">${cards}</ol>`
    + `<div class="correct-order panel"><h3>The perfect order</h3><ol>${correct}</ol></div>`
    + '<div class="result-actions"><a href="#/leaderboard" class="button button-purple">View leaderboard →</a></div>';
}

async function loadLeaderboard(version) {
  const request = ++leaderboardRequest;
  const period = leaderboardPeriod;
  const table = document.querySelector('#leaderboard-table');
  table.setAttribute('aria-busy', 'true');
  table.setAttribute('aria-labelledby', 'tab-' + period);
  document.querySelectorAll('[data-period]').forEach(button => {
    const active = button.dataset.period === period;
    button.setAttribute('aria-selected', active);
    button.tabIndex = active ? 0 : -1;
  });
  try {
    const players = await PlayerService.leaderboard(period);
    if (version !== routeVersion || request !== leaderboardRequest) return;
    const signedInId = Number(Auth.user?.id);
    const player = players.find(entry => Number(entry.id) === signedInId);
    document.querySelector('#your-rank').textContent = player ? '#' + player.rank : '—';
    document.querySelector('#leaderboard-account').textContent = Auth.user?.name ?? 'Log in to see your rank.';
    const rows = players.map((entry, index) => {
      const isCurrent = Number(entry.id) === signedInId;
      const rank = Number(entry.rank);
      const initial = escapeHtml(entry.name.charAt(0).toUpperCase());
      return `<tr class="${isCurrent ? 'current-player' : ''}">`
        + `<td><span class="rank-badge rank-${rank}">${rank}</span></td>`
        + `<td><span class="player-cell"><span class="player-avatar avatar-${index % 4}">${initial}</span>`
        + `${escapeHtml(entry.name)}${isCurrent ? '<span class="you-tag">YOU</span>' : ''}</span></td>`
        + `<td class="points-cell">${Number(entry.points).toLocaleString()} <small>pts</small></td></tr>`;
    }).join('');
    table.innerHTML = '<table><thead><tr><th scope="col">Rank</th><th scope="col">Player</th><th scope="col">Points</th></tr></thead>'
      + `<tbody>${rows || '<tr><td colspan="3" class="empty-table">No completed attempts in this period.</td></tr>'}</tbody></table>`;
  } catch (error) {
    if (version === routeVersion && request === leaderboardRequest) {
      table.textContent = error.message;
    }
  } finally {
    if (request === leaderboardRequest) table.removeAttribute('aria-busy');
  }
}

async function loadProfile(version) {
  const profile = await PlayerService.profile();
  if (version !== routeVersion) return;
  document.querySelector('#profile-name').textContent = profile.user.name;
  document.querySelector('#profile-email').textContent = profile.user.email;
  document.querySelector('#profile-points').textContent = Number(profile.total_points).toLocaleString();
  document.querySelector('#profile-completed').textContent = profile.challenges_completed;
  document.querySelector('#profile-streak').textContent = profile.current_streak;
  document.querySelector('#profile-rank').textContent = profile.all_time_rank ? '#' + profile.all_time_rank : '—';

  const rows = profile.history.map(entry =>
    `<tr><td class="muted history-date">${displayDate(entry.challenge_date)}</td>`
    + `<td class="history-challenge"><span class="history-icon" aria-hidden="true">✦</span>${escapeHtml(entry.title)}</td>`
    + `<td class="history-points"><strong class="${Number(entry.score) === 100 ? 'green-text' : ''}">${Number(entry.score)}</strong>`
    + '<span class="muted"> / 100</span></td>'
    + `<td class="history-action"><a class="table-button" href="#/results/${Number(entry.id)}" aria-label="View ${escapeHtml(entry.title)} result">`
    + '<span class="history-action-label">Details </span><span aria-hidden="true">↗</span></a></td></tr>'
  ).join('');
  document.querySelector('#history-rows').innerHTML = rows || '<tr><td colspan="4" class="empty-table">Your completed challenges will appear here.</td></tr>';
}

function isRecordId(value) {
  return Number.isInteger(value) && value >= 1 && value <= MAX_RECORD_ID;
}

function requiredText(value, label, maxLength) {
  const text = value.trim();
  if (!text) throw new Error(`Enter ${label}.`);
  if ([...text].length > maxLength) throw new Error(`Use up to ${maxLength} characters for ${label}.`);
  return text;
}

function validatePassword(password, creating) {
  if (password.includes('\0')) throw new Error('Remove the null character from the password.');
  const bytes = new TextEncoder().encode(password).length;
  if ((creating && bytes < 8) || bytes > 72) {
    throw new Error(creating ? 'Use a password between 8 and 72 bytes. Some characters take more than one byte.'
      : 'Use a password no longer than 72 bytes. Some characters take more than one byte.');
  }
}

async function submitForm(form, save) {
  if (form.dataset.pending || !form.reportValidity()) return;
  const submitButtons = [...form.querySelectorAll('button[type="submit"], button[data-action="approve-challenge"]')].filter(button => !button.disabled);
  const message = form.querySelector('.form-message');
  form.dataset.pending = 'true';
  form.setAttribute('aria-busy', 'true');
  submitButtons.forEach(button => { button.disabled = true; });
  message.textContent = '';
  try {
    await save(new FormData(form));
  } catch (error) {
    if (error.status !== 401 || form.id === 'login-form') message.textContent = error.message;
  } finally {
    delete form.dataset.pending;
    form.removeAttribute('aria-busy');
    submitButtons.forEach(button => { button.disabled = false; });
  }
}

function saveAccountForm(form) {
  const version = routeVersion;
  return submitForm(form, async data => {
    const email = data.get('email').trim();
    const password = data.get('password');
    validatePassword(password, form.id === 'register-form');
    if (form.id === 'register-form') {
      if (password !== data.get('confirm')) {
        form.elements.confirm.focus();
        throw new Error('The passwords don’t match. Please try again.');
      }
      await AuthService.register({ name: requiredText(data.get('name'), 'your name', 100), email, password });
      if (version === routeVersion) {
        showToast('Account created. You can now log in.');
        location.hash = '#/login';
      }
      return;
    }

    const session = await AuthService.login({ email, password });
    if (version !== routeVersion) return;
    Auth.save(session);
    showToast('You’re logged in.');
    location.hash = pendingLoginRoute;
    pendingLoginRoute = '#/play';
  });
}

document.addEventListener('click', event => {
  const button = event.target.closest('button, a');
  if (!button) return;
  if (button.closest('.site-header') && button.matches('a')) {
    setMobileMenu(false, false);
    if (button.getAttribute('href') === location.hash) app.focus();
  }
  if (button.classList.contains('skip-link')) {
    event.preventDefault();
    app.focus();
    return;
  }
  if (button.dataset.period) {
    leaderboardPeriod = button.dataset.period;
    loadLeaderboard(routeVersion);
  }

  const action = button.dataset.action;
  const id = Number(button.dataset.id);
  if (action === 'logout') {
    Auth.clear();
    showToast('You’re logged out.');
    if (location.hash === '#/home') renderRoute();
    else location.hash = '#/home';
  }
  if (action === 'toggle-menu') setMobileMenu(menuToggle.getAttribute('aria-expanded') !== 'true');
  if (action === 'retry-view') renderRoute();
  if (action === 'how') document.querySelector('#how-to').scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
  if (action === 'move-up') moveItem(id, -1);
  if (action === 'move-down') moveItem(id, 1);
  if (action === 'shuffle' && !gameLocked && !submittingRanking) {
    for (let index = ranking.length - 1; index > 0; index--) {
      const randomIndex = Math.floor(Math.random() * (index + 1));
      [ranking[index], ranking[randomIndex]] = [ranking[randomIndex], ranking[index]];
    }
    renderRanking();
    document.querySelector('#game-status').textContent = 'Fresh order. What would you change?';
  }
  if (action === 'submit-ranking') submitRanking(button);
  if (action === 'close-dialog') dialog.close();
  handleAdminClick(button);
});

document.addEventListener('change', handleAdminChange);
document.addEventListener('submit', event => {
  const form = event.target;
  if (['login-form', 'register-form'].includes(form.id)) {
    event.preventDefault();
    saveAccountForm(form);
  } else if (['record-form', 'population-form'].includes(form.id)) {
    event.preventDefault();
    if (form.id === 'record-form') saveAdminRecord(form);
    else loadPopulationDraft(form);
  }
});

document.addEventListener('keydown', event => {
  if (menuToggle.getAttribute('aria-expanded') === 'true') {
    if (event.key === 'Escape') setMobileMenu(false);
    if (event.key === 'Tab') {
      const links = [...document.querySelectorAll('.site-header a, .site-header button')].filter(link => link.getClientRects().length);
      const first = links[0];
      const last = links[links.length - 1];
      if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
      else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    }
    return;
  }
  if (!event.target.matches('[data-period]') || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
  event.preventDefault();
  const tabs = [...document.querySelectorAll('[data-period]')];
  const index = tabs.indexOf(event.target);
  let next;
  if (event.key === 'Home') {
    next = 0;
  } else if (event.key === 'End') {
    next = tabs.length - 1;
  } else {
    const direction = event.key === 'ArrowRight' ? 1 : -1;
    next = (index + direction + tabs.length) % tabs.length;
  }
  tabs[next].click();
  tabs[next].focus();
});

app.addEventListener('dragstart', event => {
  const row = event.target.closest('.ranking-row');
  if (!row || gameLocked || submittingRanking) return;
  draggedItem = Number(row.dataset.id);
  event.dataTransfer.setData('text/plain', String(draggedItem));
  event.dataTransfer.effectAllowed = 'move';
  row.classList.add('dragging');
});
app.addEventListener('dragover', event => {
  if (!gameLocked && !submittingRanking && draggedItem !== null && event.target.closest('.ranking-row')) event.preventDefault();
});
app.addEventListener('drop', event => {
  const row = event.target.closest('.ranking-row');
  if (!row || gameLocked || submittingRanking || draggedItem === null) return;
  event.preventDefault();
  const from = ranking.indexOf(draggedItem);
  const to = ranking.indexOf(Number(row.dataset.id));
  ranking.splice(from, 1);
  ranking.splice(to, 0, draggedItem);
  const movedId = draggedItem;
  draggedItem = null;
  renderRanking(movedId);
  document.querySelector('#game-status').textContent = 'Order updated. Looking good?';
});
app.addEventListener('dragend', () => {
  draggedItem = null;
  document.querySelectorAll('.dragging').forEach(row => row.classList.remove('dragging'));
});

menuMedia.addEventListener('change', () => {
  const needsFocus = navigation.contains(document.activeElement) || document.activeElement === document.body;
  setMobileMenu(false, false);
  if (needsFocus) {
    if (menuMedia.matches) menuToggle.focus();
    else document.querySelector('.brand').focus();
  }
});
async function startApp() {
  setMobileMenu(false, false);
  try {
    await Auth.restore();
  } catch (error) {
    if (error.status !== 401) showToast(error.message);
  }
  window.addEventListener('hashchange', renderRoute);
  if (!location.hash) location.replace('#/home');
  else renderRoute();
}

startApp();
