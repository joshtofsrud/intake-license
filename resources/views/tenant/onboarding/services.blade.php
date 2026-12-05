@extends('tenant.onboarding._layout')

@section('extra-styles')
  /* Force wizard colors over tenant theme injection. */
  .screen { color: var(--ia-text); }
  .screen .screen-eyebrow { color: var(--ia-link) !important; }
  .screen .screen-sub { color: var(--ia-text-muted) !important; }
  .screen .btn-primary { color: var(--ia-accent-text) !important; background: var(--ia-accent) !important; }
  .screen .btn-skip { color: var(--ia-text-muted) !important; }

  .field { margin-bottom: 18px; }
  .label {
    display: block; font-size: 12px; font-weight: 600;
    color: var(--ia-text-muted) !important; margin-bottom: 7px;
  }
  .input, .select {
    width: 100%; background: var(--ia-surface-2) !important;
    border: 1px solid var(--ia-border-strong); border-radius: 10px;
    padding: 11px 14px; color: var(--ia-text) !important;
    font-family: inherit; font-size: 14px;
    transition: border-color 0.15s;
  }
  .input:focus, .select:focus { outline: none; border-color: var(--ia-tint); }
  .input.invalid, .select.invalid { border-color: var(--ia-bad); }
  .helper { font-size: 11.5px; color: var(--ia-text-muted) !important; margin-top: 6px; }

  .row-3 {
    display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 12px;
  }
  @media (max-width: 700px) { .row-3 { grid-template-columns: 1fr; } }

  .price-wrap { position: relative; }
  .price-wrap::before {
    content: '$'; position: absolute;
    left: 14px; top: 50%; transform: translateY(-50%);
    color: var(--ia-text-muted); font-size: 14px; font-weight: 500;
    pointer-events: none;
  }
  .price-wrap .input { padding-left: 24px; }

  .existing-list {
    margin-bottom: 22px; padding: 16px;
    background: var(--ia-surface); border: 1px solid var(--ia-border-strong);
    border-radius: 10px;
  }
  .existing-row {
    display: grid; grid-template-columns: 1fr auto auto;
    gap: 12px; align-items: center;
    padding: 10px 0;
    border-bottom: 1px solid var(--ia-border-strong);
    font-size: 13px;
  }
  .existing-row:last-child { border-bottom: none; }
  .existing-row .name { color: var(--ia-text) !important; font-weight: 600; }
  .existing-row .meta { color: var(--ia-text-muted) !important; font-size: 11.5px; }
  .existing-row .price { color: var(--ia-link) !important; font-weight: 700; }
  .existing-label {
    font-size: 10.5px; font-weight: 700; color: var(--ia-text-muted) !important;
    text-transform: uppercase; letter-spacing: 0.08em;
    margin-bottom: 8px;
  }
@endsection

@section('screen')
  <div class="screen-header">
    <div class="screen-eyebrow">Step 5 of 8</div>
    <h2 class="screen-title">What do you offer?</h2>
    <p class="screen-sub">Add your first service so customers have something to book. You can build out your full catalog from the Services section later.</p>
  </div>

  <div id="ob-error" class="err"></div>

  @php
    $existingServices = \App\Models\Tenant\TenantServiceItem::where('tenant_id', $tenant->id)
        ->where('is_active', true)
        ->orderBy('sort_order')
        ->orderBy('id')
        ->take(10)
        ->get();
  @endphp

  @if($existingServices->count() > 0)
    <div class="existing-list">
      <div class="existing-label">{{ $existingServices->count() }} service{{ $existingServices->count() === 1 ? '' : 's' }} already on your booking page</div>
      @foreach($existingServices as $svc)
        <div class="existing-row">
          <div>
            <div class="name">{{ $svc->name }}</div>
            <div class="meta">{{ $svc->duration_minutes }} min</div>
          </div>
          <div class="price">${{ number_format($svc->price_cents / 100, 2) }}</div>
        </div>
      @endforeach
    </div>
  @endif

  <div class="row-3">
    <div class="field">
      <label class="label" for="ob-name">Service name</label>
      <input type="text" class="input" id="ob-name"
             placeholder="e.g., Standard service" maxlength="100">
      <div class="helper">What customers will see when booking.</div>
    </div>

    <div class="field">
      <label class="label" for="ob-duration">Duration</label>
      <select class="select" id="ob-duration">
        <option value="15">15 min</option>
        <option value="30" selected>30 min</option>
        <option value="45">45 min</option>
        <option value="60">1 hour</option>
        <option value="90">1.5 hours</option>
        <option value="120">2 hours</option>
        <option value="180">3 hours</option>
      </select>
      <div class="helper">How long it takes.</div>
    </div>

    <div class="field">
      <label class="label" for="ob-price">Price</label>
      <div class="price-wrap">
        <input type="number" class="input" id="ob-price"
               placeholder="0.00" min="0" step="0.01">
      </div>
      <div class="helper">Customer-facing price.</div>
    </div>
  </div>

  <div class="actions">
    <a href="{{ route('tenant.onboarding.wizard.hours', []) }}" class="btn btn-ghost">← Back</a>
    <button type="button" class="btn btn-primary" id="ob-continue">
      {{ $existingServices->count() > 0 ? 'Add another → Team' : 'Continue → Team' }}
    </button>
      {{-- a real skip. The first service used to be
           mandatory with no way past, which is a hard stop on someone who just
           wants to look around before writing a price list. --}}
      <button type="button" class="btn-skip" id="skipServicesBtn"
              style="background:none;border:0;font:inherit;cursor:pointer;padding:10px 4px">
        Skip for now — add services later
      </button>
  </div>
