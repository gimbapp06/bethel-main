// ── BethelGen Portal - Frontend JS ──────────────────────────

const API = 'api/index.php';

// ── Utility ─────────────────────────────────────────────────
const $ = id => document.getElementById(id);
const qs = sel => document.querySelector(sel);
const qsa = sel => document.querySelectorAll(sel);

function showAlert(container, type, msg) {
  const icons = { success:'✔', error:'✖', info:'ℹ', warn:'⚠' };
  const el = document.createElement('div');
  el.className = `alert alert-${type}`;
  el.innerHTML = `<span>${icons[type]||'•'}</span> ${msg}`;
  const c = typeof container === 'string' ? $(container) : container;
  if (c) { c.innerHTML = ''; c.appendChild(el); setTimeout(()=>el.remove(), 4000); }
}

async function api(action, data={}) {
  try {
    const res = await fetch(API, {
      method: 'POST',
      headers: {'Content-Type':'application/json'},
      body: JSON.stringify({action, ...data})
    });
    return await res.json();
  } catch(e) {
    return {success:false, error:'Network error: '+e.message};
  }
}

// ── Session helpers ──────────────────────────────────────────
function getSession() {
  try { return JSON.parse(sessionStorage.getItem('bgUser') || 'null'); } catch { return null; }
}
function setSession(u) { sessionStorage.setItem('bgUser', JSON.stringify(u)); }
function clearSession() { sessionStorage.removeItem('bgUser'); }

// ── Auth Guard ───────────────────────────────────────────────
function requireAuth(role) {
  const u = getSession();
  if (!u) { window.location.href = 'index.html'; return null; }
  if (role && u.role !== role) { window.location.href = u.role==='admin' ? 'admin.html' : 'portal.html'; return null; }
  return u;
}

// ── Tab system ───────────────────────────────────────────────
function initTabs(groupClass) {
  qsa(`.${groupClass} .tab-btn`).forEach(btn => {
    btn.addEventListener('click', () => {
      const pane = btn.dataset.tab;
      qsa(`.${groupClass} .tab-btn`).forEach(b=>b.classList.remove('active'));
      qsa(`.${groupClass} .tab-pane`).forEach(p=>p.classList.remove('active'));
      btn.classList.add('active');
      const p = document.getElementById(pane);
      if (p) p.classList.add('active');
    });
  });
}

// ── Modal system ─────────────────────────────────────────────
function openModal(id) { $(id).classList.add('open'); }
function closeModal(id) { $(id).classList.remove('open'); }
qsa('.modal-overlay').forEach(m => {
  m.addEventListener('click', e => { if(e.target===m) m.classList.remove('open'); });
});
qsa('.modal-close').forEach(btn => {
  btn.addEventListener('click', () => btn.closest('.modal-overlay').classList.remove('open'));
});

// ── Notification bell ────────────────────────────────────────
function initNotifBell() {
  const bell = $('notifBell');
  const drop = $('notifDrop');
  if (!bell) return;
  bell.addEventListener('click', e => { e.stopPropagation(); drop.classList.toggle('open'); });
  document.addEventListener('click', () => drop && drop.classList.remove('open'));
}

// ── Search/Filter helper ─────────────────────────────────────
function filterTable(tableId, query, colIndexes) {
  const rows = qsa(`#${tableId} tbody tr`);
  const q = query.toLowerCase();
  rows.forEach(row => {
    const text = colIndexes.map(i => row.cells[i]?.textContent||'').join(' ').toLowerCase();
    row.style.display = text.includes(q) ? '' : 'none';
  });
}

// ── Date helpers ─────────────────────────────────────────────
function today() { return new Date().toISOString().split('T')[0]; }
function fmtDate(d) { if(!d) return '—'; return new Date(d).toLocaleDateString('en-PH',{year:'numeric',month:'short',day:'numeric'}); }

// ── Sidebar active link ──────────────────────────────────────
function initSidebarActive() {
  const cur = window.location.hash || '#dashboard';
  qsa('.sidebar a').forEach(a => {
    a.classList.toggle('active', a.getAttribute('href')===cur || (cur==='#dashboard' && a.getAttribute('href')==='#dashboard'));
  });
}

// ── Upload zone ──────────────────────────────────────────────
function initUploadZone(zoneId, inputId, listId) {
  const zone = $(zoneId); if(!zone) return;
  const input = $(inputId);
  const list  = $(listId);
  zone.addEventListener('click', () => input.click());
  zone.addEventListener('dragover', e => { e.preventDefault(); zone.style.borderColor='var(--gold)'; });
  zone.addEventListener('dragleave', () => zone.style.borderColor='');
  zone.addEventListener('drop', e => {
    e.preventDefault(); zone.style.borderColor='';
    renderFiles(e.dataTransfer.files, list);
  });
  input && input.addEventListener('change', () => renderFiles(input.files, list));
}
function renderFiles(files, list) {
  if (!list) return;
  Array.from(files).forEach(f => {
    const ext = f.name.split('.').pop().toUpperCase();
    const item = document.createElement('div');
    item.className = 'file-item';
    item.innerHTML = `<span class="file-icon">📄</span><span>${f.name}</span><span class="text-muted" style="margin-left:auto">${ext} · ${(f.size/1024).toFixed(1)} KB</span>`;
    list.appendChild(item);
  });
}

// ── Print report ─────────────────────────────────────────────
function printReport() { window.print(); }

console.log('BethelGen Portal JS loaded');
