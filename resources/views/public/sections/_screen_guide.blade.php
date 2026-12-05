{{-- MARKER-SCREEN-GUIDE + MARKER-SCREEN-GUIDE-FLIP: a help guide drawn on screenshots.
     The first screen shows whole with numbered pins; picking a step (list, pin,
     or ← →) zooms onto that part and dims the rest. When the next step is on
     another screen, the picture flips over to that screen. Shown only on the
     shop's Help page and the master-admin preview (HelpController::DOC_SECTIONS).
     Colours are the admin theme's own (--ia-*), with dark fallbacks for the preview. --}}
@php
  $sgG     = \App\Support\ScreenGuide::normalize((array) ($c ?? []));
  $sgN     = count($sgG['steps']);
  $sgMulti = count($sgG['screens']) > 1;
  $sgFirst = $sgG['screens'][0] ?? null;
  $sgId    = 'sg-' . ($section->id ?? \Illuminate\Support\Str::random(6));
@endphp

@once
<style>
  .sg{--sg-acc:var(--ia-accent,#BEF264);--sg-txt:var(--ia-text,#e8ebee);--sg-mut:var(--ia-text-muted,rgba(232,235,238,.72));--sg-line:var(--ia-border,rgba(255,255,255,.1));
    padding:4px 0 8px;color:var(--sg-txt)}
  .sg-intro{margin:0 0 6px;color:var(--sg-mut);font-size:14px}
  .sg-meta{font-size:12px;color:var(--sg-mut);opacity:.8;margin-bottom:14px}
  .sg-grid{display:grid;grid-template-columns:280px minmax(0,1fr);gap:20px;align-items:start}
  @media(max-width:1000px){.sg-grid{grid-template-columns:1fr}.sg-steps{order:2}.sg-main{position:static !important}}
  /* MARKER-HELP-CLEAN: the picture stays in view while the step list scrolls past it */
  .sg-steps{display:flex;flex-direction:column}
  .sg-main{position:sticky;top:16px;min-width:0}
  .sg-view{max-width:calc((100vh - 210px - var(--ia-demo-bar-h, 0px)) * var(--sg-ar, 1.5));margin:0 auto}
  .sg-scr{font-size:10.5px;text-transform:uppercase;letter-spacing:.08em;color:var(--sg-mut);opacity:.75;padding:12px 10px 4px}
  .sg-scr:first-child{padding-top:2px}
  .sg-step{display:grid;grid-template-columns:30px 1fr;gap:10px;padding:10px;border-radius:10px;cursor:pointer;color:var(--sg-mut);
    border:0;background:none;text-align:left;font:inherit;transition:background .2s,color .2s}
  .sg-step:hover{background:rgba(127,127,127,.08);color:var(--sg-txt)}
  .sg-n{width:26px;height:26px;border-radius:99px;display:grid;place-items:center;font-size:11.5px;font-weight:700;
    border:1px solid var(--sg-line);font-variant-numeric:tabular-nums;transition:all .2s}
  .sg-st{font-size:13.5px;font-weight:600;line-height:26px}
  .sg-sd{grid-column:2;font-size:13px;line-height:1.55;max-height:0;overflow:hidden;opacity:0;transition:max-height .3s,opacity .3s}
  .sg-step.on{background:rgba(127,127,127,.1);color:var(--sg-txt)}
  .sg-step.on .sg-n{background:var(--sg-acc);border-color:var(--sg-acc);color:#0a0a0a}
  .sg-step.on .sg-sd{max-height:200px;opacity:1}
  .sg-step.done .sg-n{border-color:var(--sg-mut)}
  /* MARKER-SG-BAR: one bar over the picture: fold the steps, pick a screen, Back / Next */
  .sg-bar{display:flex;align-items:center;gap:10px;margin:0 auto 10px;max-width:calc((100vh - 210px - var(--ia-demo-bar-h, 0px)) * var(--sg-ar, 1.5))}
  .sg-bar .sg-tabs{flex:1;min-width:0;margin:0;flex-wrap:nowrap;overflow-x:auto;scrollbar-width:none}
  .sg-bar .sg-tabs::-webkit-scrollbar{display:none}
  .sg-bar .sg-tab{flex:none;white-space:nowrap}
  .sg-bar-sp{flex:1}
  .sg-nav{display:flex;gap:8px;align-items:center;flex:none}
  .sg-nav .sg-prog{flex:none;width:72px}
  .sg-fold{flex:none;width:32px;height:32px;display:grid;place-items:center;padding:0;border-radius:8px;border:1px solid var(--sg-line);background:transparent;color:var(--sg-mut);cursor:pointer}
  .sg-fold:hover{color:var(--sg-txt)}
  .sg-fold svg{width:16px;height:16px}
  .sg-tab .sg-c{opacity:.6;font-variant-numeric:tabular-nums}
  .sg-scr .sg-c{opacity:.7}
  /* folded: the steps shrink to their numbers and the picture takes the room */
  .sg.sg-folded .sg-grid{grid-template-columns:44px minmax(0,1fr)}
  .sg.sg-folded .sg-step{grid-template-columns:30px;padding:6px 4px;gap:0}
  .sg.sg-folded .sg-st,.sg.sg-folded .sg-sd{display:none}
  .sg.sg-folded .sg-scr{font-size:0;padding:0;height:1px;background:var(--sg-line);margin:8px 6px}
  @media(max-width:1000px){.sg-fold{display:none}.sg.sg-folded .sg-grid{grid-template-columns:1fr}}
  .sg-btn{font:inherit;font-size:12.5px;padding:7px 12px;border-radius:8px;border:1px solid var(--sg-line);background:transparent;color:var(--sg-txt);cursor:pointer}
  .sg-btn--go{background:var(--sg-acc);border-color:var(--sg-acc);color:#0a0a0a;font-weight:600}
  .sg-btn[disabled]{opacity:.35;cursor:default}
  .sg-prog{flex:1;height:3px;border-radius:3px;background:rgba(127,127,127,.18);overflow:hidden}
  .sg-prog i{display:block;height:100%;width:0;background:var(--sg-acc);transition:width .35s}
  .sg-tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px}
  .sg-tab{font:inherit;font-size:12px;padding:5px 11px;border-radius:99px;border:1px solid var(--sg-line);background:transparent;color:var(--sg-mut);cursor:pointer;
    display:inline-flex;gap:7px;align-items:center}
  .sg-tab b{font-weight:700;font-variant-numeric:tabular-nums;opacity:.7}
  .sg-tab.on{color:var(--sg-txt);border-color:var(--sg-acc)}
  .sg-tab.on b{color:var(--sg-acc);opacity:1}
  .sg-view{perspective:1600px}
  .sg-stage{position:relative;border-radius:14px;overflow:hidden;border:1px solid var(--sg-line);background:#0a0a0a;
    transition:transform .24s ease-in,opacity .24s;transform-origin:50% 50%}
  .sg-stage.out{transform:rotateY(88deg);opacity:.4}
  .sg-stage.pre{transform:rotateY(-88deg);opacity:.4;transition:none}
  @media (prefers-reduced-motion:reduce){.sg-stage.out,.sg-stage.pre{transform:none;opacity:0}}
  .sg-layer{position:absolute;inset:0;transform-origin:0 0;transition:transform .6s cubic-bezier(.2,.7,.2,1)}
  .sg-layer.snap{transition:none}
  .sg-layer img{width:100%;height:100%;display:block;user-select:none}
  .sg-spot{position:absolute;border-radius:10px;box-shadow:0 0 0 2000px rgba(0,0,0,.58);outline:2px solid var(--sg-acc);outline-offset:3px;
    transition:all .6s cubic-bezier(.2,.7,.2,1);pointer-events:none;opacity:0}
  .sg-stage.zoomed .sg-spot{opacity:1}
  .sg-pin{position:absolute;width:26px;height:26px;margin:-13px 0 0 -13px;border-radius:99px;background:var(--sg-acc);color:#0a0a0a;font:inherit;
    font-size:12px;font-weight:800;display:grid;place-items:center;cursor:pointer;border:0;padding:0;
    box-shadow:0 0 0 4px rgba(190,242,100,.18),0 6px 16px rgba(0,0,0,.5);transition:transform .2s,opacity .3s}
  .sg-pin:hover{transform:scale(1.12)}
  .sg-stage.zoomed .sg-pin{opacity:0;pointer-events:none}
  .sg-cap{position:absolute;left:14px;bottom:14px;right:14px;display:flex;align-items:center;gap:10px;pointer-events:none}
  .sg-cap span{background:rgba(12,12,12,.86);border:1px solid rgba(255,255,255,.12);border-radius:99px;padding:6px 12px;font-size:12px;color:#c9cdd1}
  .sg-cap b{color:#fff}
  .sg-all{margin-left:auto;pointer-events:auto;background:rgba(12,12,12,.86);color:#fff;border-color:rgba(255,255,255,.18)}
  .sg-flipnote{position:absolute;top:14px;left:50%;transform:translateX(-50%);background:rgba(12,12,12,.9);border:1px solid rgba(255,255,255,.14);
    border-radius:99px;padding:6px 14px;font-size:12px;color:#fff;opacity:0;transition:opacity .3s;pointer-events:none;white-space:nowrap}
  .sg-flipnote.on{opacity:1}
</style>
@endonce

@if($sgFirst && $sgN)
<section class="sg" id="{{ $sgId }}" data-sg='{!! json_encode(['screens' => $sgG['screens'], 'steps' => $sgG['steps']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}'>
  @if($sgG['intro'] !== '')<p class="sg-intro">{{ $sgG['intro'] }}</p>@endif
  <div class="sg-meta">
    {{ $sgN }} {{ $sgN === 1 ? 'step' : 'steps' }}@if($sgMulti) across {{ count($sgG['screens']) }} screens @endif · pick a number, or use the ← → keys
  </div>
  <div class="sg-grid">
    <div class="sg-steps" data-sg-list></div>
    <div class="sg-main" data-sg-main style="--sg-ar:{{ ($sgFirst['w'] && $sgFirst['h']) ? round($sgFirst['w'] / $sgFirst['h'], 4) : '1.3333' }}">
      <div class="sg-bar" data-sg-bar>
        <button type="button" class="sg-fold" data-sg-fold title="Hide the steps" aria-label="Hide the steps" aria-pressed="false">
          <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="1.75" y="2.75" width="12.5" height="10.5" rx="2"/><path d="M6 3v10"/></svg>
        </button>
        @if($sgMulti)<div class="sg-tabs" data-sg-tabs></div>@else<span class="sg-bar-sp"></span>@endif
      </div>
      <div class="sg-view">
        <div class="sg-stage" data-sg-stage style="aspect-ratio:{{ ($sgFirst['w'] && $sgFirst['h']) ? $sgFirst['w'] . '/' . $sgFirst['h'] : '4/3' }}">
          <div class="sg-layer" data-sg-layer><img src="{{ $sgFirst['u'] }}" alt="Screenshot for this guide" data-sg-img></div>
          <div class="sg-spot" data-sg-spot></div>
          <div class="sg-flipnote" data-sg-flip></div>
          <div class="sg-cap"><span data-sg-cap>Pick a number to start</span>
            <button type="button" class="sg-btn sg-all" data-sg-all hidden>See the whole screen</button></div>
        </div>
      </div>
    </div>
  </div>
</section>
@elseif(config('app.debug'))
  <div style="padding:14px;margin:12px 0;border:1px dashed rgba(245,158,11,.5);border-radius:8px;font-size:13px">Screen guide has no screenshot or no steps yet.</div>
@endif

@once
<script>
(function () {
  function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function init(root) {
    if (root.dataset.ready) return; root.dataset.ready = '1';
    var G; try { G = JSON.parse(root.dataset.sg || '{}'); } catch (e) { return; }
    var SC = G.screens || [], S = G.steps || [];
    if (!SC.length || !S.length) return;
    var multi = SC.length > 1;
    var list = root.querySelector('[data-sg-list]'), stage = root.querySelector('[data-sg-stage]'), layer = root.querySelector('[data-sg-layer]'),
        img = root.querySelector('[data-sg-img]'), spot = root.querySelector('[data-sg-spot]'), cap = root.querySelector('[data-sg-cap]'),
        all = root.querySelector('[data-sg-all]'), flipNote = root.querySelector('[data-sg-flip]'), tabs = root.querySelector('[data-sg-tabs]'),
        main = root.querySelector('[data-sg-main]');
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var cur = -1, shown = 0, rows = [], pins = [], tabEls = [], busy = false;
    function label(k) { return SC[k].l || ('Screen ' + (k + 1)); }
    function count(k) { return S.filter(function (x) { return x.s === k; }).length; }

    // steps list, with a heading wherever the screen changes
    var lastS = -1;
    S.forEach(function (s, i) {
      if (multi && s.s !== lastS) { var h = document.createElement('div'); h.className = 'sg-scr'; h.innerHTML = 'On ' + esc(label(s.s)) + ' <span class="sg-c">· ' + count(s.s) + '</span>'; list.appendChild(h); lastS = s.s; }
      var b = document.createElement('button'); b.type = 'button'; b.className = 'sg-step';
      b.innerHTML = '<span class="sg-n">' + (i + 1) + '</span><span class="sg-st">' + esc(s.t || ('Step ' + (i + 1))) + '</span>' + (s.d ? '<span class="sg-sd">' + esc(s.d) + '</span>' : '');
      b.addEventListener('click', function () { go(i); }); list.appendChild(b); rows.push(b);
    });
    var nav = document.createElement('div'); nav.className = 'sg-nav';
    nav.innerHTML = '<button type="button" class="sg-btn" data-p>Back</button><div class="sg-prog"><i></i></div><button type="button" class="sg-btn sg-btn--go" data-n>Start</button>';
    root.querySelector('[data-sg-bar]').appendChild(nav);
    // fold the steps down to their numbers; remembered on this device
    var fold = root.querySelector('[data-sg-fold]');
    function setFold(on) {
      root.classList.toggle('sg-folded', on);
      fold.setAttribute('aria-pressed', on ? 'true' : 'false');
      fold.title = on ? 'Show the steps' : 'Hide the steps'; fold.setAttribute('aria-label', fold.title);
      try { localStorage.setItem('sgFold', on ? '1' : '0'); } catch (e) {}
      setTimeout(function () { if (!busy) zoom(); }, 30);
    }
    fold.addEventListener('click', function () { setFold(!root.classList.contains('sg-folded')); });
    try { if (localStorage.getItem('sgFold') === '1') root.classList.add('sg-folded'), fold.setAttribute('aria-pressed', 'true'), fold.title = 'Show the steps'; } catch (e) {}
    var prev = nav.querySelector('[data-p]'), next = nav.querySelector('[data-n]'), prog = nav.querySelector('i');
    prev.addEventListener('click', function () { go(cur - 1); });
    next.addEventListener('click', function () { go(cur + 1 >= S.length ? -1 : cur + 1); });
    all.addEventListener('click', function () { go(-1, shown); });

    if (tabs) SC.forEach(function (sc, k) {
      var t = document.createElement('button'); t.type = 'button'; t.className = 'sg-tab';
      t.innerHTML = '<b>' + (k + 1) + '</b>' + esc(label(k)) + ' <span class="sg-c">· ' + count(k) + '</span>';
      t.addEventListener('click', function () { go(-1, k); }); tabs.appendChild(t); tabEls.push(t);
    });

    function pinsFor(k) {
      pins.forEach(function (p) { p.remove(); }); pins = [];
      S.forEach(function (s, i) {
        if (s.s !== k) return;
        var p = document.createElement('button'); p.type = 'button'; p.className = 'sg-pin'; p.textContent = i + 1; p.title = s.t || '';
        p.style.left = (s.r[0] * 100) + '%'; p.style.top = (s.r[1] * 100) + '%';
        p.addEventListener('click', function () { go(i); }); layer.appendChild(p); pins.push(p);
      });
      tabEls.forEach(function (t, j) { t.classList.toggle('on', j === k); });
    }

    function ratio(k) { var sc = SC[k]; return (sc.w && sc.h) ? (sc.w + '/' + sc.h) : '4/3'; }

    function zoom() {
      if (cur < 0) { stage.classList.remove('zoomed'); layer.style.transform = 'none'; all.hidden = true;
        cap.textContent = multi ? (label(shown) + ' · pick a number to start') : 'Pick a number to start'; return; }
      var r = S[cur].r, W = stage.clientWidth, H = stage.clientHeight, rw = r[2] * W, rh = r[3] * H;
      var sc = Math.max(1, Math.min(2.6, Math.min(W * .82 / rw, H * .7 / rh)));
      var tx = W / 2 - (r[0] * W + rw / 2) * sc, ty = H / 2 - (r[1] * H + rh / 2) * sc;
      tx = Math.min(0, Math.max(tx, W - W * sc)); ty = Math.min(0, Math.max(ty, H - H * sc));
      layer.style.transform = 'translate(' + tx + 'px,' + ty + 'px) scale(' + sc + ')';
      var pad = 8;
      spot.style.left = (r[0] * W * sc + tx - pad) + 'px'; spot.style.top = (r[1] * H * sc + ty - pad) + 'px';
      spot.style.width = (rw * sc + pad * 2) + 'px'; spot.style.height = (rh * sc + pad * 2) + 'px';
      stage.classList.add('zoomed'); all.hidden = false;
      cap.innerHTML = '<b>' + (cur + 1) + ' of ' + S.length + '</b> · ' + esc(S[cur].t || ('Step ' + (cur + 1)));
    }

    // turn the picture over to another screen, then carry on
    function flipTo(k, then) {
      busy = true;
      flipNote.textContent = 'Now on: ' + label(k);
      stage.classList.remove('zoomed');
      stage.classList.add('out');
      setTimeout(function () {
        layer.classList.add('snap'); layer.style.transform = 'none';
        img.src = SC[k].u; stage.style.aspectRatio = ratio(k); shown = k; pinsFor(k);
        if (main && SC[k].w && SC[k].h) main.style.setProperty('--sg-ar', (SC[k].w / SC[k].h).toFixed(4));
        stage.classList.remove('out'); stage.classList.add('pre');
        void stage.offsetWidth;                       // commit the pre-flip angle before turning back
        stage.classList.remove('pre'); layer.classList.remove('snap');
        flipNote.classList.add('on'); setTimeout(function () { flipNote.classList.remove('on'); }, 1400);
        setTimeout(function () { busy = false; then(); }, reduce ? 10 : 260);
      }, reduce ? 10 : 240);
    }

    function go(i, screen) {
      if (busy) return;
      cur = Math.max(-1, Math.min(S.length - 1, i));
      rows.forEach(function (b, k) { b.classList.toggle('on', k === cur); b.classList.toggle('done', cur > -1 && k < cur); });
      if (cur >= 0 && rows[cur] && rows[cur].scrollIntoView) { rows[cur].scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
      prev.disabled = cur < 0;
      next.textContent = cur < 0 ? 'Start' : (cur === S.length - 1 ? 'Done' : 'Next');
      prog.style.width = ((cur + 1) / S.length * 100) + '%';
      var want = cur >= 0 ? S[cur].s : (screen !== undefined ? screen : 0);
      if (want !== shown) flipTo(want, zoom); else zoom();
    }

    root._sgGo = function (d) { go(d === 1 ? (cur + 1 >= S.length ? S.length - 1 : cur + 1) : cur - 1); };
    root._sgReset = function () { if (!busy) zoom(); };
    pinsFor(0); go(-1, 0);
  }
  function boot() { document.querySelectorAll('.sg[data-sg]').forEach(init); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
  setTimeout(boot, 0);
  document.addEventListener('keydown', function (e) {
    if (/INPUT|TEXTAREA|SELECT/.test((document.activeElement || {}).tagName || '')) return;
    var g = document.querySelector('.sg[data-ready]'); if (!g || !g._sgGo) return;
    if (e.key === 'ArrowRight') { g._sgGo(1); e.preventDefault(); }
    if (e.key === 'ArrowLeft') { g._sgGo(-1); e.preventDefault(); }
  });
  window.addEventListener('resize', function () { document.querySelectorAll('.sg[data-ready]').forEach(function (g) { g._sgReset && g._sgReset(); }); });
})();
</script>
@endonce