@endsection

@section('scripts')
<script>
(function () {
  const SAVE_URL = @json(route('tenant.onboarding.wizard.services.save', []));
  const SKIP_OK  = @json($existingServices->count() > 0);

  const nameEl    = document.getElementById('ob-name');
  const durEl     = document.getElementById('ob-duration');
  const priceEl   = document.getElementById('ob-price');
  const cont      = document.getElementById('ob-continue');
  const errBox    = document.getElementById('ob-error');

  function csrf() {
    return document.querySelector('meta[name="csrf-token"]').getAttribute('content');
  }
  function showError(msg) {
    errBox.textContent = msg;
    errBox.classList.add('show');
  }
  function hideError() { errBox.classList.remove('show'); }

  cont.addEventListener('click', async () => {
    hideError();
    nameEl.classList.remove('invalid');
    priceEl.classList.remove('invalid');

    const name  = nameEl.value.trim();
    const dur   = parseInt(durEl.value, 10);
    const price = priceEl.value.trim();

    // SKIP_OK means "a service already exists", so this
    // only ever let someone stop adding MORE. The first service had no way
    // past at all: blank gave the "give your first service a name" banner and
    // that was the end of it. The explicit Skip button below handles that.
    if (!name && SKIP_OK) {
      cont.disabled = true;
      cont.textContent = 'Continuing…';
      window.location.href = @json(route('tenant.onboarding.wizard.team', []));
      return;
    }

    if (!name) {
      nameEl.classList.add('invalid');
      showError('Give your first service a name — or use Skip for now below if you would rather set this up later.');
      return;
    }
    if (price === '' || isNaN(parseFloat(price)) || parseFloat(price) < 0) {
      priceEl.classList.add('invalid');
      showError('Enter a price (use 0 for free).');
      return;
    }

    cont.disabled = true;
    cont.textContent = 'Saving…';

    try {
      const fd = new FormData();
      fd.append('name',     name);
      fd.append('duration', dur);
      fd.append('price',    price);

      const res = await fetch(SAVE_URL, {
        method: 'POST',
        body: fd,
        headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' },
        credentials: 'same-origin',
      });
      if (!res.ok) {
        const text = await res.text();
        throw new Error(`Save failed (${res.status}). ${text.substring(0, 140)}`);
      }
      const json = await res.json();
      // Reload so the new service appears in the existing-list block,
      // and the user can either add another or hit Continue to skip.
      window.location.reload();
    } catch (err) {
      showError(err.message || 'Something went wrong.');
      cont.disabled = false;
      cont.textContent = SKIP_OK ? 'Add another → Team' : 'Continue → Team';
    }
  });
})();

  // goes straight on. Nothing is created, so nothing has
  // to be cleaned up if they never come back to it.
  document.getElementById('skipServicesBtn')?.addEventListener('click', function () {
    this.disabled = true;
    this.textContent = 'Skipping…';
    window.location.href = @json(route('tenant.onboarding.wizard.team', []));
  });
</script>
@endsection
