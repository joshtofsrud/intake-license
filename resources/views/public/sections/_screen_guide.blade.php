{{-- MARKER-SCREEN-GUIDE: a help guide drawn on one screenshot.
     The whole screen shows first with numbered pins; picking a step (list, pin,
     or ← →) zooms the picture onto that part and dims the rest. Shown only on
     the shop's Help page and the master-admin preview (HelpController::DOC_SECTIONS).
     Colours are the admin theme's own (--ia-*), with dark fallbacks for the preview. --}}
@php
  $c      = $c ?? [];
  $sgImg  = trim((string) ($c['image_url'] ?? ''));
  $sgRaw  = $c['steps'] ?? [];
  if (is_string($sgRaw)) { $sgDec = json_decode($sgRaw, true); $sgRaw = is_array($sgDec) ? $sgDec : []; }
  $sgSteps = [];
  foreach ((array) $sgRaw as $sgS) {
      if (! is_array($sgS)) continue;
      $sgR = array_values(array_map('floatval', array_slice((array) ($sgS['r'] ?? []), 0, 4)));
      if (count($sgR) !== 4 || $sgR[2] <= 0 || $sgR[3] <= 0) continue;
      $sgSteps[] = ['t' => (string) ($sgS['t'] ?? ''), 'd' => (string) ($sgS['d'] ?? ''), 'r' => $sgR];
  }
  $sgW     = (int) ($c['image_w'] ?? 0);
  $sgH     = (int) ($c['image_h'] ?? 0);
  $sgRatio = ($sgW > 0 && $sgH > 0) ? ($sgW . '/' . $sgH) : '4/3';
  $sgIntro = trim((string) ($c['intro'] ?? ''));
  $sgId    = 'sg-' . ($section->id ?? \Illuminate\Support\Str::random(6));
  $sgN     = count($sgSteps);
@endphp

@once
<style>
  .sg{--sg-acc:var(--ia-accent,#BEF264);--sg-txt:var(--ia-text,#e8ebee);--sg-mut:var(--ia-text-muted,rgba(232,235,238,.72));--sg-line:var(--ia-border,rgba(255,255,255,.1));
    padding:4px 0 8px;color:var(--sg-txt)}
  .sg-intro{margin:0 0 6px;color:var(--sg-mut);font-size:14px}
  .sg-meta{font-size:12px;color:var(--sg-mut);opacity:.8;margin-bottom:14px}
  .sg-grid{display:grid;grid-template-columns:280px 1fr;gap:20px;align-items:start}
  @media(max-width:1000px){.sg-grid{grid-template-columns:1fr}.sg-steps{order:2;position:static !important}}
  .sg-steps{position:sticky;top:16px;display:flex;flex-direction:column}
  .sg-step{display:grid;grid-template-columns:30px 1fr;gap:10px;padding:10px;border-radius:10px;cursor:pointer;color:var(--sg-mut);
    border:0;background:none;text-align:left;font:inherit;transition:background .2s,color .2s}
  .sg-step:hover{background:rgba(127,127,127,.08);color:var(--sg-txt)}
  .sg-n{width:26px;height:26px;border-radius:99px;display:grid;place-items:center;font-size:11.5px;font-weight:700;
    border:1px solid var(--sg-line);font-variant-numeric:tabular-nums;transition:all .2s}
  .sg-st{font-size:13.5px;font-weight:600;line-height:26px}
  .sg-sd{grid-column:2;font-size:13px;line-height:1.55;max-height:0;overflow:hidden;opacity:0;transition:max-height .3s,opacity .3s}
  .sg-step.on{background:rgba(127,127,127,.1);color:var(--sg-txt)}
  .sg-step.on .sg-n{background:var(--sg-acc);border-color:var(--sg-acc);color:#0a0a0a}
  .sg-step.on .sg-sd{max-height:120px;opacity:1}
  .sg-step.done .sg-n{border-color:var(--sg-mut)}
  .sg-nav{display:flex;gap:8px;align-items:center;margin-top:12px;padding:0 10px}
  .sg-btn{font:inherit;font-size:12.5px;padding:7px 12px;border-radius:8px;border:1px solid var(--sg-line);background:transparent;color:var(--sg-txt);cursor:pointer}
  .sg-btn--go{background:var(--sg-acc);border-color:var(--sg-acc);color:#0a0a0a;font-weight:600}
  .sg-btn[disabled]{opacity:.35;cursor:default}
  .sg-prog{flex:1;height:3px;border-radius:3px;background:rgba(127,127,127,.18);overflow:hidden}
  .sg-prog i{display:block;height:100%;width:0;background:var(--sg-acc);transition:width .35s}
  .sg-stage{position:relative;border-radius:14px;overflow:hidden;border:1px solid var(--sg-line);background:#0a0a0a}
  .sg-layer{position:absolute;inset:0;transform-origin:0 0;transition:transform .6s cubic-bezier(.2,.7,.2,1)}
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
</style>
@endonce

@if($sgImg !== '' && $sgN)
<section class="sg" id="{{ $sgId }}" data-sg='{!! json_encode($sgSteps, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}'>
  @if($sgIntro !== '')<p class="sg-intro">{{ $sgIntro }}</p>@endif
  <div class="sg-meta">{{ $sgN }} {{ $sgN === 1 ? 'step' : 'steps' }} · pick a number, or use the ← → keys</div>
  <div class="sg-grid">
    <div class="sg-steps" data-sg-list></div>
    <div class="sg-stage" data-sg-stage style="aspect-ratio:{{ $sgRatio }}">
      <div class="sg-layer" data-sg-layer><img src="{{ $sgImg }}" alt="Screenshot for this guide" loading="lazy"></div>
      <div class="sg-spot" data-sg-spot></div>
      <div class="sg-cap"><span data-sg-cap>Pick a number to start</span>
        <button type="button" class="sg-btn sg-all" data-sg-all hidden>See the whole screen</button></div>
    </div>
  </div>
</section>
@elseif(config('app.debug'))
  <div style="padding:14px;margin:12px 0;border:1px dashed rgba(245,158,11,.5);border-radius:8px;font-size:13px">Screen guide has no screenshot or no steps yet.</div>
@endif

@once
<script>
(function () {
  function init(root) {
    if (root.dataset.ready) return; root.dataset.ready = '1';
    var S = []; try { S = JSON.parse(root.dataset.sg || '[]'); } catch (e) { return; }
    var list = root.querySelector('[data-sg-list]'), stage = root.querySelector('[data-sg-stage]'), layer = root.querySelector('[data-sg-layer]'),
        spot = root.querySelector('[data-sg-spot]'), cap = root.querySelector('[data-sg-cap]'), all = root.querySelector('[data-sg-all]');
    var cur = -1, rowsEl = [], pins = [];
    function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
    S.forEach(function (s, i) {
      var b = document.createElement('button'); b.type = 'button'; b.className = 'sg-step';
      b.innerHTML = '<span class="sg-n">' + (i + 1) + '</span><span class="sg-st">' + esc(s.t || ('Step ' + (i + 1))) + '</span>' + (s.d ? '<span class="sg-sd">' + esc(s.d) + '</span>' : '');
      b.addEventListener('click', function () { go(i); }); list.appendChild(b); rowsEl.push(b);
      var p = document.createElement('button'); p.type = 'button'; p.className = 'sg-pin'; p.textContent = i + 1; p.title = s.t || '';
      p.style.left = (s.r[0] * 100) + '%'; p.style.top = (s.r[1] * 100) + '%';
      p.addEventListener('click', function () { go(i); }); layer.appendChild(p); pins.push(p);
    });
    var nav = document.createElement('div'); nav.className = 'sg-nav';
    nav.innerHTML = '<button type="button" class="sg-btn" data-p>Back</button><div class="sg-prog"><i></i></div><button type="button" class="sg-btn sg-btn--go" data-n>Start</button>';
    list.appendChild(nav);
    var prev = nav.querySelector('[data-p]'), next = nav.querySelector('[data-n]'), prog = nav.querySelector('i');
    prev.addEventListener('click', function () { go(cur - 1); });
    next.addEventListener('click', function () { go(cur + 1 >= S.length ? -1 : cur + 1); });
    all.addEventListener('click', function () { go(-1); });
    function go(i) {
      cur = Math.max(-1, Math.min(S.length - 1, i));
      rowsEl.forEach(function (b, k) { b.classList.toggle('on', k === cur); b.classList.toggle('done', cur > -1 && k < cur); });
      prev.disabled = cur < 0;
      next.textContent = cur < 0 ? 'Start' : (cur === S.length - 1 ? 'Done' : 'Next');
      prog.style.width = ((cur + 1) / S.length * 100) + '%';
      if (cur < 0) { stage.classList.remove('zoomed'); layer.style.transform = 'none'; cap.textContent = 'Pick a number to start'; all.hidden = true; return; }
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
    root._sgGo = function (d) { go(d === 1 ? (cur + 1 >= S.length ? S.length - 1 : cur + 1) : cur - 1); };
    root._sgReset = function () { go(cur); };
    go(-1);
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
