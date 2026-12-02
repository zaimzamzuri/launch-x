// Runtime config is prepended at build time as top-level consts (APP_VERSION,
// APP_BASE_URL, APP_API_URL, APP_NAME). On a raw dev install they are absent, so
// every read is guarded with typeof and falls back gracefully.
const API_URL   = (typeof APP_API_URL  !== 'undefined') ? APP_API_URL  : '';
const APP_LABEL = (typeof APP_NAME     !== 'undefined') ? APP_NAME     : 'Extension';
const INJ_BASE  = (typeof APP_BASE_URL !== 'undefined') ? APP_BASE_URL : '';
const EXT_VERSION = chrome.runtime.getManifest().version;

// Resolved site base for "download"/"subscription" links — injected base, else the
// user-entered server URL (dev installs).
let siteBase = INJ_BASE;

function $(id) { return document.getElementById(id); }
function setText(id, text) { const el = $(id); if (el) el.textContent = text; }

// API base: a stored server_url wins (dev/self-host), else the injected APP_API_URL.
async function apiBase() {
  const { server_url } = await chrome.storage.local.get('server_url');
  if (server_url && server_url.trim()) {
    return server_url.trim().replace(/\/+$/, '') + '/api/extension';
  }
  return API_URL;
}

async function resolveSiteBase() {
  if (siteBase) { return siteBase; }
  const { server_url } = await chrome.storage.local.get('server_url');
  if (server_url && server_url.trim()) {
    siteBase = server_url.trim().replace(/\/+$/, '');
  }
  return siteBase;
}

function show(screen) {
  ['login', 'blocked', 'inactive', 'app'].forEach((s) => {
    const el = $('screen-' + s);
    if (el) { el.classList.toggle('hidden', s !== screen); }
  });
}

async function doLogin() {
  const email = $('email').value.trim();
  const password = $('password').value;
  const errEl = $('login-error');
  errEl.textContent = '';

  if (!email || !password) { errEl.textContent = 'Email and password are required.'; return; }

  // Persist a user-entered server URL so future calls reuse it.
  const serverUrl = $('server_url').value.trim();
  if (serverUrl) { await chrome.storage.local.set({ server_url: serverUrl }); siteBase = ''; }

  try {
    const base = await apiBase();
    // Send the installed version as a CORS-simple query param (same as /session) so the login
    // response's version gate is computed against it. Without ev, the server defaults it to '0'
    // and every fresh login would route straight to the "update required" screen.
    const resp = await fetch(base + '/login?ev=' + encodeURIComponent(EXT_VERSION), {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ email, password, code: $('code').value.trim(), client: 'ext-app' }).toString(),
    });
    const data = await resp.json();
    if (data && data.two_step_required) {
      // Two-step sign-in is on for this account: ask for the code, then sign in again
      $('code-wrap').classList.remove('hidden');
      $('code').focus();
    }
    if (!data || !data.success) { errEl.textContent = (data && data.error) || 'Login failed.'; return; }
    await chrome.storage.local.set({ token: data.token, user: data.user });
    await resolveSiteBase();
    route(data);
  } catch (e) {
    errEl.textContent = 'Could not reach the server. Check the server URL and try again.';
  }
}

// CORS-simple GET (token + ext version as query params) so it works before host
// permission is granted on a dev install.
async function fetchSession() {
  const { token } = await chrome.storage.local.get('token');
  if (!token) { return null; }
  const base = await apiBase();
  const url = base + '/session?token=' + encodeURIComponent(token) + '&ev=' + encodeURIComponent(EXT_VERSION);
  const resp = await fetch(url);
  return resp.json();
}

async function logout() {
  const { token } = await chrome.storage.local.get('token');
  try {
    const base = await apiBase();
    await fetch(base + '/logout', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ token: token || '' }).toString(),
    });
  } catch (e) { /* best effort */ }
  await chrome.storage.local.remove(['token', 'user']);
  show('login');
}

function route(session) {
  if (!session || !session.success) { show('login'); return; }

  const version = session.version || {};
  const subscription = session.subscription || {};

  const dl = $('blocked-link');
  if (dl) { dl.href = version.download_url || (siteBase + '/extension'); }
  const sub = $('inactive-link');
  if (sub) { sub.href = siteBase + '/subscription'; }

  if (version.blocked) {
    setText('blocked-msg', 'Update required — you have v' + EXT_VERSION + ', need v' + (version.min || '?') + '.');
    show('blocked');
    return;
  }

  if (!subscription.active) {
    show('inactive');
    return;
  }

  // App screen — blank placeholder.
  const user = session.user || {};
  setText('app-email', user.email || '');
  setText('app-version', 'v' + EXT_VERSION);
  if (subscription.days_left !== null && subscription.days_left !== undefined) {
    setText('app-days', subscription.days_left + ' days left');
  } else {
    setText('app-days', 'Full access');
  }
  show('app');
}

async function refreshSession() {
  await resolveSiteBase();
  const { token } = await chrome.storage.local.get('token');
  if (!token) { show('login'); return; }
  try {
    const data = await fetchSession();
    route(data);
  } catch (e) {
    show('login');
  }
}

function init() {
  document.querySelectorAll('[data-brand]').forEach((el) => { el.textContent = APP_LABEL; });
  $('login-btn').addEventListener('click', doLogin);
  $('password').addEventListener('keydown', (e) => { if (e.key === 'Enter') { doLogin(); } });
  $('code').addEventListener('keydown', (e) => { if (e.key === 'Enter') { doLogin(); } });
  document.querySelectorAll('[data-logout]').forEach((el) => el.addEventListener('click', logout));
  refreshSession();
}

document.addEventListener('DOMContentLoaded', init);
