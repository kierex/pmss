// Global helpers
document.querySelectorAll('.modal').forEach(m => {
  m.addEventListener('click', e => { if (e.target === m) m.classList.remove('show'); });
});

/**
 * Modal helper functions - call these to open/close modals
 */
window.Modal = {
  open: function(id) {
    const modal = document.getElementById(id);
    if (modal) {
      modal.classList.add('show');
      // Focus first input for accessibility
      const input = modal.querySelector('input, select, textarea');
      if (input) setTimeout(() => input.focus(), 100);
    }
  },
  close: function(id) {
    const modal = document.getElementById(id);
    if (modal) modal.classList.remove('show');
  },
  closeAll: function() {
    document.querySelectorAll('.modal.show').forEach(m => m.classList.remove('show'));
  }
};

// Close modals on Escape key
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') Modal.closeAll();
});

// Initialize any modals with data-modal-open triggers
document.addEventListener('DOMContentLoaded', () => {
  // Add click handlers for buttons with data-modal-open attribute
  document.querySelectorAll('[data-modal-open]').forEach(btn => {
    btn.addEventListener('click', () => {
      const modalId = btn.getAttribute('data-modal-open');
      Modal.open(modalId);
    });
  });
  
  // Add click handlers for modal close buttons
  document.querySelectorAll('.modal .btn-secondary, .modal .ast-x, .modal [data-modal-close]').forEach(btn => {
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      const modal = btn.closest('.modal');
      if (modal) Modal.close(modal.id);
    });
  });
});

/**
 * Live feed: polls ajax/logs-feed.php and hands each NEW row to opts.render(row).
 *   opts.type      feed name (audit | security | backups | activity)
 *   opts.container element that holds the rows (tbody or ul)
 *   opts.render    function(row) -> element to insert at the top
 *   opts.max       maximum rows kept in the container
 *   opts.interval  poll interval in ms (default 5000)
 * Pauses while the tab is hidden. Redirects to the login page if the session ended.
 * Rows are always built with textContent, so log text can never inject HTML.
 */
function startLiveFeed(opts) {
  const box = opts.container;
  if (!box) return;
  const base = (typeof BASE_URL !== 'undefined') ? BASE_URL : '';
  const max = opts.max || 200;
  const interval = opts.interval || 5000;
  let lastId = parseInt(box.dataset.lastId || '0', 10) || 0;
  let timer = null, busy = false;

  const dot = document.getElementById('liveStatus');
  const setStatus = (ok) => {
    if (!dot) return;
    dot.className = 'live-dot ' + (ok ? 'live-on' : 'live-off');
    dot.title = ok ? 'Live: updating automatically' : 'Reconnecting…';
  };

  async function poll() {
    if (busy || document.hidden) return;
    busy = true;
    try {
      const res = await fetch(base + '/ajax/logs-feed.php?type=' + encodeURIComponent(opts.type) +
                              '&after=' + lastId, { credentials: 'same-origin', cache: 'no-store' });
      if (res.status === 401) { window.location.href = base + '/login.php?timeout=1'; return; }
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const data = await res.json();
      (data.rows || []).forEach(row => {
        const el = opts.render(row);
        el.classList.add('row-new');
        const empty = box.querySelector('.empty');
        if (empty) (empty.closest('tr') || empty).remove();
        box.insertBefore(el, box.firstChild);
      });
      while (box.children.length > max) box.removeChild(box.lastChild);
      if (data.last_id > lastId) lastId = data.last_id;
      setStatus(true);
    } catch (e) {
      setStatus(false);
    } finally {
      busy = false;
    }
  }

  function start() { if (!timer) { poll(); timer = setInterval(poll, interval); } }
  function stop()  { clearInterval(timer); timer = null; }
  document.addEventListener('visibilitychange', () => { document.hidden ? stop() : start(); });
  start();
}

// Small DOM helpers for building rows safely
function liveTd(text) { const td = document.createElement('td'); td.textContent = (text === null || text === undefined || text === '') ? '—' : text; return td; }
function liveRow(cells) { const tr = document.createElement('tr'); cells.forEach(c => tr.appendChild(liveTd(c))); return tr; }