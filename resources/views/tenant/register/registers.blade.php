@extends('layouts.tenant.app')

{{-- manage physical registers + pair customer displays --}}

@php $pageTitle = 'Registers'; @endphp

@push('styles')
<style>
  .reg-tabs-bar{display:flex;gap:4px;margin:0 0 18px;border-bottom:0.5px solid var(--ia-border);flex-wrap:wrap}
  .reg-tabs-scroll{display:contents}
  @media (max-width: 760px){
    .ia-page-subtitle{display:none}
    .reg-tabs-bar{display:block;flex-wrap:nowrap}
    .reg-tabs-scroll{display:flex;gap:4px;overflow-x:auto;scrollbar-width:none;-webkit-overflow-scrolling:touch}
    .reg-tabs-scroll::-webkit-scrollbar{display:none}
    .reg-tab-link{white-space:nowrap;flex:0 0 auto;padding:10px 14px}
  }
  .reg-tab-link{padding:10px 18px;font-size:13px;font-weight:500;color:var(--ia-text-dim);text-decoration:none;border-bottom:2px solid transparent;margin-bottom:-0.5px;transition:color var(--ia-t),border-color var(--ia-t)}
  .reg-tab-link:hover{color:var(--ia-text)}
  .reg-tab-link.active{color:var(--ia-text);border-bottom-color:var(--ia-accent)}
  /* stage 3b — mobile-friendly registers page */
  @media (max-width: 760px) {
    .rr-card{flex-direction:column}
    .rr-card > div[id^="qr-"]{align-self:center;width:200px !important;height:200px !important}
    .rr-card .ia-btn{flex:1}
    .rr-add{flex-direction:column}
    .rr-add .ia-btn{width:100%}
  }
</style>
@endpush

@section('content')
{{-- the same header and tabs as every Register page (this one had neither) --}}
<div class="ia-page-head">
  <div class="ia-page-head-left">
    <h1 class="ia-page-title">Registers &amp; pay displays</h1>
    <p class="ia-page-subtitle">Each register is a pay station. Pair a tablet or phone once by scanning its QR code; it then mirrors that register's cart for every sale.</p>
  </div>
</div>
<div class="reg-tabs-bar">
  <div class="reg-tabs-scroll">
  @include('tenant.register._tabs', ['regTab' => 'registers'])
  </div>
</div>
<div style="max-width:860px">

  @if (session('status'))
    <div class="ia-flash ia-flash--success" style="margin-bottom:16px">{{ session('status') }}</div>
  @endif

  @foreach ($registers as $r)
    <div class="rr-card" style="background:var(--ia-panel);border:1px solid var(--ia-border);border-radius:12px;padding:18px;margin-bottom:12px;display:flex;gap:20px;align-items:flex-start">
      <div style="flex:1">
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:6px">
          <span style="font-weight:800;font-size:16px">#{{ $r->number }} — {{ $r->name }}</span>
          @if ($currentRegisterId === $r->id)
            <span style="font-size:10.5px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;background:var(--ia-accent);color:var(--ia-accent-text);border-radius:100px;padding:3px 9px">This device</span>
          @endif
        </div>
        <div style="font-size:12.5px;color:var(--ia-muted);margin-bottom:12px;word-break:break-all">
          Display link: {{ url('/pay-display/' . $r->display_token) }}
        </div>
        {{-- welcome-screen logo choice --}}
        <form method="POST" action="{{ route('tenant.register.registers.update', ['id' => $r->id]) }}"
              style="display:flex;align-items:center;gap:8px;margin-bottom:12px">
          @csrf
          <label style="font-size:12.5px;color:var(--ia-muted)">Welcome-screen logo</label>
          {{-- the native select submitted on change; the
               component has no onchange, so the handler at the foot of this
               page listens for its hidden input instead. --}}
          <div style="max-width:210px" data-ssel-submit>
            <x-tenant.searchable-select name="display_logo" :searchable="false"
              :options="['auto' => 'Auto (light, then main)', 'light' => 'Light logo', 'main' => 'Main logo', 'none' => 'No logo']"
              :selected="$r->display_logo ?? 'auto'" any="Auto (light, then main)" noun="logo options" />
          </div>
        </form>
        <div style="display:flex;gap:8px">
          <button class="ia-btn ia-btn--secondary ia-btn--sm" onclick="toggleQr({{ $r->id }})">Show pairing QR</button>
          <form method="POST" action="{{ route('tenant.register.registers.regenerate', ['id' => $r->id]) }}">
            @csrf
            <button class="ia-btn ia-btn--secondary ia-btn--sm" type="submit" data-confirm="Regenerate the pairing link? All screens paired to this register will disconnect.">Regenerate link</button>
          </form>
        </div>
      </div>
      <div id="qr-{{ $r->id }}" data-url="{{ url('/pay-display/' . $r->display_token) }}"
           style="display:none;background:#fff;border-radius:10px;padding:12px;width:170px;height:170px"></div>
    </div>
  @endforeach

  <form method="POST" action="{{ route('tenant.register.registers.store') }}"
        class="rr-add" style="display:flex;gap:10px;margin-top:18px">
    @csrf
    <input name="name" required maxlength="80" placeholder="Register name — e.g. Front Counter"
           class="ia-input" style="flex:1">
    <button class="ia-btn ia-btn--primary" type="submit">Add register</button>
  </form>
</div>

{{-- stage 3 — per-device controls moved to the global
     status pill (top right of every admin page, gear icon). --}}
@php $osEnabled = app(\App\Services\FeatureAccessService::class)->hasAddon(app('tenant'), 'offline_sync'); @endphp
@if ($osEnabled)
<div style="background:var(--ia-panel);border:1px solid var(--ia-border);border-radius:12px;padding:14px 18px;margin-top:22px;font-size:13px;color:var(--ia-muted)">
  <b style="color:var(--ia-text)">Offline sync is active.</b> Status and per-device settings live in the pill at the top right of every page — the ⚙ icon controls snapshot size, refresh, and pausing this device.
</div>
@endif
<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
<script>
function toggleQr(id) {
  const el = document.getElementById('qr-' + id);
  if (el.style.display === 'none') {
    if (!el.dataset.done && typeof qrcode === 'function') {
      const qr = qrcode(0, 'M');
      qr.addData(el.dataset.url);
      qr.make();
      el.innerHTML = qr.createSvgTag({ scalable: true, margin: 0 });
      el.querySelector('svg').style.cssText = 'width:100%;height:100%';
      el.dataset.done = '1';
    }
    el.style.display = 'block';
  } else {
    el.style.display = 'none';
  }
}
</script>
@endsection

{{-- ssel-submit-handler. Replaces the native select's
     onchange="this.form.submit()": the component fires `change` on its hidden
     input, so the logo choice still saves the moment it is picked. --}}
<script>
  document.addEventListener('change', function (e) {
    var host = e.target.closest && e.target.closest('[data-ssel-submit]');
    if (!host || !e.target.classList.contains('ssel-val')) { return; }
    var form = host.closest('form');
    if (form) { form.submit(); }
  });
</script>
