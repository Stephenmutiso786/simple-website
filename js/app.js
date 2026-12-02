(() => {
  'use strict';

  const STORE = 'returnpoint-static-v1';
  const API_ROOT = new URL('api/', document.baseURI);
  const seedItems = [
    { id: 'seed-1', ref: 'RP-24018', type: 'found', title: 'Blue water bottle', category: 'Other', location: 'Library study area', date: '2026-11-28', emoji: '🥤', publicDescription: 'Blue reusable bottle with a silver lid.', status: 'available' },
    { id: 'seed-2', ref: 'RP-24017', type: 'found', title: 'Scientific calculator', category: 'Electronics', location: 'Science Block, Room 12', date: '2026-11-27', emoji: '🧮', publicDescription: 'Black scientific calculator in a soft case.', status: 'available' },
    { id: 'seed-3', ref: 'RP-24016', type: 'found', title: 'Set of two keys', category: 'Keys', location: 'Cafeteria courtyard', date: '2026-11-26', emoji: '🔑', publicDescription: 'Two keys on a simple metal ring.', status: 'available' },
    { id: 'seed-4', ref: 'RP-24015', type: 'found', title: 'Student ID card', category: 'IDs & cards', location: 'Administration building', date: '2026-11-25', emoji: '💳', publicDescription: 'Student card handed in at reception. Name withheld.', status: 'available' },
    { id: 'seed-5', ref: 'RP-24014', type: 'found', title: 'Canvas shoulder bag', category: 'Bags', location: 'Sports hall entrance', date: '2026-11-24', emoji: '🎒', publicDescription: 'Olive canvas shoulder bag, safely held by the office.', status: 'available' },
    { id: 'seed-6', ref: 'RP-24013', type: 'found', title: 'Wireless earbuds case', category: 'Electronics', location: 'Lecture Theatre B', date: '2026-11-22', emoji: '🎧', publicDescription: 'White earbuds case with earbuds inside.', status: 'available' }
  ];

  const load = () => {
    try {
      const stored = JSON.parse(localStorage.getItem(STORE));
      if (stored && Array.isArray(stored.items)) return {
        items: stored.items, reports: stored.reports || [], handoffs: stored.handoffs || [],
        claims: stored.claims || [], messages: stored.messages || []
      };
    } catch (error) { /* Start with the example records if browser storage is unavailable. */ }
    const initial = { items: seedItems, reports: [], handoffs: [], claims: [], messages: [] };
    save(initial);
    return initial;
  };
  let db = load();
  function save(next = db) {
    db = next;
    try { localStorage.setItem(STORE, JSON.stringify(db)); }
    catch (error) { notify('Browser storage is unavailable. Changes may not be saved.'); }
  }
  function esc(value) {
    return String(value ?? '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
  }
  function dateText(value) {
    if (!value) return 'Date not set';
    const parsed = new Date(`${value}T12:00:00`);
    return Number.isNaN(parsed.getTime()) ? esc(value) : new Intl.DateTimeFormat('en', { day: 'numeric', month: 'short', year: 'numeric' }).format(parsed);
  }
  function makeId(prefix) { return `${prefix}-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 7)}`; }
  function makeRef() { return `RP-${String(Date.now()).slice(-6)}`; }
  function byNewest(a, b) { return String(b.date || b.created || '').localeCompare(String(a.date || a.created || '')); }
  function notify(message) {
    let toast = document.querySelector('.demo-toast');
    if (!toast) {
      toast = document.createElement('div');
      toast.className = 'demo-toast';
      toast.setAttribute('role', 'status');
      document.body.append(toast);
    }
    toast.textContent = message;
    clearTimeout(notify.timeout);
    notify.timeout = setTimeout(() => toast.remove(), 3600);
  }
  function categoryEmoji(category) {
    return ({ 'Electronics': '🎧', 'IDs & cards': '💳', 'Bags': '🎒', 'Keys': '🔑', 'Other': '✦' })[category] || '✦';
  }
  function statusPill(status) {
    const label = ({ available: 'Available', lost: 'Looking', returned: 'Returned', pending: 'Pending review', accepted: 'Verified', declined: 'Declined', open: 'Open', reviewed: 'Reviewed', approved: 'Approved', rejected: 'Declined' })[status] || status || 'Open';
    const className = ['pending', 'open', 'lost'].includes(status) ? 'status-pending' : status === 'returned' ? 'status-returned' : '';
    return `<span class="status-pill ${className}">${esc(label)}</span>`;
  }
  function addItem(values, status = 'available') {
    const item = {
      id: makeId('item'), ref: makeRef(), title: values.title.trim(), category: values.category,
      location: values.location.trim(), date: values.date, publicDescription: values.publicDescription.trim(),
      emoji: categoryEmoji(values.category), type: values.type || 'found', status
    };
    db.items.unshift(item);
    save();
    return item;
  }
  function wireHeader() {
    const toggle = document.querySelector('.menu-toggle');
    const nav = document.querySelector('.main-nav');
    toggle?.addEventListener('click', () => {
      const open = nav.classList.toggle('open');
      toggle.setAttribute('aria-expanded', String(open));
      toggle.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
    });
    document.querySelectorAll('[data-year]').forEach(node => { node.textContent = new Date().getFullYear(); });
  }
  function wireHome() {
    const list = document.querySelector('#home-recent');
    if (!list) return;
    const render = () => {
      const found = db.items.filter(item => item.status === 'available').sort(byNewest).slice(0, 4);
      list.innerHTML = found.length ? found.map(item => `<a class="recent-item" href="found-items.html"><span class="item-glyph">${esc(item.emoji || categoryEmoji(item.category))}</span><span class="recent-detail"><b>${esc(item.title)}</b><small>${(item.type || 'found') === 'lost' ? 'Lost notice' : 'Found'} · ${esc(item.location)} · ${dateText(item.date)}</small></span><span class="item-ref">Ref <b>${esc(item.ref)}</b></span></a>`).join('') : '<p class="empty-state">No open items are listed right now. Check again soon.</p>';
    };
    render();
    fetch(new URL('items', API_ROOT), { headers: { Accept: 'application/json' } }).then(response => response.ok ? response.json() : null).then(result => {
      if (Array.isArray(result?.items)) { db.items = result.items; render(); }
    }).catch(() => {});
  }
  function wireFound() {
    const grid = document.querySelector('#found-grid');
    if (!grid) return;
    const search = document.querySelector('#item-search');
    const category = document.querySelector('#category-filter');
    const type = document.querySelector('#type-filter');
    const count = document.querySelector('#results-count');
    const render = () => {
      const query = search.value.trim().toLowerCase();
      const categoryValue = category.value;
      const found = db.items.filter(item => item.status === 'available').filter(item => {
        const text = `${item.title} ${item.ref} ${item.category} ${item.location} ${item.publicDescription}`.toLowerCase();
        return (!query || text.includes(query)) && (categoryValue === 'all' || item.category === categoryValue) && (type.value === 'all' || (item.type || 'found') === type.value);
      }).sort(byNewest);
      count.textContent = `${found.length} ${found.length === 1 ? 'record' : 'records'} currently listed`;
      grid.innerHTML = found.length ? found.map(item => `<article class="found-card"><div class="found-card-top"><span class="found-art">${esc(item.emoji || categoryEmoji(item.category))}</span>${statusPill((item.type || 'found') === 'lost' ? 'lost' : item.status)}</div><p class="item-category">${esc(item.category)}<br><span class="record-type ${(item.type || 'found') === 'lost' ? 'lost' : ''}">${(item.type || 'found') === 'lost' ? 'Lost item notice' : 'Found item'}</span></p><h3>${esc(item.title)}</h3><p class="found-location">⌖ ${esc(item.location)}</p><p class="found-location">${esc(item.publicDescription)}</p><div class="found-card-bottom"><span>${dateText(item.date)} · <b>${esc(item.ref)}</b></span>${(item.type || 'found') === 'found' ? `<button type="button" data-claim="${esc(item.id)}">Request claim →</button>` : '<a href="contact.html">Contact the office</a>'}</div></article>`).join('') : '<p class="empty-state">No matching records. Try another search or <a href="report-lost.html">report your loss</a>.</p>';
    };
    search.addEventListener('input', render);
    category.addEventListener('change', render);
    type.addEventListener('change', render);
    grid.addEventListener('click', event => {
      const button = event.target.closest('[data-claim]');
      if (!button) return;
      const dialog = document.querySelector('#claim-dialog');
      document.querySelector('#claim-form [name="itemId"]').value = button.dataset.claim;
      if (dialog?.showModal) dialog.showModal(); else notify('Your browser does not support the claim dialog.');
    });
    document.querySelector('#claim-form')?.addEventListener('submit', event => {
      event.preventDefault();
      const values = Object.fromEntries(new FormData(event.currentTarget).entries());
      const item = db.items.find(record => record.id === values.itemId && record.status === 'available');
      if (!item) return notify('That item is no longer available. Refresh the register.');
      db.claims.unshift({ id: makeId('claim'), itemId: item.id, ref: item.ref, title: item.title, name: values.name.trim(), email: values.email.trim().toLowerCase(), proof: values.proof.trim(), status: 'pending', created: new Date().toISOString() });
      save(); event.currentTarget.reset(); document.querySelector('#claim-dialog').close();
      notify('Claim request saved in this browser. Bring your ID and proof to the office.');
    });
    render();
    fetch(new URL('items', API_ROOT), { headers: { Accept: 'application/json' } }).then(response => response.ok ? response.json() : null).then(result => {
      if (Array.isArray(result?.items)) { db.items = result.items; render(); }
    }).catch(() => {});
  }
  function wireReport() {
    document.querySelector('#report-form')?.addEventListener('submit', event => {
      event.preventDefault();
      const values = Object.fromEntries(new FormData(event.currentTarget).entries());
      db.reports.unshift({ id: makeId('report'), name: values.name.trim(), email: values.email.trim().toLowerCase(), title: values.title.trim(), category: values.category, date: values.date, location: values.location.trim(), details: values.details.trim(), status: 'open', created: new Date().toISOString() });
      save(); event.currentTarget.reset(); notify('Your lost-item report is saved in this browser.');
    });
  }
  function wireHandoff() {
    document.querySelector('#handoff-form')?.addEventListener('submit', event => {
      event.preventDefault();
      const values = Object.fromEntries(new FormData(event.currentTarget).entries());
      db.handoffs.unshift({ id: makeId('handoff'), finder: values.finder.trim(), email: values.email.trim().toLowerCase(), title: values.title.trim(), category: values.category, date: values.date, location: values.location.trim(), details: values.details.trim(), publicDescription: values.publicDescription.trim(), status: 'pending', created: new Date().toISOString() });
      save(); event.currentTarget.reset(); notify('Hand-in details saved for demo review. Please give the physical item to the office.');
    });
  }
  function wireContact() {
    document.querySelector('#contact-form')?.addEventListener('submit', event => {
      event.preventDefault();
      const values = Object.fromEntries(new FormData(event.currentTarget).entries());
      db.messages.unshift({ id: makeId('message'), name: values.name.trim(), email: values.email.trim().toLowerCase(), subject: values.subject, body: values.body.trim(), read: false, created: new Date().toISOString() });
      save(); event.currentTarget.reset(); notify('Message saved to this browser’s demo inbox.');
    });
  }
  function awardForCount(count) {
    if (count >= 5) return { title: 'ReturnPoint Champion', points: 50, threshold: 5 };
    if (count >= 3) return { title: 'Campus Helper', points: 25, threshold: 3 };
    if (count >= 1) return { title: 'Good Neighbor', points: 10, threshold: 1 };
    return null;
  }
  function wireDashboard() {
    const form = document.querySelector('#dashboard-form');
    const output = document.querySelector('#dashboard-results');
    if (!form || !output) return;
    form.addEventListener('submit', event => {
      event.preventDefault();
      const email = new FormData(event.currentTarget).get('email').trim().toLowerCase();
      const reports = db.reports.filter(row => row.email === email).sort(byNewest);
      const handoffs = db.handoffs.filter(row => row.email === email).sort(byNewest);
      const verified = handoffs.filter(row => row.status === 'accepted').length;
      const awards = [{ name: 'Good Neighbor', points: 10, at: 1 }, { name: 'Campus Helper', points: 25, at: 3 }, { name: 'ReturnPoint Champion', points: 50, at: 5 }];
      const activeAward = awardForCount(verified);
      output.innerHTML = `<div class="dashboard-section-title"><h3>Your progress</h3><span class="badge-inline">${verified} verified hand-in${verified === 1 ? '' : 's'}</span></div><div class="award-progress">${awards.map(award => `<article class="${verified >= award.at ? 'earned' : ''}"><b>${verified >= award.at ? '✦ ' : ''}${award.name}</b><small>${award.at} verified hand-in${award.at === 1 ? '' : 's'} · ${award.points} points</small></article>`).join('')}</div>${activeAward ? `<p class="form-disclaimer">Current milestone: <b>${activeAward.title}</b> · ${activeAward.points} recognition points. Demo milestones are calculated from hand-ins marked verified in this browser.</p>` : '<p class="form-disclaimer">No verified hand-ins yet. A hand-in counts only after office staff accept the physical item.</p>'}<div class="dashboard-section-title"><h3>Lost-item reports</h3><span class="badge-inline">${reports.length} saved</span></div><div class="activity-list">${reports.length ? reports.map(row => `<article class="activity-row"><div><b>${esc(row.title)} · ${esc(row.category)}</b><small>Last seen: ${esc(row.location)} · ${dateText(row.date)}</small></div>${statusPill(row.status)}</article>`).join('') : '<div class="empty-state">No lost-item reports found for this email in this browser.</div>'}</div><div class="dashboard-section-title"><h3>Hand-in activity</h3><span class="badge-inline">${handoffs.length} saved</span></div><div class="activity-list">${handoffs.length ? handoffs.map(row => `<article class="activity-row"><div><b>${esc(row.title)} · ${esc(row.category)}</b><small>Handed in near ${esc(row.location)} · ${dateText(row.date)}</small></div>${statusPill(row.status)}</article>`).join('') : '<div class="empty-state">No hand-ins found for this email in this browser.</div>'}</div>`;
    });
  }
  function table(headers, rows) {
    if (!rows.length) return '<p class="empty-state">Nothing in this queue yet.</p>';
    return `<table class="admin-table"><thead><tr>${headers.map(head => `<th>${esc(head)}</th>`).join('')}</tr></thead><tbody>${rows.join('')}</tbody></table>`;
  }
  let activeTab = 'handoffs';
  function adminStats() {
    const target = document.querySelector('#admin-stats');
    if (!target) return;
    const open = db.items.filter(item => item.status === 'available').length;
    const returned = db.items.filter(item => item.status === 'returned').length;
    const pending = db.handoffs.filter(row => row.status === 'pending').length + db.claims.filter(row => row.status === 'pending').length;
    const reports = db.reports.filter(row => row.status === 'open').length;
    target.innerHTML = [['Available items', open], ['Items returned', returned], ['Review queue', pending], ['Open reports', reports]].map(([label, value]) => `<article class="stat-card"><span>${label}</span><b>${value}</b></article>`).join('');
  }
  function adminRender() {
    const panel = document.querySelector('#admin-panel');
    if (!panel) return;
    const action = (label, name, id, extra = '') => `<button class="mini-action ${extra}" type="button" data-action="${name}" data-id="${esc(id)}">${label}</button>`;
    if (activeTab === 'handoffs') {
      const rows = db.handoffs.map(row => `<tr><td><b>${esc(row.title)}</b><br>${esc(row.category)} · ${esc(row.location)}<br><small>${dateText(row.date)}</small></td><td>${esc(row.finder)}<br><small>${esc(row.email)}</small></td><td>${esc(row.details)}</td><td>${statusPill(row.status)}</td><td><div class="table-actions">${row.status === 'pending' ? action('Accept & list', 'accept-handoff', row.id) + action('Decline', 'decline-handoff', row.id, 'danger') : '—'}</div></td></tr>`);
      panel.innerHTML = table(['Hand-in', 'Finder', 'Staff notes', 'Status', 'Review'], rows);
    } else if (activeTab === 'claims') {
      const rows = db.claims.map(row => `<tr><td><b>${esc(row.ref)} · ${esc(row.title)}</b></td><td>${esc(row.name)}<br><small>${esc(row.email)}</small></td><td>${esc(row.proof)}</td><td>${statusPill(row.status)}</td><td><div class="table-actions">${row.status === 'pending' ? action('Approve return', 'approve-claim', row.id) + action('Decline', 'reject-claim', row.id, 'danger') : '—'}</div></td></tr>`);
      panel.innerHTML = table(['Item', 'Claimant', 'Ownership clue', 'Status', 'Decision'], rows);
    } else if (activeTab === 'reports') {
      const rows = db.reports.map(row => `<tr><td><b>${esc(row.title)}</b><br>${esc(row.category)} · ${dateText(row.date)}</td><td>${esc(row.name)}<br><small>${esc(row.email)}</small></td><td>${esc(row.location)}<br>${esc(row.details)}</td><td>${statusPill(row.status)}</td><td>${row.status === 'open' ? action('Mark reviewed', 'review-report', row.id) : '—'}</td></tr>`);
      panel.innerHTML = table(['Lost item', 'Owner', 'Details', 'Status', 'Action'], rows);
    } else if (activeTab === 'messages') {
      const rows = db.messages.map(row => `<tr><td><b>${esc(row.subject)}</b><br><small>${dateText(row.created.slice(0, 10))}</small></td><td>${esc(row.name)}<br><small>${esc(row.email)}</small></td><td>${esc(row.body)}</td><td>${row.read ? 'Read' : '<span class="badge-inline">New</span>'}</td><td>${row.read ? '—' : action('Mark read', 'read-message', row.id)}</td></tr>`);
      panel.innerHTML = table(['Topic', 'From', 'Message', 'Status', 'Action'], rows);
    } else {
      const rows = db.items.map(row => `<tr><td><b>${esc(row.ref)} · ${esc(row.title)}</b><br>${esc(row.category)}</td><td>${esc(row.location)}<br><small>${dateText(row.date)}</small></td><td>${esc(row.publicDescription)}</td><td>${statusPill(row.status)}</td><td><div class="table-actions">${action('Edit', 'edit-item', row.id)}${action('Delete', 'delete-item', row.id, 'danger')}</div></td></tr>`);
      panel.innerHTML = table(['Register item', 'Found near', 'Public description', 'Status', 'Manage'], rows);
    }
    adminStats();
  }
  function adminAction(action, id) {
    if (action === 'accept-handoff') {
      const handoff = db.handoffs.find(row => row.id === id && row.status === 'pending');
      if (!handoff) return notify('This hand-in has already been reviewed.');
      if (!confirm(`Confirm the physical hand-in was checked by staff, then add “${handoff.title}” to the register?`)) return;
      const item = addItem({ title: handoff.title, category: handoff.category, location: handoff.location, date: handoff.date, publicDescription: handoff.publicDescription });
      handoff.status = 'accepted'; handoff.itemId = item.id; handoff.ref = item.ref;
      save(); notify(`Hand-in verified in this demo. Register reference ${item.ref}.`);
    } else if (action === 'decline-handoff') {
      const handoff = db.handoffs.find(row => row.id === id && row.status === 'pending');
      if (!handoff || !confirm(`Decline the pending hand-in from ${handoff.finder}?`)) return;
      handoff.status = 'declined'; save(); notify('Hand-in marked declined in the local demo.');
    } else if (action === 'approve-claim' || action === 'reject-claim') {
      const claim = db.claims.find(row => row.id === id && row.status === 'pending');
      if (!claim) return notify('This claim has already been reviewed.');
      const item = db.items.find(row => row.id === claim.itemId);
      const approve = action === 'approve-claim';
      if (approve && (!item || item.status !== 'available')) return notify('The item is no longer available to return.');
      if (!confirm(approve ? `Confirm the owner was verified in person for ${claim.ref}?` : `Decline this claim for ${claim.ref}?`)) return;
      claim.status = approve ? 'approved' : 'rejected';
      if (approve) item.status = 'returned';
      save(); notify(approve ? 'Claim approved and item marked returned.' : 'Claim declined in this local demo.');
    } else if (action === 'review-report') {
      const report = db.reports.find(row => row.id === id && row.status === 'open');
      if (report) { report.status = 'reviewed'; save(); notify('Report marked as reviewed.'); }
    } else if (action === 'read-message') {
      const message = db.messages.find(row => row.id === id);
      if (message) { message.read = true; save(); notify('Message marked as read.'); }
    } else if (action === 'delete-item') {
      const item = db.items.find(row => row.id === id);
      if (!item || !confirm(`Delete ${item.ref} · ${item.title} from this browser’s register?`)) return;
      db.items = db.items.filter(row => row.id !== id); save(); notify('Item deleted from this browser.');
    } else if (action === 'edit-item') {
      const item = db.items.find(row => row.id === id);
      if (!item) return;
      const title = prompt('Update the public item name:', item.title);
      if (title === null) return;
      const description = prompt('Update the public-safe description:', item.publicDescription);
      if (description === null) return;
      if (title.trim().length < 2 || !description.trim()) return notify('Add a title and public description.');
      item.title = title.trim(); item.publicDescription = description.trim(); save(); notify('Register item updated.');
    }
    adminRender();
  }
  function csvCell(value) {
    let text = String(value ?? '').replace(/[\r\n]+/g, ' ');
    if (/^[=+@\-]/.test(text)) text = `'${text}`;
    return `"${text.replace(/"/g, '""')}"`;
  }
  function exportItems() {
    const lines = [['Reference', 'Item', 'Category', 'Found near', 'Date', 'Status'], ...db.items.map(row => [row.ref, row.title, row.category, row.location, row.date, row.status])].map(row => row.map(csvCell).join(',')).join('\r\n');
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob([lines], { type: 'text/csv;charset=utf-8' }));
    link.download = 'returnpoint-found-items.csv';
    link.click(); setTimeout(() => URL.revokeObjectURL(link.href), 1000);
  }
  function wireAdmin() {
    if (!document.querySelector('#admin-panel')) return;
    document.querySelectorAll('.admin-tab').forEach(button => button.addEventListener('click', () => {
      activeTab = button.dataset.tab;
      document.querySelectorAll('.admin-tab').forEach(tab => { const selected = tab === button; tab.classList.toggle('active', selected); tab.setAttribute('aria-selected', String(selected)); });
      adminRender();
    }));
    document.querySelector('#admin-panel').addEventListener('click', event => {
      const button = event.target.closest('[data-action]');
      if (button) adminAction(button.dataset.action, button.dataset.id);
    });
    document.querySelector('#admin-item-form').addEventListener('submit', event => {
      event.preventDefault();
      const values = Object.fromEntries(new FormData(event.currentTarget).entries());
      const item = addItem(values);
      event.currentTarget.reset(); adminRender(); notify(`Found item added to the register as ${item.ref}.`);
    });
    document.querySelector('#export-csv').addEventListener('click', exportItems);
    adminRender();
  }

  wireHeader();
  wireHome();
  wireFound();
  wireReport();
  wireHandoff();
  wireContact();
  wireDashboard();
})();
