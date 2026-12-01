<x-filament-panels::page>
{{-- MARKER-SCREEN-GUIDE + MARKER-SCREEN-GUIDE-FLIP: the guide editor.
     A guide has one or more screens (screenshot + name). Steps are drawn on a
     screen; when the next step is on another screen, the shop's guide flips to
     it. The editor body is wire:ignore'd — it is driven by the script below and
     saved through the builder's own section endpoint, so a Livewire re-render
     (publishing) never wipes it. --}}
@if($art)
<style>
  .sge{--l:rgba(255,255,255,.09);--l2:rgba(255,255,255,.15);--mut:#a1a1aa;--dim:#71717a;--v4:#a78bfa;--v5:#8b5cf6;--v6:#7c3aed}
  .sge-crumb{font-size:13px;color:var(--dim);margin-bottom:4px}.sge-crumb a{color:var(--mut);text-decoration:none}
  .sge-hd{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px}
  .sge-hd h1{font-size:26px;font-weight:700;letter-spacing:-.02em;margin:0}
  .sge-pill{font-size:12px;padding:4px 10px;border-radius:99px;border:1px solid rgba(240,196,106,.35);background:rgba(240,196,106,.1);color:#f0c46a}
  .sge-pill.live{border-color:rgba(74,222,128,.4);background:rgba(74,222,128,.1);color:#86efac}
  .sge-act{margin-left:auto;display:flex;gap:8px;align-items:center}
  .sge-btn{font:inherit;font-size:13px;font-weight:600;padding:8px 14px;border-radius:8px;border:1px solid var(--l2);background:rgba(255,255,255,.04);color:inherit;cursor:pointer;text-decoration:none;display:inline-flex;gap:6px;align-items:center;white-space:nowrap}
  .sge-btn:hover{background:rgba(255,255,255,.08)}
  .sge-btn.pri{background:var(--v6);border-color:var(--v6);color:#fff}.sge-btn.pri:hover{background:var(--v5)}
  .sge-btn.sm{padding:5px 10px;font-size:12px;font-weight:500}
  .sge-btn[disabled]{opacity:.45;cursor:default}
  .sge-dirty{font-size:12px;color:#f0c46a}
  .sge-grid{display:grid;grid-template-columns:1fr 340px;gap:16px;align-items:start}
  @media(max-width:1200px){.sge-grid{grid-template-columns:1fr}}
  .sge-card{border:1px solid var(--l);border-radius:12px;background:rgba(255,255,255,.02)}
  .sge-scrs{display:flex;gap:6px;align-items:center;flex-wrap:wrap;padding:10px 12px;border-bottom:1px solid var(--l)}
  .sge-scr{font:inherit;font-size:12.5px;padding:6px 10px;border-radius:8px;border:1px solid var(--l2);background:transparent;color:var(--mut);cursor:pointer;display:inline-flex;gap:7px;align-items:center}
  .sge-scr b{font-variant-numeric:tabular-nums}
  .sge-scr.on{border-color:var(--v4);color:#fff;background:rgba(139,92,246,.12)}
  .sge-scr .rm{opacity:.5;padding:0 2px}.sge-scr .rm:hover{opacity:1}
  .sge-scr.add{border-style:dashed}
  .sge-bar{display:flex;gap:8px;align-items:center;padding:10px 12px;border-bottom:1px solid var(--l);flex-wrap:wrap}
  .sge-bar .hint{margin-left:auto;font-size:12px;color:var(--dim)}
  .sge-name{flex:1;min-width:180px;max-width:320px;background:rgba(0,0,0,.3);border:1px solid var(--l2);border-radius:8px;color:inherit;font:inherit;font-size:13px;padding:6px 9px}
  .sge-intro{width:100%;background:transparent;border:0;border-bottom:1px solid var(--l);color:inherit;font:inherit;font-size:13.5px;padding:10px 14px}
  .sge-intro:focus,.sge-name:focus{outline:none;border-color:var(--v5)}
  .sge-cv{position:relative;margin:12px;border-radius:10px;overflow:hidden;cursor:crosshair;user-select:none;background:#000}
  .sge-cv img{position:absolute;inset:0;width:100%;height:100%;pointer-events:none}
  .sge-none{margin:12px;border:1.5px dashed var(--l2);border-radius:10px;padding:60px 20px;text-align:center;color:var(--dim);font-size:13.5px;line-height:1.7}
  .sge-none.over{border-color:var(--v4);color:var(--v4)}
  .sge-bx{position:absolute;border:1.5px solid rgba(167,139,250,.6);background:rgba(139,92,246,.07);border-radius:6px;cursor:move}
  .sge-bx .tg{position:absolute;left:-1px;top:-1px;transform:translate(-40%,-40%);width:22px;height:22px;border-radius:99px;background:var(--v5);color:#fff;font-size:11px;font-weight:700;display:grid;place-items:center;box-shadow:0 2px 8px rgba(0,0,0,.6)}
  .sge-bx.on{border:2px solid var(--v4);background:rgba(139,92,246,.14);box-shadow:0 0 0 2000px rgba(0,0,0,.45);z-index:3}
  .sge-bx .h{position:absolute;width:10px;height:10px;background:#fff;border:2px solid var(--v5);border-radius:3px;display:none}
  .sge-bx.on .h{display:block}
  .sge-bx .h.nw{left:-6px;top:-6px;cursor:nwse-resize}.sge-bx .h.ne{right:-6px;top:-6px;cursor:nesw-resize}
  .sge-bx .h.sw{left:-6px;bottom:-6px;cursor:nesw-resize}.sge-bx .h.se{right:-6px;bottom:-6px;cursor:nwse-resize}
  .sge-draw{position:absolute;border:1.5px dashed var(--v4);background:rgba(139,92,246,.1);border-radius:6px;pointer-events:none}
  .sge-leg{display:flex;gap:18px;flex-wrap:wrap;padding:0 14px 12px;font-size:12px;color:var(--dim)}
  .sge-leg b{color:var(--mut);font-weight:600}
  .sge-lh{display:flex;align-items:center;padding:12px 14px;border-bottom:1px solid var(--l);font-weight:600}
  .sge-lh span{margin-left:auto;font-size:12px;color:var(--dim);font-weight:400}
  .sge-sh{font-size:10.5px;text-transform:uppercase;letter-spacing:.08em;color:var(--dim);padding:10px 14px 4px;border-bottom:1px solid var(--l)}
  .sge-st{border-bottom:1px solid var(--l);padding:10px 12px;display:grid;grid-template-columns:16px 24px 1fr auto;gap:8px;align-items:center;cursor:pointer}
  .sge-st .g{color:var(--dim);cursor:grab;font-size:11px;letter-spacing:-2px}
  .sge-st .n{width:22px;height:22px;border-radius:99px;border:1px solid var(--l2);font-size:11px;font-weight:700;display:grid;place-items:center;color:var(--mut)}
  .sge-st .t{font-weight:500;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .sge-st .t.empty{color:#f0c46a;font-weight:400}
  .sge-st .x{opacity:0;color:var(--dim);background:none;border:0;cursor:pointer;font-size:15px}
  .sge-st:hover .x{opacity:1}
  .sge-st.on{background:rgba(139,92,246,.12)}.sge-st.on .n{background:var(--v5);border-color:var(--v5);color:#fff}
  .sge-st.away{opacity:.55}
  .sge-st .f{grid-column:2/5;display:none;flex-direction:column;gap:8px;padding:6px 0 4px}
  .sge-st.on .f{display:flex}
  .sge-st input,.sge-st textarea{width:100%;background:rgba(0,0,0,.35);border:1px solid var(--l2);border-radius:8px;color:inherit;font:inherit;font-size:13px;padding:7px 9px;resize:none}
  .sge-st textarea{height:60px;line-height:1.5}
  .sge-st .cnt{font-size:11px;color:var(--dim);text-align:right;margin-top:-4px}
  .sge-st.drag{opacity:.4}.sge-st.over{box-shadow:inset 0 2px 0 var(--v5)}
  .sge-add{padding:12px 14px;font-size:12.5px;color:var(--dim);border-top:1px dashed var(--l2)}
  .sge-empty{padding:28px;text-align:center;color:var(--dim);font-size:13px}
  .sge-warn{margin-bottom:12px;font-size:12.5px;padding:9px 12px;border-radius:10px;border:1px solid rgba(240,196,106,.35);background:rgba(240,196,106,.08)}
  .sge-toast{position:fixed;right:20px;bottom:20px;background:#18181b;color:#f4f4f5;border:1px solid var(--l2);border-radius:10px;padding:10px 14px;font-size:13px;opacity:0;transform:translateY(8px);transition:all .25s;z-index:60;pointer-events:none}
  .sge-toast.on{opacity:1;transform:none}
  .sge-busy{font-size:12px;color:var(--mut)}
</style>

<div class="sge">
  <div class="sge-crumb"><a href="{{ $backUrl }}">Help articles</a> › Screen guide</div>
  <div class="sge-hd">
    <h1>{{ $art->title }}</h1>
    @if($art->is_published)
      <span class="sge-pill live">Live · {{ $reach }} of {{ $total }} shops can read it</span>
    @else
      <span class="sge-pill">Draft · no shop can see it</span>
    @endif
    <div class="sge-act">
      <span class="sge-dirty" id="sgeDirty" hidden>Unsaved changes</span>
      <a class="sge-btn" href="{{ $previewUrl }}" target="_blank" rel="noopener">Preview as a shop</a>
      <button type="button" class="sge-btn" id="sgeSave" disabled>Save</button>
      <button type="button" class="sge-btn {{ $art->is_published ? '' : 'pri' }}" id="sgePub"
              data-live="{{ $art->is_published ? 1 : 0 }}">{{ $art->is_published ? 'Unpublish' : 'Publish' }}</button>
    </div>
  </div>

  @if($otherSections)
    <div class="sge-warn">This article also has {{ $otherSections }} {{ $otherSections === 1 ? 'section' : 'sections' }} made in the builder. Shops see those under the guide. <a href="{{ $builderUrl }}" style="text-decoration:underline">Open in builder</a> to remove them.</div>
  @endif

  <div wire:ignore>
    <div class="sge-grid">
      <div class="sge-card">
        <div class="sge-scrs" id="sgeScrs"></div>
        <div class="sge-bar">
          <input class="sge-name" id="sgeName" maxlength="40" placeholder="Name this screen, e.g. New appointment form">
          <button type="button" class="sge-btn sm" id="sgePick">Choose screenshot</button>
          <span class="sge-busy" id="sgeBusy" hidden>Uploading…</span>
          <input type="file" id="sgeFile" accept="image/png,image/jpeg,image/webp" hidden>
          <span class="hint">Or copy a screenshot and press ⌘V · Screen key: <b>{{ $art->help_key ?: 'none' }}</b></span>
        </div>
        <input class="sge-intro" id="sgeIntro" maxlength="160" placeholder="One line under the title — what this guide helps with" value="{{ $guide['intro'] }}">
        <div id="sgeStageWrap"></div>
        <div class="sge-leg"><span><b>Drag on the picture</b> to add a step</span><span><b>Drag a box</b> to move it</span><span><b>Corners</b> resize</span><span><b>+ Screen</b> for steps that move to another page or popup — the guide flips to it</span></div>
      </div>
      <div class="sge-card">
        <div class="sge-lh">Steps <span id="sgeCnt"></span></div>
        <div id="sgeList"></div>
        <div class="sge-add" id="sgeAddHint"></div>
      </div>
    </div>
  </div>
</div>
<div class="sge-toast" id="sgeToast"></div>

<script>
(function () {
  var PID  = @json($art->id);
  var CSRF = @json(csrf_token());
  var sid  = @json($sectionId);
  var G    = {!! json_encode($guide, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
  var SC   = (G.screens || []).map(function (x) { return { u: x.u, w: x.w || 0, h: x.h || 0, l: x.l || '' }; });
  var S    = (G.steps || []).map(function (s) { return { t: String(s.t || ''), d: String(s.d || ''), r: (s.r || [0, 0, .1, .1]).map(Number), s: +s.s || 0 }; });
  if (!SC.length) SC.push({ u: '', w: 0, h: 0, l: '' });
  var scr = 0, sel = S.length ? 0 : -1, dirty = false, act = null, cv = null;

  var wrap = document.getElementById('sgeStageWrap'), list = document.getElementById('sgeList'), scrs = document.getElementById('sgeScrs');
  var saveBtn = document.getElementById('sgeSave'), dirtyEl = document.getElementById('sgeDirty'), nameEl = document.getElementById('sgeName');
  var intro = document.getElementById('sgeIntro'), file = document.getElementById('sgeFile'), pick = document.getElementById('sgePick');

  function toast(m) { var t = document.getElementById('sgeToast'); t.textContent = m; t.classList.add('on'); clearTimeout(t._h); t._h = setTimeout(function () { t.classList.remove('on'); }, 2400); }
  function mark(on) { dirty = on; saveBtn.disabled = !on; saveBtn.classList.toggle('pri', on); dirtyEl.hidden = !on; }
  function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function label(k) { return SC[k].l || ('Screen ' + (k + 1)); }
  function onScreen(k) { return S.filter(function (s) { return s.s === k; }).length; }

  // ----- screens strip
  function strip() {
    scrs.innerHTML = '';
    SC.forEach(function (sc, k) {
      var b = document.createElement('button'); b.type = 'button'; b.className = 'sge-scr' + (k === scr ? ' on' : '');
      var n = onScreen(k);
      b.innerHTML = '<b>' + (k + 1) + '</b>' + esc(label(k)) + ' <span style="opacity:.55">· ' + n + '</span>' +
        (SC.length > 1 ? '<span class="rm" title="' + (n ? 'Remove this screen\'s steps first' : 'Remove screen') + '">×</span>' : '');
      b.addEventListener('click', function (e) {
        if (e.target.classList.contains('rm')) {
          if (onScreen(k)) { toast('Remove the steps on ' + label(k) + ' first'); return; }
          SC.splice(k, 1); S.forEach(function (s) { if (s.s > k) s.s--; }); scr = Math.max(0, Math.min(scr, SC.length - 1)); mark(true); all(); toast('Screen removed — Save to keep it'); return;
        }
        scr = k; sel = S.findIndex(function (s) { return s.s === k; }); all();
      });
      scrs.appendChild(b);
    });
    var add = document.createElement('button'); add.type = 'button'; add.className = 'sge-scr add'; add.textContent = '+ Screen';
    add.title = 'For a step on another page or popup — the guide flips to it';
    add.addEventListener('click', function () {
      if (!SC[SC.length - 1].u) { scr = SC.length - 1; all(); toast('Add a screenshot to ' + label(scr) + ' first'); return; }
      SC.push({ u: '', w: 0, h: 0, l: '' }); scr = SC.length - 1; sel = -1; mark(true); all(); nameEl.focus();
      toast('Screen ' + SC.length + ' added — name it, then choose or paste its screenshot');
    });
    scrs.appendChild(add);
    nameEl.value = SC[scr].l;
    pick.textContent = SC[scr].u ? 'Replace screenshot' : 'Choose screenshot';
  }
  nameEl.addEventListener('input', function () { var a = nameEl.selectionStart; SC[scr].l = nameEl.value; mark(true); strip(); rows(); nameEl.focus(); nameEl.setSelectionRange(a, a); });

  // ----- canvas for the current screen
  function stage() {
    wrap.innerHTML = '';
    var sc = SC[scr];
    if (!sc.u) {
      var n = document.createElement('div'); n.className = 'sge-none';
      n.innerHTML = 'No screenshot on ' + esc(label(scr)) + ' yet.<br>Choose one, drop an image here, or copy a screenshot and press <b>⌘V</b>.';
      n.addEventListener('dragover', function (e) { e.preventDefault(); n.classList.add('over'); });
      n.addEventListener('dragleave', function () { n.classList.remove('over'); });
      n.addEventListener('drop', function (e) { e.preventDefault(); n.classList.remove('over'); var f = e.dataTransfer.files[0]; if (f) upload(f); });
      wrap.appendChild(n); cv = null; return;
    }
    cv = document.createElement('div'); cv.className = 'sge-cv';
    cv.style.aspectRatio = (sc.w && sc.h) ? (sc.w + '/' + sc.h) : '4/3';
    var img = new Image(); img.src = sc.u; img.alt = '';
    img.onload = function () { if (sc.w !== img.naturalWidth || sc.h !== img.naturalHeight) { sc.w = img.naturalWidth; sc.h = img.naturalHeight; cv.style.aspectRatio = sc.w + '/' + sc.h; } };
    cv.appendChild(img); wrap.appendChild(cv);
    cv.addEventListener('mousedown', down);
    boxes();
  }
  function boxes() {
    if (!cv) return;
    cv.querySelectorAll('.sge-bx').forEach(function (b) { b.remove(); });
    S.forEach(function (s, i) {
      if (s.s !== scr) return;
      var b = document.createElement('div'); b.className = 'sge-bx' + (i === sel ? ' on' : ''); b.dataset.i = i; place(b, s.r);
      b.innerHTML = '<span class="tg">' + (i + 1) + '</span>' + ['nw', 'ne', 'sw', 'se'].map(function (h) { return '<span class="h ' + h + '" data-h="' + h + '"></span>'; }).join('');
      b.title = s.t || ('Step ' + (i + 1));
      cv.appendChild(b);
    });
  }
  function place(b, r) { b.style.left = r[0] * 100 + '%'; b.style.top = r[1] * 100 + '%'; b.style.width = r[2] * 100 + '%'; b.style.height = r[3] * 100 + '%'; }

  // ----- steps list, grouped where the screen changes
  function rows() {
    list.innerHTML = '';
    if (!S.length) list.innerHTML = '<div class="sge-empty">' + (SC[scr].u ? 'No steps yet. Drag on the screenshot to add the first one.' : 'Add a screenshot first.') + '</div>';
    var lastS = -1;
    S.forEach(function (s, i) {
      if (SC.length > 1 && s.s !== lastS) { var h = document.createElement('div'); h.className = 'sge-sh'; h.textContent = 'On ' + label(s.s); list.appendChild(h); lastS = s.s; }
      var r = document.createElement('div'); r.className = 'sge-st' + (i === sel ? ' on' : '') + (s.s !== scr ? ' away' : ''); r.draggable = true; r.dataset.i = i;
      r.innerHTML = '<span class="g" title="Drag to reorder">⋮⋮</span><span class="n">' + (i + 1) + '</span>' +
        '<span class="t' + (s.t ? '' : ' empty') + '">' + (s.t ? esc(s.t) : 'Needs a title') + '</span>' +
        '<button class="x" title="Remove step" type="button">×</button>' +
        '<div class="f"><input maxlength="60" placeholder="Short title" value="' + esc(s.t) + '">' +
        '<textarea maxlength="220" placeholder="One or two lines — what it is and what clicking it does">' + esc(s.d) + '</textarea>' +
        '<div class="cnt">' + s.d.length + ' / 220</div></div>'; // MARKER-HELP-CLEAN
      r.addEventListener('click', function (e) {
        if (e.target.closest('.f')) return;
        if (e.target.classList.contains('x')) { S.splice(i, 1); sel = Math.min(sel, S.length - 1); mark(true); all(); toast('Step removed — Save to keep it'); return; }
        sel = i; if (s.s !== scr) { scr = s.s; all(); } else { boxes(); rows(); }
      });
      var inp = r.querySelector('input'), ta = r.querySelector('textarea'), tt = r.querySelector('.t');
      inp.addEventListener('input', function () { s.t = inp.value; tt.textContent = s.t || 'Needs a title'; tt.classList.toggle('empty', !s.t); mark(true); });
      ta.addEventListener('input', function () { s.d = ta.value; r.querySelector('.cnt').textContent = s.d.length + ' / 220'; mark(true); });
      r.addEventListener('dragstart', function () { r.classList.add('drag'); window._sgeDrag = i; });
      r.addEventListener('dragend', function () { r.classList.remove('drag'); });
      r.addEventListener('dragover', function (e) { e.preventDefault(); r.classList.add('over'); });
      r.addEventListener('dragleave', function () { r.classList.remove('over'); });
      r.addEventListener('drop', function (e) { e.preventDefault(); var f = window._sgeDrag; if (f === undefined || f === i) return; var m = S.splice(f, 1)[0]; S.splice(i, 0, m); sel = i; mark(true); all(); });
      list.appendChild(r);
    });
    var flips = 0; for (var k = 1; k < S.length; k++) if (S[k].s !== S[k - 1].s) flips++;
    document.getElementById('sgeCnt').textContent = S.length + (S.length === 1 ? ' step' : ' steps') + (SC.length > 1 ? ' · ' + SC.length + ' screens · ' + flips + (flips === 1 ? ' flip' : ' flips') : '');
    document.getElementById('sgeAddHint').textContent = SC[scr].u ? 'Drag on ' + label(scr) + ' to add a step.' : '';
  }
  function all() { strip(); stage(); rows(); }

  // ----- drawing, moving, resizing
  function pos(e) { var R = cv.getBoundingClientRect(); return [Math.max(0, Math.min(1, (e.clientX - R.left) / R.width)), Math.max(0, Math.min(1, (e.clientY - R.top) / R.height))]; }
  function down(e) {
    if (e.button !== 0) return;
    var p = pos(e), h = e.target.dataset.h, bx = e.target.closest('.sge-bx');
    if (bx) { var i = +bx.dataset.i; sel = i; act = { m: h ? 'rs' : 'mv', h: h, i: i, p: p, r: S[i].r.slice() }; boxes(); rows(); e.preventDefault(); return; }
    var d = document.createElement('div'); d.className = 'sge-draw'; cv.appendChild(d); act = { m: 'dr', p: p, d: d }; e.preventDefault();
  }
  window.addEventListener('mousemove', function (e) {
    if (!act || !cv) return;
    var q = pos(e), x = q[0], y = q[1];
    if (act.m === 'dr') { place(act.d, [Math.min(x, act.p[0]), Math.min(y, act.p[1]), Math.abs(x - act.p[0]), Math.abs(y - act.p[1])]); return; }
    var s = S[act.i], r = act.r;
    if (act.m === 'mv') s.r = [Math.max(0, Math.min(1 - r[2], r[0] + x - act.p[0])), Math.max(0, Math.min(1 - r[3], r[1] + y - act.p[1])), r[2], r[3]];
    else {
      var l = r[0], t = r[1], R2 = r[0] + r[2], B = r[1] + r[3];
      if (act.h.indexOf('w') > -1) l = Math.min(x, R2 - .02); if (act.h.indexOf('e') > -1) R2 = Math.max(x, l + .02);
      if (act.h.indexOf('n') > -1) t = Math.min(y, B - .02); if (act.h.indexOf('s') > -1) B = Math.max(y, t + .02);
      s.r = [l, t, R2 - l, B - t];
    }
    var b = cv.querySelector('.sge-bx[data-i="' + act.i + '"]'); if (b) place(b, s.r);
  });
  window.addEventListener('mouseup', function (e) {
    if (!act) return;
    if (act.m === 'dr') {
      var q = pos(e); act.d.remove();
      if (Math.abs(q[0] - act.p[0]) > .015 && Math.abs(q[1] - act.p[1]) > .015) {
        // new step goes after the last step on this screen (or earlier screens), so the order follows the screens
        var at = 0; S.forEach(function (s, k) { if (s.s <= scr) at = k + 1; });
        S.splice(at, 0, { t: '', d: '', s: scr, r: [Math.min(q[0], act.p[0]), Math.min(q[1], act.p[1]), Math.abs(q[0] - act.p[0]), Math.abs(q[1] - act.p[1])] });
        sel = at; mark(true); all();
        setTimeout(function () { var f = list.querySelector('.sge-st.on input'); if (f) f.focus(); }, 30);
        toast('Step ' + (at + 1) + ' added on ' + label(scr) + ' — give it a title');
      }
    } else { mark(true); }
    act = null;
  });
  document.addEventListener('keydown', function (e) {
    if ((e.key === 'Delete' || e.key === 'Backspace') && !/INPUT|TEXTAREA/.test(document.activeElement.tagName) && S[sel] && S[sel].s === scr) {
      S.splice(sel, 1); sel = -1; mark(true); all(); toast('Step removed — Save to keep it');
    }
  });
  intro.addEventListener('input', function () { mark(true); });

  // ----- screenshot in: choose, drop, or paste — always onto the current screen
  pick.addEventListener('click', function () { file.click(); });
  file.addEventListener('change', function () { if (file.files[0]) upload(file.files[0]); file.value = ''; });
  document.addEventListener('paste', function (e) {
    if (/INPUT|TEXTAREA/.test(document.activeElement.tagName)) return;
    var it = Array.prototype.find.call((e.clipboardData || {}).items || [], function (x) { return x.type.indexOf('image/') === 0; });
    if (it) { e.preventDefault(); upload(it.getAsFile()); }
  });
  function upload(f) {
    var busy = document.getElementById('sgeBusy'); busy.hidden = false;
    var target = scr;
    var fd = new FormData(); fd.append('_token', CSRF); fd.append('file', f, f.name || 'screenshot.png'); fd.append('type', 'general');
    fetch('/admin/marketing-uploads', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        busy.hidden = true;
        if (!j || !j.url) { toast((j && (j.message || j.error)) || 'That image could not be uploaded.'); return; }
        var had = !!SC[target].u; SC[target].u = j.url; SC[target].w = 0; SC[target].h = 0; mark(true); all();
        toast(had && onScreen(target) ? 'Screenshot replaced — check each box still sits on its spot' : 'Screenshot added to ' + label(target) + ' — drag on it to add steps');
      })
      .catch(function () { busy.hidden = true; toast('Upload failed — check your connection and try again.'); });
  }

  // ----- save through the builder's own section endpoint
  function post(o) {
    var fd = new FormData(); fd.append('_token', CSRF);
    Object.keys(o).forEach(function (k) {
      if (k === 'content') Object.keys(o.content).forEach(function (ck) { fd.append('content[' + ck + ']', o.content[ck]); });
      else fd.append(k, o[k]);
    });
    return fetch('/admin/marketing-pages/store', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (r) { return r.json().catch(function () { return { success: r.ok }; }); });
  }
  function r4(v) { return Math.round(v * 10000) / 10000; }
  saveBtn.addEventListener('click', function () {
    var empty = SC.findIndex(function (x) { return !x.u; });
    if (empty > -1) { scr = empty; all(); toast(label(empty) + ' has no screenshot — add one or remove the screen'); return; }
    var missing = S.findIndex(function (s) { return !s.t.trim(); });
    if (missing > -1) { sel = missing; scr = S[missing].s; all(); toast('Step ' + (missing + 1) + ' needs a title'); return; }
    var bare = SC.findIndex(function (x, k) { return !onScreen(k); });
    if (bare > -1) { scr = bare; all(); toast(label(bare) + ' has no steps — draw one or remove the screen'); return; }
    saveBtn.disabled = true; saveBtn.textContent = 'Saving…';
    var go = sid ? Promise.resolve({ id: sid }) : post({ section_op: 'add', page_id: PID, type: 'screen_guide' });
    go.then(function (a) {
      if (!a || !a.id) throw new Error((a && a.error) || 'Could not create the guide.');
      sid = a.id;
      return post({ section_op: 'update', page_id: PID, section_id: sid, is_visible: 1, padding: 'normal', content: {
        screens: JSON.stringify(SC.map(function (x) { return { u: x.u, w: x.w || 0, h: x.h || 0, l: (x.l || '').trim() }; })),
        // the first screen also fills the single-screen fields, so older readers still work
        image_url: SC[0].u, image_w: SC[0].w || 0, image_h: SC[0].h || 0,
        intro: intro.value.trim(),
        steps: JSON.stringify(S.map(function (s) { return { t: s.t.trim(), d: s.d.trim(), s: s.s, r: s.r.map(r4) }; }))
      } });
    }).then(function (u) {
      saveBtn.textContent = 'Save';
      if (u && u.success === false) throw new Error(u.error || 'Save failed.');
      mark(false); toast('Saved');
    }).catch(function (err) { saveBtn.textContent = 'Save'; saveBtn.disabled = false; toast(err.message || 'Save failed.'); });
  });

  // ----- publish: Livewire flips the saved state; unsaved work has to be saved first
  document.getElementById('sgePub').addEventListener('click', function () {
    if (dirty) { toast('Save your changes first'); return; }
    var root = document.getElementById('sgeList').closest('[wire\\:id]');
    window.Livewire.find(root.getAttribute('wire:id')).call('setPublished', this.dataset.live !== '1');
  });

  all();
})();
</script>
@endif
</x-filament-panels::page>
