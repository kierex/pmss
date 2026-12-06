/* Floating assistant: Chatbot and Voice command in one panel.
   Answers questions about the whole system, opens pages, and runs live counts (ajax/voice-query.php). */
(function () {
  'use strict';

  var root = document.getElementById('astRoot');
  if (!root) return;
  var BASE = root.getAttribute('data-base') || '';

  var fab = document.getElementById('astFab');
  var menu = document.getElementById('astMenu');
  var panel = document.getElementById('astPanel');
  var log = document.getElementById('astLog');
  var chips = document.getElementById('astChips');
  var voiceBar = document.getElementById('astVoice');
  var mic = document.getElementById('astMic');
  var statusEl = document.getElementById('astStatus');
  var form = document.getElementById('astForm');
  var input = document.getElementById('astInput');
  var titleEl = document.getElementById('astTitle');
  var mode = 'chat';

  /* ---------- Knowledge base: the whole system ----------
     k = keywords (more matches = better match), a = answer, go = page to open, i = icon */
  var KB = [
    { t: 'Dashboard', i: 'fa-gauge', go: 'dashboard.php',
      k: ['dashboard', 'home', 'overview', 'summary', 'stats', 'statistics', 'cards', 'chart', 'charts', 'main page', 'start page'],
      a: 'The Dashboard shows the totals for stalls, tenants, collections and overdue bills, plus recent activity and alerts. It is the page you see after signing in.' },
    { t: 'Tenants', i: 'fa-users', go: 'tenants.php',
      k: ['tenant', 'tenants', 'vendor', 'vendors', 'renter', 'occupant', 'business owner', 'contact', 'valid id', 'business permit', 'add tenant', 'edit tenant', 'new tenant', 'register tenant'],
      a: 'Tenants holds every registered tenant. Use Add Tenant to register someone, upload the valid ID and business permit, open a tenant to see their history, or edit details. A tenant can be deleted only when it has no assignments, bills or payments. Otherwise set the tenant to Inactive.' },
    { t: 'Stalls', i: 'fa-store', go: 'stalls.php',
      k: ['stall', 'stalls', 'booth', 'booths', 'space', 'unit', 'add stall', 'archive', 'available', 'occupied', 'reserved', 'maintenance', 'inactive stall'],
      a: 'Stalls are the rentable spaces in a market. Each stall has a status: Available, Occupied, Reserved, Maintenance or Inactive. Add or edit stalls on the Stalls page. A stall can be deleted only if it was never used. Otherwise archive it.' },
    { t: 'Markets and sections', i: 'fa-map-location-dot', go: 'admin/markets.php',
      k: ['market', 'markets', 'section', 'sections', 'public market', 'madridejos', 'bantayan', 'santa fe', 'municipality', 'municipalities', 'location', 'address'],
      a: 'Markets are the public markets of Madridejos, Bantayan and Santa Fe. Each market has sections and stalls. Edit a market to change its name, address or active status. Deleting a section keeps its stalls in the market.' },
    { t: 'Assignments', i: 'fa-handshake', go: 'assignments.php',
      k: ['assign', 'assignment', 'assignments', 'lease', 'contract', 'rent contract', 'start date', 'end date', 'end assignment', 'active assignment', 'ended'],
      a: 'An assignment links a tenant to a stall with a start date and a monthly rent. End an active assignment to free the stall. Only ended assignment records can be deleted.' },
    { t: 'Rental bills', i: 'fa-file-invoice-dollar', go: 'rental-bills.php',
      k: ['bill', 'bills', 'billing', 'rent', 'rental', 'generate', 'monthly', 'due date', 'due', 'unpaid', 'partially paid', 'overdue', 'invoice', 'amount due', 'balance'],
      a: 'Rental bills are created per stall for each billing period. Each bill is Unpaid, Partially Paid, Paid or Overdue. Use Generate to create the month. A bill can be deleted only when it has no payments.' },
    { t: 'Payments', i: 'fa-money-bill-wave', go: 'payments.php',
      k: ['payment', 'payments', 'pay', 'paid', 'receipt', 'receive', 'collection', 'collect', 'cash', 'gcash', 'bank transfer', 'check', 'record payment', 'or number', 'received by'],
      a: 'Record a payment against a bill on the Payments page. Choose the method (Cash, GCash, Bank Transfer, Check or Other). Deleting a payment recalculates the bill status automatically.' },
    { t: 'Reports', i: 'fa-chart-column', go: 'reports.php',
      k: ['report', 'reports', 'pdf', 'export', 'print', 'download report', 'collection report', 'occupancy report', 'summary report', 'excel'],
      a: 'Reports summarise occupancy, collections and overdue bills. Open Reports to view or export them as PDF.' },
    { t: 'Search', i: 'fa-magnifying-glass', go: 'search.php',
      k: ['search', 'find', 'lookup', 'look up', 'search bar', 'where is'],
      a: 'Use the search box at the top of any page to find tenants, stalls, bills and payments at once.' },
    { t: 'Audit logs', i: 'fa-clipboard-list', go: 'admin/audit-logs.php',
      k: ['log', 'logs', 'audit', 'audit log', 'history', 'activity', 'who did', 'changes', 'live', 'record of actions', 'trail'],
      a: 'Audit Logs record who did what and when. The page shows the latest entries and updates live. Only Super Administrators can open it.' },
    { t: 'Security events', i: 'fa-shield-halved', go: 'admin/audit-logs.php',
      k: ['security', 'security event', 'failed login', 'failed', 'suspicious', 'lockout', 'locked', 'attack', 'intrusion', 'blocked', 'brute'],
      a: 'Security Events list failed sign-ins, wrong codes and lockouts. After repeated failures from one address, sign-in is blocked for a short time.' },
    { t: 'Backups', i: 'fa-database', go: 'admin/backups.php',
      k: ['backup', 'backups', 'restore', 'database backup', 'download backup', 'saturday', 'save data', 'recover'],
      a: 'Backups are kept on the Backups page. Create one before major changes. Automatic backups run on Saturdays. Download a backup from the same page.' },
    { t: 'Administrators and roles', i: 'fa-user-gear', go: 'admin/users.php',
      k: ['admin', 'admins', 'administrator', 'administrators', 'user', 'users', 'account', 'accounts', 'staff', 'encoder', 'role', 'roles', 'permission', 'permissions', 'access', 'super administrator', 'deactivate', 'activate', 'add user'],
      a: 'Administrators are managed under Administrators. Roles are Super Administrator (full access), the Madridejos, Bantayan and Santa Fe Administrators (their municipality only) and Staff / Encoder (limited). You cannot delete your own account or the last active Super Administrator.' },
    { t: 'Settings', i: 'fa-gear', go: 'admin/settings.php',
      k: ['setting', 'settings', 'configure', 'configuration', 'smtp', 'email setup', 'recaptcha', 'system name', 'otp expiry', 'threshold', 'app password'],
      a: 'Settings control the system name, email (SMTP) for sign-in codes, reCAPTCHA keys, and code and lockout limits. Only Super Administrators can change them.' },
    { t: 'My account', i: 'fa-user', go: 'profile.php',
      k: ['profile', 'my account', 'my profile', 'change password', 'my password', 'change my name', 'my email', 'edit my'],
      a: 'Open My Account to change your name, email or password. Change your password after you first sign in if an administrator set it for you.' },
    { t: 'Sign-in and codes', i: 'fa-right-to-bracket', go: 'login.php',
      k: ['login', 'log in', 'sign in', 'signin', 'otp', 'code', 'verify', 'verification', 'one time', 'expire', 'expired', 'resend', 'new code', 'two step', 'password step'],
      a: 'Sign-in has three steps. First enter your username or email and complete the reCAPTCHA. Second enter the 6-digit code emailed to you. The code expires after 10 minutes, and you can request a new one after a short wait. Third enter your password. The password step closes after 5 minutes.' },
    { t: 'Forgot password', i: 'fa-key', go: 'forgot-password.php',
      k: ['forgot', 'forgot password', 'reset', 'reset password', 'new password', 'lost password', 'cant login', 'cannot login', 'cannot sign', 'cant sign'],
      a: 'Use Forgot Password on the sign-in page. Enter your email, enter the 6-digit code sent to it, then choose a new password.' },
    { t: 'Public information', i: 'fa-globe', go: 'public-market.php',
      k: ['public', 'public page', 'public information', 'citizens', 'guidelines', 'market hours', 'visitors', 'information page'],
      a: 'The Public Market Information page shows the markets and guidelines for the public. It does not need a sign-in.' },
    { t: 'Voice and chatbot', i: 'fa-microphone-lines', go: null,
      k: ['voice', 'microphone', 'mic', 'speak', 'speech', 'talk', 'chatbot', 'assistant', 'command', 'commands', 'listen', 'button'],
      a: 'Tap the round Assistant button and choose Chatbot to type, or Voice command to speak. Say things like "open tenants", "add tenant", "how many occupied stalls" or "total revenue". Voice needs Chrome or Edge and microphone permission.' },
    { t: 'Troubleshooting', i: 'fa-triangle-exclamation', go: null,
      k: ['error', 'errors', 'not working', 'broken', 'blank', 'cannot connect', 'database error', 'something went wrong', 'slow', 'bug', 'problem'],
      a: 'If a page shows "Something went wrong" or "Cannot connect to the database", the database settings in config.php need checking. If a sign-in code does not arrive, the email (SMTP) settings in Settings need checking.' },
    { t: 'Sign out', i: 'fa-power-off', go: 'logout.php',
      k: ['logout', 'log out', 'sign out', 'signout', 'exit', 'leave', 'session', 'timeout', 'timed out'],
      a: 'Use Logout at the top right to sign out. For your safety you are signed out automatically after 30 minutes without activity.' }
  ];

  var SMALLTALK = [
    { k: ['hi', 'hello', 'hey', 'good morning', 'good afternoon', 'good evening'],
      a: 'Hello! I can explain how the system works, open any page, or give live counts. What would you like to do?' },
    { k: ['thank you', 'thanks', 'thank u', 'salamat'],
      a: 'You are welcome. Ask me anything else about the system.' },
    { k: ['who are you', 'what are you', 'your name', 'what is this'],
      a: 'I am the system assistant. I know how every part of the Public Market Stall Management System works, and I can open pages for you.' },
    { k: ['bye', 'goodbye', 'see you'],
      a: 'Goodbye. Tap the Assistant button any time you need help.' }
  ];

  /* Navigation: words that open a page */
  var NAV = [
    { k: ['sign out', 'log out', 'logout', 'signout'], u: 'logout.php', n: 'Signing out' },
    { k: ['dashboard', 'home'], u: 'dashboard.php', n: 'Dashboard' },
    { k: ['tenant'], u: 'tenants.php', n: 'Tenants' },
    { k: ['assignment'], u: 'assignments.php', n: 'Assignments' },
    { k: ['rental bill', 'bills', 'bill'], u: 'rental-bills.php', n: 'Rental Bills' },
    { k: ['payment'], u: 'payments.php', n: 'Payments' },
    { k: ['stall'], u: 'stalls.php', n: 'Stalls' },
    { k: ['report'], u: 'reports.php', n: 'Reports' },
    { k: ['market', 'section'], u: 'admin/markets.php', n: 'Markets' },
    { k: ['audit log', 'logs', 'log', 'activity'], u: 'admin/audit-logs.php', n: 'Audit Logs' },
    { k: ['security'], u: 'admin/audit-logs.php', n: 'Security Events' },
    { k: ['backup'], u: 'admin/backups.php', n: 'Backups' },
    { k: ['administrator', 'users', 'admin', 'staff'], u: 'admin/users.php', n: 'Administrators' },
    { k: ['setting'], u: 'admin/settings.php', n: 'Settings' },
    { k: ['profile', 'my account'], u: 'profile.php', n: 'My Account' },
    { k: ['search'], u: 'search.php', n: 'Search' },
    { k: ['voice assistant'], u: 'voice-assistant.php', n: 'Voice Assistant' },
    { k: ['public information', 'public market', 'public'], u: 'public-market.php', n: 'Public Market Information' }
  ];

  /* Commands that go straight to a form on a page */
  var QUICK = [
    { k: ['add tenant', 'new tenant', 'register tenant'], u: 'tenants.php', msg: 'Opening Tenants. Click Add Tenant to register a new tenant.' },
    { k: ['add stall', 'new stall'], u: 'stalls.php', msg: 'Opening Stalls. Click Add Stall to create one.' },
    { k: ['add payment', 'record payment'], u: 'payments.php', msg: 'Opening Payments. Click Record Payment.' },
    { k: ['generate bill', 'generate bills'], u: 'rental-bills.php', msg: 'Opening Rental Bills. Click Generate to create this month\'s bills.' }
  ];

  var COUNT_WORDS = ['how many', 'how much', 'total', 'count', 'number of', 'overdue', 'revenue', 'available', 'occupied', 'reserved', 'maintenance', 'unpaid', 'collected', 'collection'];
  var QUESTION_WORDS = ['how', 'what', 'where', 'why', 'explain', 'steps', 'can i', 'do i', 'is it', 'does'];
  var OPEN_WORDS = ['open', 'go to', 'goto', 'show', 'take me', 'navigate', 'bring up', 'display'];
  var CHIPS = [
    { label: 'Open tenants', ico: 'fa-users', q: 'open tenants' },
    { label: 'Occupied stalls', ico: 'fa-store', q: 'how many occupied stalls' },
    { label: 'Add a tenant', ico: 'fa-user-plus', q: 'how to add a tenant' },
    { label: 'Total revenue', ico: 'fa-money-bill-wave', q: 'total revenue' },
    { label: 'Overdue bills', ico: 'fa-triangle-exclamation', q: 'overdue bills' },
    { label: 'Sign-in codes', ico: 'fa-right-to-bracket', q: 'how does the sign in code work' },
    { label: 'Backups', ico: 'fa-database', q: 'open backups' },
    { label: 'Audit logs', ico: 'fa-clipboard-list', q: 'open audit logs' }
  ];

  /* ---------- helpers ---------- */
  function norm(s) { return String(s || '').toLowerCase().replace(/[?!.,;:]/g, ' ').replace(/\s+/g, ' ').trim(); }
  /* whole-word match only: 'hi' must not match 'history' */
  function has(text, keys) {
    var padded = ' ' + text + ' ';
    return keys.some(function (k) {
      return padded.indexOf(' ' + k + ' ') !== -1 || padded.indexOf(' ' + k + 's ') !== -1;   // allow plurals: payment / payments
    });
  }

  function addMsg(who, text, link, icon) {
    var div = document.createElement('div');
    div.className = 'ast-msg ' + (who === 'user' ? 'user' : 'bot');
    if (icon && who !== 'user') {
      var ic = document.createElement('i');
      ic.className = 'fa-solid ' + icon + ' ast-msg-ico';
      div.appendChild(ic);
    }
    div.appendChild(document.createTextNode(text));
    if (link) {
      div.appendChild(document.createElement('br'));
      var a = document.createElement('a');
      a.href = BASE + '/' + link;
      a.className = 'ast-link';
      a.textContent = 'Open this page';
      div.appendChild(a);
    }
    log.appendChild(div);
    log.scrollTop = log.scrollHeight;
  }

  function speak(text) {
    if (!('speechSynthesis' in window)) return;
    try {
      window.speechSynthesis.cancel();
      var u = new SpeechSynthesisUtterance(text);
      u.rate = 1;
      window.speechSynthesis.speak(u);
    } catch (e) { /* ignore */ }
  }

  function reply(text, link, icon, doSpeak) {
    addMsg('bot', text, link, icon);
    if (doSpeak !== false && mode === 'voice') speak(text);
  }

  function go(page, message, icon) {
    reply(message, null, icon || 'fa-circle-check', true);
    setTimeout(function () { window.location.href = BASE + '/' + page; }, 900);
  }

  /* The topic whose keywords match the most (longer keywords count more) */
  function bestTopic(t) {
    var best = null, score = 0;
    KB.forEach(function (topic) {
      var s = 0;
      topic.k.forEach(function (k) { if (has(t, [k])) s += k.split(' ').length + (k.length > 5 ? 1 : 0); });
      if (s > score) { score = s; best = topic; }
    });
    return score > 0 ? best : null;
  }

  function smalltalk(t) {
    for (var i = 0; i < SMALLTALK.length; i++) { if (has(t, SMALLTALK[i].k)) return SMALLTALK[i]; }
    return null;
  }

  function helpText() {
    return 'I can explain any part of the system and open pages. Ask about tenants, stalls, markets, assignments, bills, payments, reports, logs, backups, administrators, settings, sign-in codes or the voice command. Or ask for a count, such as "how many occupied stalls".';
  }

  /* ---------- routing ---------- */
  function handle(raw) {
    var t = norm(raw);
    if (!t) return;
    addMsg('user', raw);

    if (has(t, ['stop listening', 'stop voice'])) { stopListening(); return reply('Voice command stopped.', null, 'fa-microphone-slash'); }
    if (has(t, ['start listening'])) { startListening(); return; }
    if (has(t, ['help', 'what can you do', 'topics', 'menu'])) return reply(helpText(), null, 'fa-circle-question');

    var st = smalltalk(t);
    if (st) return reply(st.a, null, 'fa-comment-dots');

    var isQuestion = has(t, QUESTION_WORDS);
    var isCount = has(t, COUNT_WORDS);
    var opens = has(t, OPEN_WORDS);

    if (isCount && !opens) return askServer(raw, t);

    if (!isQuestion) {
      for (var q = 0; q < QUICK.length; q++) {
        if (has(t, QUICK[q].k)) return go(QUICK[q].u, QUICK[q].msg, 'fa-circle-check');
      }
    }

    if (opens) {
      for (var n = 0; n < NAV.length; n++) {
        if (has(t, NAV[n].k)) return go(NAV[n].u, 'Opening ' + NAV[n].n + '.', 'fa-arrow-right');
      }
    }

    var topic = bestTopic(t);
    if (topic && (isQuestion || !opens)) return reply(topic.a, topic.go, topic.i);

    if (has(t, ['sign out', 'log out', 'logout'])) return go('logout.php', 'Signing you out.', 'fa-power-off');

    return askServer(raw, t);
  }

  function askServer(raw, t) {
    fetch(BASE + '/ajax/voice-query.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify({ command: raw })
    }).then(function (r) {
      if (r.status === 401) { window.location.href = BASE + '/login.php?timeout=1'; return null; }
      return r.json();
    }).then(function (data) {
      if (!data) return;
      var answer = data.answer || data.error || '';
      if (!answer || answer.indexOf("didn't understand") !== -1) {
        var topic = bestTopic(t);
        if (topic) return reply(topic.a, topic.go, topic.i);
        return reply('I did not catch that. ' + helpText(), null, 'fa-circle-question');
      }
      reply(answer, null, 'fa-chart-simple');
      if (data.navigate) setTimeout(function () { window.location.href = data.navigate; }, 900);
      if (data.action === 'stop') stopListening();
      if (data.action === 'start') startListening();
    }).catch(function () {
      reply('Network problem. Check your connection and try again.', null, 'fa-wifi');
    });
  }

  /* ---------- voice ---------- */
  var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
  var rec = null, listening = false;

  function setMic(on) {
    mic.classList.toggle('on', on);
    mic.setAttribute('aria-pressed', on ? 'true' : 'false');
  }

  function startListening() {
    if (!SR) { statusEl.textContent = 'Voice is not supported in this browser. Use Chrome or Edge.'; return; }
    if (listening) return;
    rec = new SR();
    rec.lang = navigator.language || 'en-US';
    rec.interimResults = false;
    rec.maxAlternatives = 1;
    rec.onresult = function (e) { var txt = e.results[0][0].transcript; statusEl.textContent = 'You said: ' + txt; handle(txt); };
    rec.onerror = function (e) {
      listening = false; setMic(false);
      statusEl.textContent = e.error === 'not-allowed'
        ? 'Microphone is blocked. Allow it in the browser settings.'
        : 'I could not hear you. Tap the microphone to try again.';
    };
    rec.onend = function () { listening = false; setMic(false); if (statusEl.textContent === 'Listening…') statusEl.textContent = 'Tap the microphone and speak.'; };
    try { rec.start(); listening = true; setMic(true); statusEl.textContent = 'Listening…'; }
    catch (e) { statusEl.textContent = 'Could not start the microphone. Tap to try again.'; }
  }

  function stopListening() {
    if (rec && listening) { try { rec.stop(); } catch (e) { /* ignore */ } }
    listening = false; setMic(false);
  }

  /* ---------- UI ---------- */
  function renderChips() {
    chips.innerHTML = '';
    CHIPS.forEach(function (c) {
      var b = document.createElement('button');
      b.type = 'button';
      var ic = document.createElement('i');
      ic.className = 'fa-solid ' + c.ico;
      b.appendChild(ic);
      b.appendChild(document.createTextNode(' ' + c.label));
      b.addEventListener('click', function () { handle(c.q); });
      chips.appendChild(b);
    });
  }

  function openPanel(m) {
    mode = m;
    menu.hidden = true;
    panel.hidden = false;
    fab.setAttribute('aria-expanded', 'true');
    titleEl.textContent = m === 'voice' ? 'Voice command' : 'Chatbot';
    voiceBar.hidden = m !== 'voice';
    if (log.childElementCount === 0) {
      reply(m === 'voice'
        ? 'Tap the microphone and say a command, such as "open tenants" or "how many occupied stalls".'
        : 'Hi! Ask me how something works, open a page, or ask for a count. You can also tap a topic below.',
        null, 'fa-robot', false);
    }
    renderChips();
    setTimeout(function () { input.focus(); }, 50);
  }

  function closePanel() {
    stopListening();
    panel.hidden = true;
    fab.setAttribute('aria-expanded', 'false');
    if (window.speechSynthesis) window.speechSynthesis.cancel();
  }

  fab.addEventListener('click', function () {
    if (!panel.hidden) return closePanel();
    menu.hidden = !menu.hidden;
    fab.setAttribute('aria-expanded', menu.hidden ? 'false' : 'true');
  });
  menu.querySelectorAll('button[data-mode]').forEach(function (b) {
    b.addEventListener('click', function () { openPanel(b.getAttribute('data-mode')); });
  });
  document.getElementById('astClose').addEventListener('click', closePanel);
  mic.addEventListener('click', function () { listening ? stopListening() : startListening(); });
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var v = input.value.trim();
    if (!v) return;
    input.value = '';
    handle(v);
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !panel.hidden) closePanel(); });
})();
