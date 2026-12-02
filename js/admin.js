(() => {
  const workspace = document.querySelector('#admin-workspace');
  if (!workspace) return;
  const loading = document.querySelector('#admin-loading');
  const panel = document.querySelector('#admin-panel');
  const form = document.querySelector('#admin-item-form');
  const message = document.querySelector('#admin-message');
  const apiUrl = path => new URL(path.replace(/^\/?api\//, ''), new URL('api/', document.baseURI));
  let csrfToken = '';
  let items = [];

  const esc = value => String(value ?? '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
  const dateLabel = value => {
    if (!value) return '—';
    const date = new Date(`${value}T12:00:00`);
    return Number.isNaN(date.getTime()) ? esc(value) : new Intl.DateTimeFormat('en', { day: 'numeric', month: 'short', year: 'numeric' }).format(date);
  };
  const statusLabel = item => item.status === 'returned' ? 'Returned' : item.type === 'lost' ? 'Published' : 'Available';
  function notice(text, error = false) {
    message.textContent = text;
    message.classList.toggle('error', error);
    message.hidden = !text;
  }
  async function api(path, options = {}) {
    const headers = new Headers(options.headers || {});
    headers.set('Accept', 'application/json');
    if (options.body) headers.set('Content-Type', 'application/json');
    if (options.method && options.method !== 'GET' && csrfToken) headers.set('X-CSRF-Token', csrfToken);
    const response = await fetch(apiUrl(path), { ...options, headers, credentials: 'same-origin' });
    const result = await response.json().catch(() => ({}));
    if (response.status === 401) {
      window.location.replace('admin-login.html');
      throw new Error('Your staff session ended. Please sign in again.');
    }
    if (!response.ok) throw new Error(result.error || `Request failed (${response.status}).`);
    return result;
  }
  function render() {
    const active = items.filter(item => item.status === 'available');
    const found = items.filter(item => item.type === 'found' && item.status === 'available').length;
    const lost = items.filter(item => item.type === 'lost' && item.status === 'available').length;
    const returned = items.filter(item => item.status === 'returned').length;
    document.querySelector('#admin-stats').innerHTML = [
      ['Available', active.length], ['Listed as found', found], ['Listed as lost', lost], ['Returned', returned]
    ].map(([label, count]) => `<article class="stat-card"><span>${label}</span><b>${count}</b></article>`).join('');
    panel.innerHTML = active.length || returned ? `<table class="admin-table"><thead><tr><th>Type / reference</th><th>Item</th><th>Category</th><th>Location &amp; date</th><th>Status</th><th>Manage</th></tr></thead><tbody>${items.map(item => `<tr><td><span class="record-type ${item.type === 'lost' ? 'lost' : ''}">${item.type === 'lost' ? 'Lost' : 'Found'}</span><br><small>${esc(item.ref)}</small></td><td><b>${esc(item.title)}</b><br><small>${esc(item.publicDescription)}</small></td><td>${esc(item.category)}</td><td>${esc(item.location)}<br><small>${dateLabel(item.date)}</small></td><td><span class="status-pill ${item.status === 'returned' ? 'status-returned' : ''}">${statusLabel(item)}</span></td><td><div class="table-actions">${item.status === 'available' && item.type === 'found' ? `<button class="mini-action" data-action="returned" data-id="${esc(item.id)}" type="button">Mark returned</button>` : ''}<button class="mini-action" data-action="edit" data-id="${esc(item.id)}" type="button">Edit</button><button class="mini-action danger" data-action="delete" data-id="${esc(item.id)}" type="button">Delete</button></div></td></tr>`).join('')}</tbody></table>` : '<p class="empty-state">No items yet. Add a lost or found item using the form below.</p>';
  }
  async function loadItems() {
    const result = await api('/api/admin/items');
    items = result.items || [];
    render();
  }
  async function start() {
    try {
      const session = await api('/api/admin/session');
      if (!session.authenticated) return window.location.replace('admin-login.html');
      csrfToken = session.csrfToken || '';
      if (loading) loading.hidden = true;
      workspace.hidden = false;
      await loadItems();
    } catch (error) {
      if (!message.hidden) return;
      if (loading) loading.innerHTML = `<p class="empty-state">${esc(error.message)} <a href="admin-login.html">Go to staff sign in</a>.</p>`;
    }
  }
  form?.addEventListener('submit', async event => {
    event.preventDefault();
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    try {
      const payload = Object.fromEntries(new FormData(form).entries());
      await api('/api/admin/items', { method: 'POST', body: JSON.stringify(payload) });
      form.reset(); notice('Item posted to the shared campus register.');
      await loadItems();
    } catch (error) { notice(error.message, true); }
    finally { button.disabled = false; }
  });
  panel?.addEventListener('click', async event => {
    const button = event.target.closest('[data-action]');
    if (!button) return;
    const item = items.find(row => String(row.id) === button.dataset.id);
    if (!item) return;
    try {
      if (button.dataset.action === 'delete') {
        if (!confirm(`Delete ${item.ref} · ${item.title} from the shared register?`)) return;
        await api(`/api/admin/items/${encodeURIComponent(item.id)}`, { method: 'DELETE' });
      } else if (button.dataset.action === 'returned') {
        if (!confirm(`Mark ${item.ref} as returned to its owner?`)) return;
        await api(`/api/admin/items/${encodeURIComponent(item.id)}`, { method: 'PATCH', body: JSON.stringify({ status: 'returned' }) });
      } else {
        const title = prompt('Item name:', item.title);
        if (title === null) return;
        const description = prompt('Public-safe description:', item.publicDescription);
        if (description === null) return;
        const location = prompt('Location:', item.location);
        if (location === null) return;
        await api(`/api/admin/items/${encodeURIComponent(item.id)}`, { method: 'PATCH', body: JSON.stringify({ title, publicDescription: description, location }) });
      }
      notice('Register updated.'); await loadItems();
    } catch (error) { notice(error.message, true); }
  });
  document.querySelector('#admin-logout')?.addEventListener('click', async () => {
    try { await api('/api/admin/logout', { method: 'POST', body: '{}' }); }
    catch (error) { notice(error.message, true); }
    window.location.replace('admin-login.html');
  });
  document.querySelector('#export-csv')?.addEventListener('click', () => {
    const rows = [['Reference', 'Type', 'Item', 'Category', 'Location', 'Date', 'Status'], ...items.map(item => [item.ref, item.type, item.title, item.category, item.location, item.date, item.status])];
    const content = rows.map(row => row.map(value => {
      let text = String(value ?? '').replace(/[\r\n]+/g, ' ');
      if (/^[=+@\-]/.test(text)) text = `'${text}`;
      return `"${text.replace(/"/g, '""')}"`;
    }).join(',')).join('\r\n');
    const url = URL.createObjectURL(new Blob([content], { type: 'text/csv;charset=utf-8' }));
    const link = Object.assign(document.createElement('a'), { href: url, download: 'returnpoint-items.csv' });
    link.click(); setTimeout(() => URL.revokeObjectURL(url), 1000);
  });
  start();
})();
