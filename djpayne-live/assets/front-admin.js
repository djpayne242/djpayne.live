/* DJ Payne Live — front-end admin (/dj-admin/) */
(function () {
  'use strict';
  var B = window.DJP_FA, app = document.getElementById('fa-app');
  var S = null; // state from the server
  var dirty = { form: false, faq: false };
  var view = { tab: 'products', q: '', kind: '', cat: '' };
  var KINDS = { package: 'Package', service: 'Service', addon: 'Add-on' };

  /* ---------- helpers ---------- */
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function money(n) { n = +n || 0; var s = Math.abs(n).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','); return (n < 0 ? '-' : '') + (S ? S.currency : '$') + s.replace(/\.00$/, ''); }
  function num(n) { return String(Math.round((+n || 0) * 100) / 100); }
  function $(sel, root) { return (root || document).querySelector(sel); }
  function $$(sel, root) { return [].slice.call((root || document).querySelectorAll(sel)); }
  function api(path, method, body, isForm) {
    var opt = { method: method || 'GET', credentials: 'same-origin', headers: { 'X-WP-Nonce': B.nonce } };
    if (body && !isForm) { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(body); }
    if (isForm) opt.body = body;
    return fetch(B.rest + path, opt).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (!r.ok) { var e = new Error((j && j.message) || ('Something went wrong (' + r.status + ')')); e.status = r.status; throw e; }
        return j;
      });
    });
  }
  function toast(msg, bad) {
    var t = document.createElement('div'); t.className = 'fa-toast' + (bad ? ' bad' : ''); t.textContent = msg;
    $('.fa-toasts').appendChild(t); setTimeout(function () { t.classList.add('out'); }, 2600); setTimeout(function () { t.remove(); }, 3100);
  }
  function fail(e) { toast(e.message || 'Could not save — please try again.', true); if (e.status === 401 || e.status === 403) setTimeout(function () { location.reload(); }, 1500); }
  function freshView() { var o = $('#fa-view'), v = document.createElement('div'); v.id = 'fa-view'; o.replaceWith(v); return v; }
  function catLabel(it) { return it.parent ? it.parent + ' › ' + it.cat : (it.cat || ''); }
  function priceLabel(it) {
    if (it.kind === 'package') return money(it.price) + ' · ' + num(it.included_hours) + ' hrs';
    if (it.unit === 'hour') return money(it.price) + ' / hr' + (it.min_hours ? ' · min ' + num(it.min_hours) : '');
    return money(it.price) + (it.price_note ? ' ' + it.price_note : '');
  }
  function catOptions(sel, none) {
    return '<option value="0">' + (none || 'No category') + '</option>' + S.categories.map(function (c) {
      return '<option value="' + c.id + '"' + (+sel === c.id ? ' selected' : '') + '>' + (c.depth ? '\u00a0\u00a0\u00a0↳ ' : '') + esc(c.name) + '</option>';
    }).join('');
  }
  function sw(name, on, label, hint) {
    return '<label class="fa-sw"><input type="checkbox" name="' + name + '"' + (on ? ' checked' : '') + '><i></i><span><b>' + esc(label) + '</b>' + (hint ? '<small>' + esc(hint) + '</small>' : '') + '</span></label>';
  }

  /* ---------- tabs ---------- */
  function setTab(t) {
    if (!/^(products|categories|form|faq)$/.test(t)) t = 'products';
    view.tab = t;
    $$('.fa-tabs a').forEach(function (a) { a.classList.toggle('on', a.dataset.tab === t); });
    render();
  }
  window.addEventListener('hashchange', function () { setTab(location.hash.slice(1)); });
  window.addEventListener('beforeunload', function (e) { if (dirty.form || dirty.faq) { e.preventDefault(); e.returnValue = ''; } });

  function render() {
    if (!S) return;
    var stats = '<div class="fa-stats"><div><small>Confirmed upcoming</small><b>' + S.stats.upcoming + '</b></div><div><small>Awaiting payment</small><b>' + S.stats.waiting + '</b></div><div><small>Outstanding</small><b>' + money(S.stats.owed) + '</b></div>' +
      '<a class="fa-stat-link" href="' + esc(B.links.newInvoice) + '">+ New invoice</a></div>';
    var warn = S.payReady ? '' : '<div class="fa-warn">Card payments are not switched on yet. <a href="' + esc(B.links.payments) + '">Turn on a payment method in WooCommerce →</a></div>';
    app.innerHTML = stats + warn + '<div id="fa-view"></div>';
    ({ products: renderProducts, categories: renderCategories, form: renderForm, faq: renderFaq })[view.tab]();
  }

  /* =================== PRODUCTS =================== */
  function visibleItems() {
    var q = view.q.toLowerCase();
    return S.items.filter(function (it) {
      if (view.kind && it.kind !== view.kind) return false;
      if (view.cat && it.cat_id !== +view.cat && it.parent_id !== +view.cat) return false;
      if (q && (it.title + ' ' + catLabel(it) + ' ' + it.short).toLowerCase().indexOf(q) < 0) return false;
      return true;
    });
  }
  function renderProducts() {
    var v = freshView();
    var chips = [['', 'All'], ['package', 'Packages'], ['service', 'Services'], ['addon', 'Add-ons']].map(function (k) {
      return '<button type="button" class="fa-chip' + (view.kind === k[0] ? ' on' : '') + '" data-kind="' + k[0] + '">' + k[1] + ' <em>' + (k[0] ? S.items.filter(function (i) { return i.kind === k[0]; }).length : S.items.length) + '</em></button>';
    }).join('');
    v.innerHTML = '<div class="fa-head"><div><h1>Products &amp; packages</h1><p>Packages, services and add-ons customers can book. Changes show on the site right away.</p></div><button class="fa-btn red" data-act="add">+ Add item</button></div>' +
      '<div class="fa-tools"><div class="fa-chips">' + chips + '</div><div class="fa-filters"><input type="search" class="fa-in" placeholder="Search…" value="' + esc(view.q) + '" data-f="q"><select class="fa-in" data-f="cat">' + catOptions(view.cat, 'All categories') + '</select></div></div>' +
      '<div class="fa-list" id="fa-items"></div>';
    var list = $('#fa-items'), items = visibleItems();
    if (!items.length) list.innerHTML = '<div class="fa-empty">No items here yet. <button class="fa-btn" data-act="add">Add one</button></div>';
    items.forEach(function (it, i) {
      var row = document.createElement('div'); row.className = 'fa-row' + (it.active ? '' : ' off'); row.dataset.id = it.id;
      row.innerHTML = '<div class="fa-move"><button type="button" data-mv="-1" aria-label="Move up"' + (i === 0 ? ' disabled' : '') + '>▲</button><button type="button" data-mv="1" aria-label="Move down"' + (i === items.length - 1 ? ' disabled' : '') + '>▼</button></div>' +
        '<div class="fa-thumb"' + (it.image ? ' style="background-image:url(' + esc(it.image) + ')"' : '') + '></div>' +
        '<button type="button" class="fa-row-main" data-act="edit"><b>' + esc(it.title) + (it.featured ? ' <span class="fa-tag red">★ Highlighted</span>' : '') + (it.active ? '' : ' <span class="fa-tag">Hidden</span>') + '</b>' +
        '<span class="fa-meta"><span class="fa-tag k-' + it.kind + '">' + KINDS[it.kind] + '</span>' + (catLabel(it) ? '<span>' + esc(catLabel(it)) + '</span>' : '') + '</span></button>' +
        '<div class="fa-price">' + esc(priceLabel(it)) + '</div>' +
        '<label class="fa-sw sm" title="Show on site"><input type="checkbox" data-act="toggle"' + (it.active ? ' checked' : '') + '><i></i></label>' +
        '<button type="button" class="fa-btn sm" data-act="edit">Edit</button>';
      list.appendChild(row);
    });
    v.addEventListener('click', function (e) {
      var b = e.target.closest('[data-kind]'); if (b) { view.kind = b.dataset.kind; renderProducts(); return; }
      if (e.target.closest('[data-act=add]')) { openItem(null); return; }
      var row = e.target.closest('.fa-row'); if (!row) return;
      var it = S.items.filter(function (x) { return x.id === +row.dataset.id; })[0];
      if (e.target.closest('[data-act=edit]')) openItem(it);
      var mv = e.target.closest('[data-mv]'); if (mv) moveItem(it, +mv.dataset.mv);
    });
    v.addEventListener('change', function (e) {
      if (e.target.dataset.act === 'toggle') {
        var row = e.target.closest('.fa-row'), it = S.items.filter(function (x) { return x.id === +row.dataset.id; })[0];
        var data = Object.assign({}, it, { active: e.target.checked }); delete data.image_id;
        api('item', 'POST', data).then(function (r) { replaceItem(r.item); toast(it.title + (e.target.checked ? ' is now showing on the site' : ' is now hidden')); renderProducts(); }).catch(function (er) { e.target.checked = !e.target.checked; fail(er); });
      }
      if (e.target.dataset.f === 'cat') { view.cat = e.target.value; renderProducts(); }
    });
    var qi = $('[data-f=q]', v); qi.addEventListener('input', function () { view.q = qi.value; var pos = qi.selectionStart; renderProducts(); var n = $('[data-f=q]'); n.focus(); n.setSelectionRange(pos, pos); });
  }
  function replaceItem(it) { if (!it) return; var i = S.items.findIndex(function (x) { return x.id === it.id; }); if (i > -1) S.items[i] = it; else S.items.push(it); S.items.sort(function (a, b) { return a.order - b.order; }); }
  function moveItem(it, dir) {
    var vis = visibleItems(), i = vis.indexOf(it), other = vis[i + dir]; if (!other) return;
    var all = S.items.slice(), a = all.indexOf(it), b = all.indexOf(other);
    all.splice(a, 1); all.splice(all.indexOf(other) + (dir > 0 ? 1 : 0), 0, it);
    all.forEach(function (x, n) { x.order = (n + 1) * 10; }); S.items = all; renderProducts();
    api('items/order', 'POST', { ids: all.map(function (x) { return x.id; }) }).then(function () { toast('Order saved'); }).catch(fail);
  }

  /* item editor */
  function openItem(it) {
    var isNew = !it;
    it = it || { id: 0, title: '', kind: view.kind || 'service', unit: 'event', price: '', min_hours: 0, included_hours: 4, extra_hour: 175, max_qty: 1, price_note: '', badge: '', featured: 0, short: '', description: '', features: [], cat_id: +view.cat || 0, image: '', image_id: 0, active: true };
    var m = document.createElement('div'); m.className = 'fa-modal';
    m.innerHTML = '<form class="fa-sheet" novalidate><div class="fa-sheet-hd"><h2>' + (isNew ? 'Add item' : 'Edit ' + esc(it.title)) + '</h2><button type="button" class="fa-x" data-act="close" aria-label="Close">×</button></div><div class="fa-sheet-bd">' +
      '<div class="fa-grid">' +
      '<label class="w2">Name<input class="fa-in" name="title" value="' + esc(it.title) + '" required placeholder="e.g. Platinum Wedding Package"></label>' +
      '<label>Type<select class="fa-in" name="kind">' + Object.keys(KINDS).map(function (k) { return '<option value="' + k + '"' + (it.kind === k ? ' selected' : '') + '>' + KINDS[k] + (k === 'package' ? ' (bundle with hours)' : k === 'service' ? ' (DJ, MC, booths…)' : ' (effects, lighting…)') + '</option>'; }).join('') + '</select></label>' +
      '<label>Category<select class="fa-in" name="cat_id">' + catOptions(it.cat_id) + '</select><small><a href="#categories" data-act="close">Manage categories</a></small></label>' +
      '<label class="p-unit">How it\'s charged<select class="fa-in" name="unit"><option value="event"' + (it.unit !== 'hour' ? ' selected' : '') + '>Flat price per event</option><option value="hour"' + (it.unit === 'hour' ? ' selected' : '') + '>Per hour of the event</option></select></label>' +
      '<label>Price (' + esc(S.currency) + ')<input class="fa-in" name="price" type="number" min="0" step="0.01" inputmode="decimal" value="' + esc(it.price) + '" required></label>' +
      '<label class="p-hour">Minimum hours<input class="fa-in" name="min_hours" type="number" min="0" step="0.5" value="' + esc(it.min_hours) + '"></label>' +
      '<label class="p-pkg">Hours included<input class="fa-in" name="included_hours" type="number" min="0" step="0.5" value="' + esc(it.included_hours) + '"></label>' +
      '<label class="p-pkg">Extra hour price (' + esc(S.currency) + ')<input class="fa-in" name="extra_hour" type="number" min="0" step="0.01" value="' + esc(it.extra_hour) + '"></label>' +
      '<label class="p-flat">Max quantity a customer can pick<input class="fa-in" name="max_qty" type="number" min="1" max="50" value="' + esc(it.max_qty) + '"></label>' +
      '<label class="p-flat">Price note <small>(optional, e.g. "15x15 floor")</small><input class="fa-in" name="price_note" value="' + esc(it.price_note) + '"></label>' +
      '<div class="fa-preview w2"></div>' +
      '<label class="w2">Short description <small>(shown on cards)</small><input class="fa-in" name="short" maxlength="200" value="' + esc(it.short) + '"></label>' +
      '<label class="w2 p-pkgf">What\'s included <small>(one per line)</small><textarea class="fa-in" name="features" rows="5">' + esc((it.features || []).join('\n')) + '</textarea></label>' +
      '<label class="w2">Full description <small>(optional)</small><textarea class="fa-in" name="description" rows="3">' + esc(it.description) + '</textarea></label>' +
      '<label class="p-pkgf">Badge <small>(optional, e.g. "Most popular")</small><input class="fa-in" name="badge" value="' + esc(it.badge) + '"></label>' +
      '<div class="p-pkgf fa-swbox">' + sw('featured', +it.featured, 'Highlight this package', 'Shown with a red border and button') + '</div>' +
      '<div class="w2 fa-photo"><div class="fa-photo-img"' + (it.image ? ' style="background-image:url(' + esc(it.image) + ')"' : '') + '>' + (it.image ? '' : '<span>No photo</span>') + '</div><div><b>Photo</b><p>Use a wide photo (landscape works best).</p><label class="fa-btn sm">Upload photo<input type="file" accept="image/*" hidden name="photo"></label> <button type="button" class="fa-btn sm ghost" data-act="nophoto"' + (it.image_id ? '' : ' hidden') + '>Use default photo</button></div></div>' +
      '<div class="w2 fa-swbox">' + sw('active', it.active, 'Show on the website', 'Turn off to hide it from customers without deleting it') + '</div>' +
      '</div></div><div class="fa-sheet-ft">' + (isNew ? '' : '<button type="button" class="fa-btn ghost danger" data-act="delete">Delete</button><button type="button" class="fa-btn ghost" data-act="dup">Duplicate</button>') + '<span class="fa-sp"></span><button type="button" class="fa-btn ghost" data-act="close">Cancel</button><button class="fa-btn red" type="submit">' + (isNew ? 'Add item' : 'Save changes') + '</button></div></form>';
    document.body.appendChild(m); document.body.classList.add('fa-noscroll');
    var f = $('form', m), imageId = it.image_id || 0, imageChanged = false;
    function sync() {
      var k = f.kind.value, unit = k === 'package' ? 'event' : f.unit.value;
      $$('.p-unit', f).forEach(function (e) { e.hidden = k === 'package'; });
      $$('.p-hour', f).forEach(function (e) { e.hidden = !(k !== 'package' && unit === 'hour'); });
      $$('.p-pkg', f).forEach(function (e) { e.hidden = k !== 'package'; });
      $$('.p-flat', f).forEach(function (e) { e.hidden = !(k !== 'package' && unit === 'event'); });
      $$('.p-pkgf', f).forEach(function (e) { e.hidden = k !== 'package'; });
      var p = +f.price.value || 0, txt;
      if (k === 'package') txt = money(p) + ' for ' + num(f.included_hours.value) + ' hours, then ' + money(f.extra_hour.value) + ' per extra hour';
      else if (unit === 'hour') txt = money(p) + ' per hour' + (+f.min_hours.value ? ' (minimum ' + num(f.min_hours.value) + ' hrs = ' + money(p * f.min_hours.value) + ')' : '');
      else txt = money(p) + (f.price_note.value ? ' ' + f.price_note.value : '') + ' per event' + (+f.max_qty.value > 1 ? ' — customers can pick up to ' + f.max_qty.value : '');
      $('.fa-preview', f).innerHTML = 'Customers will see: <b>' + esc(txt) + '</b>';
    }
    f.addEventListener('input', sync); f.addEventListener('change', sync); sync();
    function close() { m.remove(); document.body.classList.remove('fa-noscroll'); }
    m.addEventListener('click', function (e) {
      if (e.target === m || e.target.closest('[data-act=close]')) { close(); return; }
      if (e.target.closest('[data-act=nophoto]')) { imageId = 0; imageChanged = true; $('.fa-photo-img', f).style.backgroundImage = ''; $('.fa-photo-img', f).innerHTML = '<span>Default photo</span>'; e.target.hidden = true; }
      if (e.target.closest('[data-act=delete]')) {
        if (!confirm('Delete "' + it.title + '"? It will be removed from the site. (Past invoices keep their lines.)')) return;
        api('item/' + it.id, 'DELETE').then(function () { S.items = S.items.filter(function (x) { return x.id !== it.id; }); close(); renderProducts(); toast('Deleted'); }).catch(fail);
      }
      if (e.target.closest('[data-act=dup]')) {
        api('item/' + it.id + '/duplicate', 'POST').then(function (r) { replaceItem(r.item); close(); renderProducts(); toast('Copy created (hidden until you switch it on)'); openItem(r.item); }).catch(fail);
      }
    });
    f.photo.addEventListener('change', function () {
      var file = f.photo.files[0]; if (!file) return;
      var box = $('.fa-photo-img', f); box.innerHTML = '<span>Uploading…</span>';
      var fd = new FormData(); fd.append('file', file);
      api('upload', 'POST', fd, true).then(function (r) { imageId = r.id; imageChanged = true; box.innerHTML = ''; box.style.backgroundImage = 'url(' + r.url + ')'; $('[data-act=nophoto]', f).hidden = false; toast('Photo uploaded — remember to save'); })
        .catch(function (e) { box.innerHTML = '<span>Upload failed</span>'; fail(e); });
      f.photo.value = '';
    });
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!f.title.value.trim()) { f.title.focus(); toast('Give the item a name.', true); return; }
      if (f.price.value === '' || +f.price.value < 0) { f.price.focus(); toast('Enter a price.', true); return; }
      var d = {
        id: it.id, title: f.title.value.trim(), kind: f.kind.value, cat_id: +f.cat_id.value, unit: f.unit.value, price: +f.price.value,
        min_hours: +f.min_hours.value, included_hours: +f.included_hours.value, extra_hour: +f.extra_hour.value, max_qty: +f.max_qty.value,
        price_note: f.price_note.value, short: f.short.value, features: f.features.value.split('\n'), description: f.description.value,
        badge: f.badge.value, featured: f.featured.checked, active: f.active.checked
      };
      if (imageChanged || isNew) d.image_id = imageId;
      var btn = $('[type=submit]', f); btn.disabled = true; btn.textContent = 'Saving…';
      api('item', 'POST', d).then(function (r) { replaceItem(r.item); close(); renderProducts(); toast(isNew ? 'Item added' : 'Saved'); })
        .catch(function (er) { btn.disabled = false; btn.textContent = isNew ? 'Add item' : 'Save changes'; fail(er); });
    });
    setTimeout(function () { (isNew ? f.title : f.price).focus(); }, 50);
  }

  /* =================== CATEGORIES =================== */
  function renderCategories() {
    var v = freshView(), mains = S.categories.filter(function (c) { return !c.depth; });
    v.innerHTML = '<div class="fa-head"><div><h1>Categories</h1><p>Group your services and add-ons into categories and subcategories. The booking form and Services page show them in this order.</p></div></div>' +
      '<form class="fa-card fa-addcat"><input class="fa-in" name="name" placeholder="New category name, e.g. Lighting" required><select class="fa-in" name="parent"><option value="0">Main category</option>' + mains.map(function (c) { return '<option value="' + c.id + '">Subcategory of ' + esc(c.name) + '</option>'; }).join('') + '</select><button class="fa-btn red">Add</button></form>' +
      '<div class="fa-list" id="fa-cats"></div>';
    var list = $('#fa-cats');
    if (!S.categories.length) list.innerHTML = '<div class="fa-empty">No categories yet.</div>';
    S.categories.forEach(function (c) {
      var sibs = S.categories.filter(function (x) { return x.depth === c.depth && x.parent === c.parent; }), i = sibs.indexOf(c);
      var used = S.items.filter(function (it) { return it.cat_id === c.id; }).length;
      var row = document.createElement('div'); row.className = 'fa-row fa-cat' + (c.depth ? ' sub' : ''); row.dataset.id = c.id;
      row.innerHTML = '<div class="fa-move"><button type="button" data-mv="-1"' + (i === 0 ? ' disabled' : '') + ' aria-label="Move up">▲</button><button type="button" data-mv="1"' + (i === sibs.length - 1 ? ' disabled' : '') + ' aria-label="Move down">▼</button></div>' +
        '<div class="fa-row-main"><input class="fa-in fa-catname" value="' + esc(c.name) + '" aria-label="Category name"><span class="fa-meta"><span>' + (c.depth ? 'Subcategory' : 'Main category') + ' · ' + used + ' item' + (used === 1 ? '' : 's') + '</span></span></div>' +
        '<select class="fa-in fa-catparent" aria-label="Parent"><option value="0">Main category</option>' + mains.filter(function (p) { return p.id !== c.id; }).map(function (p) { return '<option value="' + p.id + '"' + (c.parent === p.id ? ' selected' : '') + '>Under ' + esc(p.name) + '</option>'; }).join('') + '</select>' +
        '<button type="button" class="fa-btn sm ghost danger" data-act="del">Delete</button>';
      list.appendChild(row);
    });
    $('.fa-addcat', v).addEventListener('submit', function (e) {
      e.preventDefault(); var f = e.target;
      api('category', 'POST', { name: f.name.value, parent: +f.parent.value }).then(function (r) { S.categories = r.categories; renderCategories(); toast('Category added'); }).catch(fail);
    });
    list.addEventListener('change', function (e) {
      var row = e.target.closest('.fa-cat'); if (!row) return;
      var id = +row.dataset.id;
      api('category', 'POST', { id: id, name: $('.fa-catname', row).value, parent: +$('.fa-catparent', row).value })
        .then(function (r) { S.categories = r.categories; refreshItems().then(renderCategories); toast('Category saved'); }).catch(function (er) { fail(er); renderCategories(); });
    });
    list.addEventListener('click', function (e) {
      var row = e.target.closest('.fa-cat'); if (!row) return;
      var c = S.categories.filter(function (x) { return x.id === +row.dataset.id; })[0];
      if (e.target.closest('[data-act=del]')) {
        if (!confirm('Delete category "' + c.name + '"? Its items move ' + (c.parent ? 'up to the main category' : 'to "No category"') + (c.depth ? '' : ' and its subcategories become main categories') + '.')) return;
        api('category/' + c.id, 'DELETE').then(function (r) { S.categories = r.categories; S.items = r.items; renderCategories(); toast('Category deleted'); }).catch(fail);
      }
      var mv = e.target.closest('[data-mv]');
      if (mv) {
        var sibs = S.categories.filter(function (x) { return x.depth === c.depth && x.parent === c.parent; }), i = sibs.indexOf(c), j = i + +mv.dataset.mv;
        if (!sibs[j]) return; var t = sibs[i]; sibs[i] = sibs[j]; sibs[j] = t;
        var order = []; // rebuild full order: mains, then children of each
        var mainsNow = c.depth ? S.categories.filter(function (x) { return !x.depth; }) : sibs;
        mainsNow.forEach(function (p) { order.push(p.id); (c.depth && p.id === c.parent ? sibs : S.categories.filter(function (x) { return x.parent === p.id; })).forEach(function (k) { order.push(k.id); }); });
        S.categories.forEach(function (x) { if (order.indexOf(x.id) < 0) order.push(x.id); });
        api('categories/order', 'POST', { ids: order }).then(function (r) { S.categories = r.categories; refreshItems().then(renderCategories); }).catch(fail);
      }
    });
  }
  function refreshItems() { return api('state').then(function (r) { S.items = r.items; S.categories = r.categories; }); }

  /* =================== BOOKING FORM =================== */
  function renderForm() {
    var v = freshView(), s = S.settings;
    function inp(name, label, type, extra, hint) { return '<label>' + esc(label) + (hint ? ' <small>' + esc(hint) + '</small>' : '') + '<input class="fa-in" name="' + name + '" type="' + (type || 'text') + '" value="' + esc(s[name]) + '" ' + (extra || '') + '></label>'; }
    function area(name, label, rows, hint) { return '<label class="w2">' + esc(label) + (hint ? ' <small>' + esc(hint) + '</small>' : '') + '<textarea class="fa-in" name="' + name + '" rows="' + (rows || 3) + '">' + esc(s[name]) + '</textarea></label>'; }
    v.innerHTML = '<div class="fa-head"><div><h1>Booking form</h1><p>Control what customers fill in, deposits, discounts and which dates can be booked.</p></div><a class="fa-btn" href="' + esc(B.links.book) + '" target="_blank" rel="noopener">Preview form ↗</a></div>' +
      '<form id="fa-form" class="fa-cards" novalidate>' +
      '<section class="fa-card"><h2>Form fields</h2><div class="fa-grid">' +
      '<div class="w2 fa-swbox">' + sw('f_guests', +s.f_guests, 'Ask for number of guests') + sw('f_venue', +s.f_venue, 'Ask for venue and address') + sw('f_address_req', +s.f_address_req, 'Address is required', 'Only when venue & address is on') + sw('f_notes', +s.f_notes, 'Show "Anything we should know?" notes box') + '</div>' +
      area('event_types', 'Event types', 6, '(one per line — shown in the Event type menu)') + area('form_intro', 'Message at the top of the form', 2, '(optional, e.g. a holiday special)') + '</div></section>' +
      '<section class="fa-card"><h2>Deposits, discounts &amp; tax</h2><div class="fa-grid">' +
      '<div class="w2 fa-swbox">' + sw('deposit_on', +s.deposit_on, 'Let customers pay a deposit to secure the date') + '</div>' + inp('deposit_pct', 'Deposit %', 'number', 'min="1" max="99"') + inp('due_days', 'Invoice due after (days)', 'number', 'min="0"') +
      '<div class="w2 fa-swbox">' + sw('newclient_on', +s.newclient_on, 'Offer a new-client discount') + '</div>' + inp('newclient_pct', 'New-client discount %', 'number', 'min="0" max="100"') + '<span></span>' +
      '<div class="w2 fa-swbox">' + sw('tax_on', +s.tax_on, 'Add tax to bookings') + '</div>' + inp('tax_label', 'Tax name') + inp('tax_pct', 'Tax %', 'number', 'min="0" max="100" step="0.01"') + '</div></section>' +
      '<section class="fa-card"><h2>Availability</h2><div class="fa-grid">' + inp('per_day', 'Bookings per day', 'number', 'min="1"', '(a date closes once this many are paid)') + inp('min_notice_days', 'Minimum notice (days)', 'number', 'min="0"') +
      '<div class="w2"><b class="fa-lbl">Blocked dates</b><p class="fa-hint">Days you are not taking bookings.</p><div class="fa-dates" id="fa-dates"></div><div class="fa-adddate"><input type="date" class="fa-in" id="fa-newdate"><button type="button" class="fa-btn sm" id="fa-adddate">Block date</button></div></div></div></section>' +
      '<section class="fa-card"><h2>Terms &amp; messages</h2><div class="fa-grid">' + area('terms', 'Booking terms', 4, '(customers must agree; shown on invoices)') + area('thanks', 'Message on paid invoices', 2) + '</div></section>' +
      '<section class="fa-card"><h2>Business details</h2><div class="fa-grid">' + inp('business_name', 'Business name') + inp('business_phone', 'Phone') + inp('business_email', 'Email', 'email') + inp('notify_email', 'Send booking alerts to', 'email') + area('business_addr', 'Address (on invoices)', 2) + inp('invoice_prefix', 'Invoice number prefix', 'text', 'maxlength="8"') + '</div></section>' +
      '<div class="fa-savebar"><span class="fa-dirty">Unsaved changes</span><button class="fa-btn red" type="submit">Save booking form</button></div></form>';
    var blocked = S.blocked.slice();
    function drawDates() {
      $('#fa-dates').innerHTML = blocked.length ? blocked.map(function (d) { return '<span class="fa-datechip">' + esc(new Date(d + 'T12:00:00').toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' })) + '<button type="button" data-d="' + d + '" aria-label="Unblock">×</button></span>'; }).join('') : '<span class="fa-hint">No blocked dates.</span>';
    }
    drawDates();
    var f = $('#fa-form');
    function mark() { dirty.form = true; f.classList.add('is-dirty'); }
    f.addEventListener('input', mark); f.addEventListener('change', mark);
    $('#fa-adddate').addEventListener('click', function () { var d = $('#fa-newdate').value; if (d && blocked.indexOf(d) < 0) { blocked.push(d); blocked.sort(); drawDates(); mark(); } $('#fa-newdate').value = ''; });
    $('#fa-dates').addEventListener('click', function (e) { var b = e.target.closest('[data-d]'); if (b) { blocked = blocked.filter(function (x) { return x !== b.dataset.d; }); drawDates(); mark(); } });
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var out = {};
      $$('input[name], textarea[name]', f).forEach(function (el) { out[el.name] = el.type === 'checkbox' ? (el.checked ? 1 : 0) : el.value; });
      var btn = $('[type=submit]', f); btn.disabled = true; btn.textContent = 'Saving…';
      api('settings', 'POST', { settings: out, blocked: blocked }).then(function (r) {
        S.settings = r.settings; S.blocked = r.blocked; dirty.form = false; f.classList.remove('is-dirty'); toast('Booking form saved');
      }).catch(fail).then(function () { btn.disabled = false; btn.textContent = 'Save booking form'; });
    });
  }

  /* =================== FAQ =================== */
  function renderFaq() {
    var v = freshView();
    var items = S.faq.map(function (x) { return { q: x.q, a: x.a }; });
    v.innerHTML = '<div class="fa-head"><div><h1>FAQ page</h1><p>Questions and answers shown on your FAQ page (the first 6 also appear on the Services page).</p></div><a class="fa-btn" href="' + esc(B.links.faq) + '" target="_blank" rel="noopener">View FAQ page ↗</a></div>' +
      '<form id="fa-faq" novalidate><div class="fa-list" id="fa-qs"></div><button type="button" class="fa-btn" data-act="addq">+ Add question</button>' +
      '<div class="fa-savebar"><span class="fa-dirty">Unsaved changes</span><button class="fa-btn red" type="submit">Save FAQ</button></div></form>';
    var f = $('#fa-faq'), list = $('#fa-qs');
    function draw() {
      list.innerHTML = items.length ? '' : '<div class="fa-empty">No questions yet.</div>';
      items.forEach(function (it, i) {
        var c = document.createElement('div'); c.className = 'fa-card fa-q'; c.dataset.i = i;
        c.innerHTML = '<div class="fa-q-hd"><span class="fa-q-n">' + (i + 1) + '</span><div class="fa-move row"><button type="button" data-mv="-1"' + (i === 0 ? ' disabled' : '') + ' aria-label="Move up">▲</button><button type="button" data-mv="1"' + (i === items.length - 1 ? ' disabled' : '') + ' aria-label="Move down">▼</button></div><button type="button" class="fa-btn sm ghost danger" data-act="delq">Delete</button></div>' +
          '<label>Question<input class="fa-in" data-k="q" value="' + esc(it.q) + '" placeholder="e.g. Do you bring your own equipment?"></label><label>Answer<textarea class="fa-in" data-k="a" rows="3">' + esc(it.a) + '</textarea></label>';
        list.appendChild(c);
      });
    }
    draw();
    function mark() { dirty.faq = true; f.classList.add('is-dirty'); }
    list.addEventListener('input', function (e) { var c = e.target.closest('.fa-q'); if (c && e.target.dataset.k) { items[+c.dataset.i][e.target.dataset.k] = e.target.value; mark(); } });
    f.addEventListener('click', function (e) {
      if (e.target.closest('[data-act=addq]')) { items.push({ q: '', a: '' }); draw(); mark(); var all = $$('.fa-q [data-k=q]'); all[all.length - 1].focus(); return; }
      var c = e.target.closest('.fa-q'); if (!c) return; var i = +c.dataset.i;
      if (e.target.closest('[data-act=delq]')) { if (items[i].q && !confirm('Delete this question?')) return; items.splice(i, 1); draw(); mark(); }
      var mv = e.target.closest('[data-mv]'); if (mv) { var j = i + +mv.dataset.mv; var t = items[i]; items[i] = items[j]; items[j] = t; draw(); mark(); }
    });
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var btn = $('[type=submit]', f); btn.disabled = true; btn.textContent = 'Saving…';
      api('faq', 'POST', { items: items }).then(function (r) { S.faq = r.faq; items = r.faq.map(function (x) { return { q: x.q, a: x.a }; }); draw(); dirty.faq = false; f.classList.remove('is-dirty'); toast('FAQ saved'); })
        .catch(fail).then(function () { btn.disabled = false; btn.textContent = 'Save FAQ'; });
    });
  }

  /* ---------- start ---------- */
  $$('.fa-tabs a').forEach(function (a) {
    a.addEventListener('click', function (e) {
      if ((dirty.form && view.tab === 'form') || (dirty.faq && view.tab === 'faq')) { if (!confirm('You have unsaved changes. Leave without saving?')) { e.preventDefault(); return; } dirty.form = dirty.faq = false; }
    });
  });
  api('state').then(function (r) { S = r; setTab(location.hash.slice(1) || 'products'); })
    .catch(function (e) { app.innerHTML = '<div class="fa-empty">Could not load: ' + esc(e.message) + ' <button class="fa-btn" onclick="location.reload()">Try again</button></div>'; });
})();
