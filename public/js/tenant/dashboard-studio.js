/* MARKER-DASH-STUDIO — the Studio dashboard's behaviour.
 *
 * Motion runs once on load: blocks fade up as they reach the view, tile
 * colours spread and charts draw, numbers count up, queue rows below the fold
 * come in soft and sharpen, and the rental desk's header frosts once the page
 * scrolls (the dashboard's header no longer sticks; the top bar does).
 * Nothing moves for people whose device asks for less motion.
 *
 * The queue filters, the picked job's details, the multi-asset list, and a
 * quiet refresh every 30 seconds while the tab is in view (no motion, keeps
 * the picked job and filter).
 */
(function () {
  'use strict';
  var root = document.getElementById('sd');
  if (!root) return;
  // The dashboard draws whole, at once: nothing waits for a scroll to appear. The
  // rental desk (same file) keeps its reveal, unless the device asks for less motion.
  var lessMotion = !!(window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches);
  var reduce = lessMotion || root.classList.contains('sd-dash'); // no reveal-on-scroll; the dashboard's numbers still count up
  if (!reduce) document.documentElement.classList.add('sd-motion');

  function $(s, el) { return (el || document).querySelector(s); }
  function $$(s, el) { return Array.prototype.slice.call((el || document).querySelectorAll(s)); }
  function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
  function money(c) { return '$' + (c / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

  // ---------------------------------------------------------------- motion
  var pending = [];
  function markBelow() {
    if (reduce) return;
    $$('.sd-row').forEach(function (r) {
      if (r._seen) return;
      if (r.getBoundingClientRect().top > innerHeight * 0.92) { r.classList.add('sd-blur'); pending.push(r); } else { r._seen = 1; }
    });
  }
  function check() {
    var line = innerHeight * 0.85;
    $$('.sd-in:not(.is-in)').forEach(function (el) {
      if (el.getBoundingClientRect().top < line) {
        el.classList.add('is-in');
        $$('.sd-tile', el).forEach(function (t) { t.classList.add('is-in'); });
        if (el.classList.contains('sd-tile')) count(el);
      }
    });
    var lst = $('#sdList'), lb = lst ? lst.getBoundingClientRect().bottom : Infinity;
    pending = pending.filter(function (r) {
      // in view of the window AND of the list (the list scrolls on its own on desktop)
      if (r.getBoundingClientRect().top < Math.min(innerHeight * 0.92, lb - 8)) { r.classList.remove('sd-blur'); r._seen = 1; return false; }
      return true;
    });
    endCap();
    var head = $('#sdHead');
    // the dashboard's header no longer sticks (the top bar does); the rental desk's still frosts
    if (head) head.classList.toggle('frost', !root.classList.contains('sd-dash') && window.scrollY > 24 && innerWidth > 1023);
  }
  function count(tile) {
    $$('[data-count]', tile).forEach(function (el) {
      if (el._counted) return; el._counted = 1;
      var to = +el.dataset.count || 0, pre = el.dataset.pre || '', dec = +el.dataset.dec || 0, t0 = null, dur = lessMotion ? 0 : 900;
      function step(ts) {
        if (!t0) t0 = ts;
        var p = dur ? Math.min(1, (ts - t0) / dur) : 1;
        var v = to * (1 - Math.pow(1 - p, 3)); el.textContent = pre + (dec ? v.toFixed(dec) : Math.round(v).toLocaleString('en-US'));
        if (p < 1) requestAnimationFrame(step);
      }
      if (dur) { el.textContent = pre + (dec ? (0).toFixed(dec) : '0'); requestAnimationFrame(step); }
    });
  }
  // tiles are drawn inside .sd-tiles; each tile appears on its own delay
  $$('.sd-tile').forEach(function (t) { t.classList.add('sd-in'); });
  var raf = 0;
  addEventListener('scroll', function () { if (!raf) raf = requestAnimationFrame(function () { raf = 0; check(); hidePop(); }); }, { passive: true });
  addEventListener('resize', check);

  // ------------------------------------------------------------ queue + detail
  var data = [], filter = 'all', sel = 0;
  function readData() {
    var el = $('#sdQueue');
    try { data = el ? JSON.parse(el.textContent) : []; } catch (e) { data = []; }
  }
  function detail(i) {
    var box = $('#sdDetail'), r = data[i];
    if (!box) return;
    if (!r) { box.hidden = true; return; }
    box.hidden = false;
    box.classList.add('swap');
    setTimeout(function () {
      if (r.actions) { box.innerHTML = generic(r); box.classList.remove('swap'); sheetDress(); return; }
      var assetP = box.dataset.assetP || 'items';
      var h = '<h3>' + esc(r.who) + ' · ' + esc(r.title) + '<span>' + esc(r.number) + '</span></h3>';
      h += '<div class="sd-tags"><span>' + esc(r.late ? 'Late' : r.groupLabel) + '</span><span>Open ' + esc(r.age) + '</span>' +
        (r.due > 0 ? '<span>' + money(r.due) + ' due</span>' : (r.total > 0 ? '<span>Paid</span>' : '')) + '</div><dl class="sd-kv">';
      if (r.assets && r.assets.length > 1) {
        h += '<dt>' + esc(assetP.charAt(0).toUpperCase() + assetP.slice(1)) + '</dt><dd><ul class="sd-ul">' + r.assets.map(function (a) {
          return '<li>' + esc(a.name) + '<span>' + esc(a.services) + (a.when ? ' · ' + esc(a.when) : '') + '</span></li>';
        }).join('') + '</ul></dd>';
      }
      if (r.notes) h += '<dt>Notes</dt><dd>' + esc(r.notes) + '</dd>';
      if (r.total > 0) h += '<dt>Total</dt><dd>' + money(r.total) + (r.due > 0 && r.due < r.total ? ' · ' + money(r.due) + ' still due' : '') + '</dd>';
      if (r.phone) h += '<dt>Contact</dt><dd>' + esc(r.phone) + '</dd>';
      h += '</dl><div class="sd-act"><a class="ia-btn ia-btn--sm ia-btn--primary" href="' + esc(r.url) + '">Open appointment</a>';
      // MARKER-MESSAGE-COMPOSER: through the inbox when the shop has it; the phone's app otherwise
      if (r.msg && window.iaMessageOn) h += '<button type="button" class="ia-btn ia-btn--sm" data-ia-message="' + esc(JSON.stringify(r.msg)).replace(/"/g, '&quot;') + '">Message ' + esc(r.who.split(' ')[0]) + '</button>';
      else if (r.phone) h += '<a class="ia-btn ia-btn--sm" href="sms:' + esc(String(r.phone).replace(/[^\d+]/g, '')) + '">Text ' + esc(r.who.split(' ')[0]) + '</a>';
      if (r.customerUrl) h += '<a class="ia-btn ia-btn--sm" href="' + esc(r.customerUrl) + '">Customer</a>';
      if (r.group === 'ready' && box.dataset.canRegister === '1') h += '<a class="ia-btn ia-btn--sm" href="' + esc(box.dataset.registerUrl) + '">Ring up</a>';
      h += '</div>';
      box.innerHTML = h;
      box.classList.remove('swap');
      sheetDress();
    }, 110);
  }
  // a page that sends its own detail (tags, label/value pairs, actions) — the rental desk
  function generic(r) {
    var h = '<h3>' + esc(r.who) + (r.title ? ' · ' + esc(r.title) : '') + '<span>' + esc(r.number) + '</span></h3>';
    if (r.tags && r.tags.length) h += '<div class="sd-tags">' + r.tags.map(function (t) { return '<span>' + esc(t) + '</span>'; }).join('') + '</div>';
    h += '<dl class="sd-kv">';
    if (r.units && r.units.length) h += '<dt>' + (r.units.length > 1 ? 'Units' : 'Unit') + '</dt><dd><ul class="sd-ul">' + r.units.map(function (u) { return '<li>' + esc(u.name) + '<span>' + esc(u.note || '') + '</span></li>'; }).join('') + '</ul></dd>';
    (r.kv || []).forEach(function (p) { h += '<dt>' + esc(p[0]) + '</dt><dd>' + esc(p[1]) + '</dd>'; });
    h += '</dl><div class="sd-act">' + (r.actions || []).map(function (a) { return '<a class="ia-btn ia-btn--sm' + (a.primary ? ' ia-btn--primary' : '') + '" href="' + esc(a.url) + '">' + esc(a.label) + '</a>'; }).join('') + '</div>';
    return h;
  }
  function applyFilter() {
    var list = $('#sdList');
    if (!list) return;
    var shown = 0, firstShown = null;
    $$('.sd-row', list).forEach(function (row) {
      var on = filter === 'all' || (' ' + row.dataset.group + ' ').indexOf(' ' + filter + ' ') > -1;
      row.hidden = !on;
      if (on) { shown++; if (firstShown === null) firstShown = +row.dataset.i; }
    });
    var none = $('.sd-none', list); if (none) none.hidden = shown > 0;
    var end = $('.sd-end', list);
    if (end) {
      var b = $('.sd-seg button.on');
      var name = b ? b.textContent.replace(/\s*\d+\s*$/, '') : 'All';
      end.hidden = shown === 0;
      end.classList.remove('in');
      var word = end.dataset.word || 'jobs';
      end.querySelector('span').textContent = (filter === 'all' ? 'End of the list' : 'End of ' + name) + ' · ' + shown + ' ' + (shown === 1 ? word.replace(/s$/, '') : word);
      requestAnimationFrame(endCap);
    }
    if (typeof capAll === 'function') { capOpen.queue = false; capAll(); }
    var selRow = $('.sd-row[data-i="' + sel + '"]', list);
    if (!selRow || selRow.hidden) { if (inline()) unpick(); else if (firstShown !== null) pick(firstShown); else detail(-1); }
  }
  // "End of …" draws itself in once it comes into view, putting a full stop on the list
  function endCap() {
    var end = $('.sd-end'), lst = $('#sdList');
    if (!end || end.hidden || end.classList.contains('in')) return;
    if (reduce) { end.classList.add('in'); return; }
    var r = end.getBoundingClientRect(), lb = lst ? lst.getBoundingClientRect().bottom : innerHeight;
    if (r.top < Math.min(innerHeight, lb) - 4 && r.bottom > 0) end.classList.add('in');
  }
  // MARKER-UNIFIED-ADMIN: on a desktop the dashboard opens a job's details under its row, and a second click closes them
  function inline() { return root.classList.contains('sd-dash') && innerWidth >= 1024; }
  function unpick() { sel = -1; $$('.sd-row.sel').forEach(function (r) { r.classList.remove('sel'); }); detail(-1); }
  function pick(i, byHand) {
    if (byHand && inline() && i === sel) { unpick(); return; }
    sel = i;
    $$('.sd-row').forEach(function (r) { r.classList.toggle('sel', +r.dataset.i === i); });
    detail(i);
    placeDetail();
    if (byHand && isPhone()) sheet(true);
  }

  // ------------------------------------------- small screens (MARKER-STUDIO-SMALL)
  // The dashboard only (.sd-dash); the rental desk shares this file and keeps the details where they were.
  // Tablet: the picked job's details sit right under its row. Phone: they come up as a sheet when a job is tapped.
  var isDash = root.classList.contains('sd-dash'), sheetOpen = false, scrim = null;
  function isPhone() { return isDash && innerWidth <= 640; }
  function isTablet() { return isDash && innerWidth > 640 && innerWidth < 1024; }
  function placeDetail() {
    var box = $('#sdDetail'); if (!box || !isDash) return;
    var home = box.closest('.sd-queue') || $('.sd-queue'), row = $('.sd-row.sel');
    if ((isTablet() || inline()) && row && !row.hidden) { if (row.nextElementSibling !== box) row.after(box); }
    else if (home && box.parentElement !== home) { home.appendChild(box); }
  }
  function sheetDress() {
    var box = $('#sdDetail'); if (!box || !isDash || $('.sd-sheet-x', box)) return;
    var x = document.createElement('button'); x.type = 'button'; x.className = 'sd-sheet-x'; x.setAttribute('aria-label', 'Close'); x.textContent = '✕';
    box.appendChild(x);
  }
  function sheet(open) {
    var box = $('#sdDetail'); if (!box) return;
    sheetOpen = !!open && isPhone();
    if (!scrim) { scrim = document.createElement('div'); scrim.className = 'sd-scrim'; document.body.appendChild(scrim); scrim.addEventListener('click', function () { sheet(false); }); }
    box.classList.toggle('open', sheetOpen); scrim.classList.toggle('on', sheetOpen);
  }
  // phone: a long list stops at CAP rows, with one button for the rest. Used by the queue and by Today.
  // Rows already hidden (by a filter, or the done-earlier fold) don't count toward the ten.
  var CAP = 10, capOpen = {};
  function capList(box, rowSel, key, word) {
    if (!box || !isDash) return;
    var rows = $$(rowSel, box).filter(function (r) { return !r.hidden && !(r.classList.contains('done') && !box.classList.contains('all') && $('[data-sd-done]')); });
    $$(rowSel, box).forEach(function (r) { r.classList.remove('cap'); });
    var btn = box.parentElement.querySelector('.sd-capbtn[data-cap="' + key + '"]');
    var over = rows.length - CAP;
    if (over <= 0 || !isPhone()) { box.classList.remove('capped'); if (btn) btn.remove(); return; }
    rows.slice(CAP).forEach(function (r) { r.classList.add('cap'); });
    if (!btn) { btn = document.createElement('button'); btn.type = 'button'; btn.className = 'sd-capbtn'; btn.dataset.cap = key; box.after(btn); }
    var open = !!capOpen[key];
    box.classList.toggle('capped', !open);
    btn.textContent = open ? 'Show the first ' + CAP : 'Show all ' + rows.length + ' ' + word;
  }
  function capAll() { capList($('#sdList'), '.sd-row', 'queue', 'open'); capList($('.sd-rail .sd-tl'), '.sd-tl-r', 'today', 'today'); }
  // the day strip opens on the week that holds today
  function weekHome() {
    var g = $('[data-sd-week]'); if (!g || !g.offsetParent) return;
    var t = $('a.t', g); if (!t) return;
    var m = t; while (m && !m.classList.contains('mon')) m = m.previousElementSibling;
    m = m || g.firstElementChild;
    g.scrollLeft = Math.max(0, m.offsetLeft - g.offsetLeft - 12);
    weekLabel();
    if (!g._lbl) { g._lbl = 1; g.addEventListener('scroll', function () { if (!g._raf) g._raf = requestAnimationFrame(function () { g._raf = 0; weekLabel(); }); }, { passive: true }); }
  }
  // the heading over the strip names the month of the days in view
  function weekLabel() {
    var g = $('[data-sd-week]'), lb = $('[data-sd-week-label]'); if (!g || !lb) return;
    var left = g.getBoundingClientRect().left + 14, days = $$('a', g), hit = null;
    for (var i = 0; i < days.length; i++) { if (days[i].getBoundingClientRect().right > left + 60) { hit = days[i]; break; } }
    if (hit && hit.dataset.month && lb.textContent !== hit.dataset.month) lb.textContent = hit.dataset.month;
  }
  function headBar(open) {
    var bar = $('#sdHeadBar'), btn = $('[data-sd-view]'); if (!bar || !btn) return;
    bar.classList.toggle('open', open); btn.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
  document.addEventListener('click', function (e) {
    if (!isDash) return;
    if (e.target.closest('.sd-sheet-x')) { sheet(false); return; }
    var cb = e.target.closest('.sd-capbtn');
    if (cb) { capOpen[cb.dataset.cap] = !capOpen[cb.dataset.cap]; capAll(); return; }
    var done = e.target.closest('[data-sd-done]');
    if (done) {
      var tl = done.parentElement.querySelector('.sd-tl'); if (!tl) return;
      var all = tl.classList.toggle('all'), n = done.dataset.n;
      done.setAttribute('aria-expanded', all ? 'true' : 'false');
      done.textContent = all ? 'Hide the ' + n + ' done' : n + ' done earlier today · show';
      capAll();
      return;
    }
    var vb = e.target.closest('[data-sd-view]'), bar = $('#sdHeadBar');
    if (vb) { headBar(!(bar && bar.classList.contains('open'))); return; }
    if (bar && bar.classList.contains('open') && !e.target.closest('#sdHeadBar') && !e.target.closest('.ia-drawer, .rb-drawer, [role=dialog]')) headBar(false);
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { sheet(false); headBar(false); } });
  var smT = 0;
  addEventListener('resize', function () { clearTimeout(smT); smT = setTimeout(function () { placeDetail(); capAll(); if (!isPhone()) sheet(false); if (innerWidth > 640) headBar(false); }, 120); });
  setTimeout(capAll, 0);
  setTimeout(weekHome, 60);
  root.addEventListener('click', function (e) {
    var m = e.target.closest('.sd-multi');
    if (m) { e.preventDefault(); e.stopPropagation(); popFor === m ? hidePop() : showPop(m); return; }
    var b = e.target.closest('.sd-seg button');
    if (b) {
      filter = b.dataset.f;
      $$('.sd-seg button').forEach(function (x) { x.classList.toggle('on', x === b); });
      applyFilter();
      return;
    }
    var row = e.target.closest('.sd-row');
    if (row) pick(+row.dataset.i, true);
  });
  root.addEventListener('keydown', function (e) {
    var row = e.target.closest && e.target.closest('.sd-row');
    if (row && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); pick(+row.dataset.i, true); }
  });

  // ------------------------------------------------------- multi-asset list
  var pop = document.getElementById('sdPop'), popFor = null;
  function showPop(btn) {
    var list;
    try { list = JSON.parse(btn.dataset.assets || '[]'); } catch (e) { list = []; }
    if (!pop || !list.length) return;
    pop.innerHTML = '<h4>' + list.length + ' on this booking</h4>' + list.map(function (a) {
      return '<div><b>' + esc(a.name) + (a.when ? '<span>' + esc(a.when) + '</span>' : '') + '</b><small>' + esc(a.services) + '</small></div>';
    }).join('');
    pop.hidden = false;
    var r = btn.getBoundingClientRect(), w = pop.offsetWidth, hgt = pop.offsetHeight;
    pop.style.left = Math.max(8, Math.min(r.left, innerWidth - w - 8)) + 'px';
    pop.style.top = (r.bottom + 8 + hgt > innerHeight ? Math.max(8, r.top - hgt - 8) : r.bottom + 8) + 'px';
    popFor = btn;
  }
  function hidePop() { if (pop) { pop.hidden = true; pop.classList.remove('ny'); } popFor = null; }
  root.addEventListener('mouseover', function (e) { var m = e.target.closest('.sd-multi'); if (m && matchMedia('(hover: hover)').matches) showPop(m); });
  root.addEventListener('mouseout', function (e) { if (e.target.closest('.sd-multi') && matchMedia('(hover: hover)').matches) hidePop(); });
  root.addEventListener('focusin', function (e) { var m = e.target.closest('.sd-multi'); if (m) showPop(m); });
  root.addEventListener('focusout', function (e) { if (e.target.closest('.sd-multi')) hidePop(); });
  document.addEventListener('click', function (e) { if (popFor && !e.target.closest('.sd-multi')) hidePop(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') hidePop(); });

  // ------------------------------------------- Needs you strip (MARKER-STUDIO-NEEDS)
  // Desktop: one row; chips that don't fit fold into "+N more", which opens
  // the row out to wrap. Phones swipe the row instead (CSS). Hover shows what
  // a chip counts and which list it opens.
  function nyFit() {
    var ny = $('#sdNy'), rail = ny && $('.sd-ny-rail', ny);
    if (!rail) return;
    var chips = $$('a.sd-chip', rail), more = $('[data-ny-more]', rail), less = $('[data-ny-less]', rail);
    chips.forEach(function (c) { c.hidden = false; });
    more.hidden = true; less.hidden = true;
    if (innerWidth < 1024) return;
    if (isDash) {
      // a list on a desktop: the first five, then one row for the rest
      var top = 5;
      if (chips.length <= top) return;
      if (ny.classList.contains('open')) { less.hidden = false; return; }
      for (var k = top; k < chips.length; k++) chips[k].hidden = true;
      $('.n', more).textContent = '+' + (chips.length - top);
      more.hidden = false;
      return;
    }
    if (ny.classList.contains('open')) { less.hidden = false; return; }
    var w = rail.clientWidth, gap = 8, used = 0, cut = -1;
    more.hidden = false; var mw = more.offsetWidth + gap; more.hidden = true;
    for (var i = 0; i < chips.length; i++) {
      used += chips[i].offsetWidth + (i ? gap : 0);
      if (used + (i < chips.length - 1 ? mw : 0) > w) { cut = i; break; }
    }
    if (cut < 0) return;
    for (var j = cut; j < chips.length; j++) chips[j].hidden = true;
    $('.n', more).textContent = '+' + (chips.length - cut);
    more.hidden = false;
  }
  function nyShow() { var ny = $('#sdNy'); if (ny) ny.classList.add('on'); }
  root.addEventListener('click', function (e) {
    var ny = $('#sdNy');
    if (!ny) return;
    if (e.target.closest('[data-ny-more]')) { ny.classList.add('open'); nyFit(); var l = $('[data-ny-less]', ny); if (l) l.focus(); }
    else if (e.target.closest('[data-ny-less]')) { ny.classList.remove('open'); nyFit(); var m = $('[data-ny-more]', ny); if (m && !m.hidden) m.focus(); }
  });
  function nyPop(chip) {
    if (!pop || !chip.dataset.desc || inline()) return; // the list already says it
    pop.innerHTML = '<p>' + esc(chip.dataset.desc) + '</p><small>Opens ' + esc(chip.dataset.opens) + '</small>';
    pop.classList.add('ny');
    pop.hidden = false;
    var r = chip.getBoundingClientRect(), w = pop.offsetWidth;
    pop.style.left = Math.max(8, Math.min(r.left, innerWidth - w - 8)) + 'px';
    pop.style.top = (r.bottom + 8) + 'px';
    popFor = chip;
  }
  root.addEventListener('mouseover', function (e) { var c = e.target.closest('a.sd-chip'); if (c && c !== popFor && innerWidth >= 1024 && matchMedia('(hover: hover)').matches) nyPop(c); });
  root.addEventListener('mouseout', function (e) { var c = e.target.closest('a.sd-chip'); if (c && !c.contains(e.relatedTarget)) hidePop(); });
  root.addEventListener('focusin', function (e) { var c = e.target.closest('a.sd-chip'); if (c && innerWidth >= 1024) nyPop(c); });
  root.addEventListener('focusout', function (e) { if (e.target.closest('a.sd-chip')) hidePop(); });
  var nyT = 0;
  addEventListener('resize', function () { clearTimeout(nyT); nyT = setTimeout(nyFit, 120); });

  // ---------------------------------------------------------- quiet refresh
  // Every 3 minutes while the tab is in view, fetch the page again and swap
  // the live parts in place. No motion; the filter and picked job stay.
  var REFRESH = 180000, last = Date.now(), busy = false;
  function refresh() {
    if (busy || document.hidden || Date.now() - last < REFRESH) return;
    busy = true;
    fetch(location.href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { if (!r.ok) throw r.status; return r.text(); })
      .then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var nyOpen = !!document.querySelector('#sdNy.open');
        var doneAll = !!document.querySelector('.sd-tl.all'), wasSheet = sheetOpen;
        $$('[data-sd-live]').forEach(function (el) {
          var fresh = doc.querySelector('[data-sd-live="' + el.dataset.sdLive + '"]');
          if (!fresh) return;
          $$('.sd-in', fresh).concat(fresh.classList.contains('sd-in') ? [fresh] : []).forEach(function (x) { x.classList.add('is-in'); });
          $$('.sd-tile', fresh).forEach(function (x) { x.classList.add('sd-in', 'is-in'); });
          $$('[data-count]', fresh).forEach(function (x) { x._counted = 1; });
          el.replaceWith(fresh);
        });
        $$('.sd-row').forEach(function (r) { r._seen = 1; });
        var nyEl = $('#sdNy'); if (nyEl) { nyEl.classList.add('on'); if (nyOpen) nyEl.classList.add('open'); } nyFit();
        readData();
        var keep = filter;
        $$('.sd-seg button').forEach(function (x) { x.classList.toggle('on', x.dataset.f === keep); });
        if (!data[sel]) sel = inline() ? -1 : 0;
        applyFilter();
        $$('.sd-row').forEach(function (r) { r.classList.toggle('sel', +r.dataset.i === sel); });
        detail(sel);
        placeDetail();
        weekHome();
        capAll();
        if (wasSheet) sheet(true);
        if (doneAll) { var db = $('[data-sd-done]'); if (db) db.click(); }
      })
      .catch(function () { /* stay on what's shown; the next tick tries again */ })
      .then(function () { busy = false; last = Date.now(); });
  }
  setInterval(refresh, 30000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });

  // ------------------------------------------------------------------ start
  readData();
  if (data.length) { if (inline()) unpick(); else pick(0); applyFilter(); }
  var listEl = $('#sdList');
  if (listEl) listEl.addEventListener('scroll', function () { if (!raf) raf = requestAnimationFrame(function () { raf = 0; check(); hidePop(); }); }, { passive: true });
  markBelow();
  requestAnimationFrame(function () { setTimeout(check, 40); });
  nyFit();
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(nyFit);
  setTimeout(nyShow, 80);
  if (reduce) $$('.sd-tile').forEach(count);
})();
