{{-- open special orders, in two parts:
     1. one scrollable box of items still needing a vendor
     2. a separate box per vendor below, each with its own batch action

     No sticky headers anywhere: the earlier version stuck the vendor header
     to the top of a single shared scroll box, and with a background token
     that does not exist in these themes (--ia-surface-2) it painted
     transparent, so rows scrolled underneath the header text. Separate
     boxes remove the need for stickiness entirely. --}}

<style>
  .sog-box{border:0.5px solid var(--ia-border);border-radius:var(--ia-r-lg);background:var(--ia-surface);margin-bottom:14px;overflow:hidden}
  .sog-box.needs{border-color:color-mix(in srgb, var(--ia-bad) 35%, transparent)}

  .sog-head{background:rgba(0,0,0,.22);border-bottom:0.5px solid var(--ia-border);padding:12px 15px;display:flex;align-items:center;gap:10px;flex-wrap:wrap}
  .sog-name{font-weight:800;font-size:13.5px}
  .sog-name .warn{color:var(--ia-bad)}
  .sog-count{font-size:11.5px;color:var(--ia-text-muted)}
  .sog-act{margin-left:auto;display:flex;align-items:center;gap:8px;flex-wrap:wrap}
  .sog-tot{font-size:12.5px;font-weight:700;font-variant-numeric:tabular-nums}
  .sog-in{background:rgba(0,0,0,.25);border:0.5px solid var(--ia-border);border-radius:8px;color:var(--ia-text);font-family:inherit;font-size:11.5px;padding:6px 8px}

  .sog-freight{display:flex;align-items:center;gap:9px;padding:8px 15px;background:rgba(0,0,0,.12);border-bottom:0.5px solid rgba(255,255,255,.05);font-size:11px}
  .sog-bar{flex:1;min-width:80px;height:4px;border-radius:100px;background:rgba(255,255,255,.09);overflow:hidden}
  .sog-bar span{display:block;height:100%;background:var(--ia-accent)}
  .sog-bar.met span{background:var(--ia-good)}
  .sog-fnote{color:var(--ia-text-muted)}
  .sog-fnote b{color:var(--ia-link)}
  .sog-fnote.met b{color:var(--ia-good)}

  {{-- only the needs-a-vendor list scrolls; vendor boxes size to content --}}
  .sog-body.scrolls{max-height:52vh;overflow-y:auto}
  .sog-body.scrolls::-webkit-scrollbar{width:9px}
  .sog-body.scrolls::-webkit-scrollbar-thumb{background:rgba(255,255,255,.14);border-radius:100px}

  .sog-row{display:flex;align-items:center;gap:12px;padding:12px 15px;border-bottom:0.5px solid rgba(255,255,255,.05);flex-wrap:wrap}
  .sog-row:last-child{border-bottom:none}
  .sog-row:hover{background:rgba(255,255,255,.02)}
  .sog-cb{width:16px;height:16px;border-radius:4px;border:1.5px solid rgba(255,255,255,.25);flex:none;display:inline-flex;align-items:center;justify-content:center;font-size:10px;color:var(--ia-accent-text);font-weight:900;cursor:pointer}
  .sog-cb.on{background:var(--ia-accent);border-color:var(--ia-accent)}
  .sog-cb.on:after{content:"\2713"}
  .sog-ident{flex:1;min-width:200px}
  .sog-nm{font-weight:600;font-size:13.5px;line-height:1.35}
  a.sog-open{color:var(--ia-text);text-decoration:none;display:inline-block}
  a.sog-open:hover{color:var(--ia-link);text-decoration:underline}
  .sog-row .sog-openall{margin-left:auto;flex:none;font-size:11.5px;color:var(--ia-text-muted);text-decoration:none;padding:6px 8px;border-radius:7px}
  .sog-row .sog-openall:hover{color:var(--ia-link)}
  .sog-mt{font-size:11.5px;color:var(--ia-text-muted);margin-top:4px;display:flex;gap:8px;flex-wrap:wrap;align-items:center}
  .sog-pick{display:flex;align-items:center;gap:7px;flex:none}
  .sog-sel{background:rgba(0,0,0,.25);border:0.5px solid var(--ia-border);border-radius:8px;color:var(--ia-text);font-family:inherit;font-size:12px;padding:7px 9px;min-width:210px}
  .sog-sel:focus{outline:none;border-color:var(--ia-accent)}
  .sog-assign{font-family:inherit;font-size:11.5px;font-weight:700;border-radius:8px;padding:7px 12px;cursor:pointer;border:0.5px solid var(--ia-border);background:transparent;color:var(--ia-text-muted);white-space:nowrap}
  .sog-assign:hover{border-color:var(--ia-accent);color:var(--ia-link)}
  .sog-noopt{font-size:11.5px;color:var(--ia-bad);flex:none;max-width:260px;text-align:right}

  .sog-foot{display:flex;align-items:center;gap:10px;padding:4px 3px 0;font-size:11.5px;color:var(--ia-text-muted);flex-wrap:wrap}
  .sog-empty{padding:34px;text-align:center;color:var(--ia-text-muted);font-size:13px}

  @media(max-width:720px){
    .sog-body.scrolls{max-height:none}
    .sog-act{width:100%;margin-left:0}
    .sog-pick{width:100%}
    .sog-sel{flex:1;min-width:0}
    .sog-noopt{text-align:left;max-width:none}
  }
</style>

@php
  $sogAllTotal = 0; $sogNoVendor = 0; $sogVendorsUsed = [];
  foreach ($vgroups as $vid => $rows) {
    foreach ($rows as $r) {
      $opt  = collect($voptions[$r->inventory_item_id] ?? [])->firstWhere('vendor_id', $vid);
      $unit = $opt['cost'] ?? $r->unit_cost_cents_estimated ?? 0;
      if ($vid === '') { $sogNoVendor++; }
      else { $sogAllTotal += (int) $unit * (int) $r->quantity; $sogVendorsUsed[$vid] = true; }
    }
  }
  $sogUnassigned = $vgroups[''] ?? [];
@endphp

{{-- orphans first, and apart. These are not waiting for
     a vendor decision: their sale, work order or line has gone, so nobody is
     waiting for them at all. Leaving them in "Needs a vendor" made the board's
     count read as work when it was debris. --}}
@php
  $sogOrphans    = collect($sogUnassigned)->filter(fn ($so) => in_array($so->id, $orphanIds ?? [], true))->values();
  $sogUnassigned = collect($sogUnassigned)->reject(fn ($so) => in_array($so->id, $orphanIds ?? [], true))->values();
@endphp

@if($sogOrphans->count())
  <div class="sog-box" style="border-color:color-mix(in srgb, var(--ia-bad) 30%, transparent);margin-bottom:14px">
    <div class="sog-head" style="flex-wrap:wrap;gap:8px">
      <span class="sog-name" style="color:var(--ia-bad)">No longer needed</span>
      <span class="sog-count">
        {{ $sogOrphans->count() }} {{ \Illuminate\Support\Str::plural('item', $sogOrphans->count()) }} —
        the sale or work order behind {{ $sogOrphans->count() === 1 ? 'it is' : 'them are' }} gone
      </span>

      <div style="margin-left:auto;display:flex;align-items:center;gap:10px">
        {{-- The interval, said out loud, where the records it affects are.
             A sweep nobody was told about is records vanishing. --}}
        <form method="POST" action="{{ route('tenant.special-orders.cleanup') }}"
              style="display:flex;align-items:center;gap:6px;font-size:11.5px;color:var(--ia-text-dim)">
          @csrf
          <span>Clear automatically after</span>
          <input type="number" name="days" min="0" max="365" value="{{ $cleanupDays ?? 7 }}"
                 style="width:58px;padding:4px 6px;background:var(--ia-input-bg);border:0.5px solid var(--ia-border);
                        border-radius:5px;color:var(--ia-text);font-size:12px">
          <span>days</span>
          <button type="submit" class="ia-btn ia-btn--sm" style="padding:4px 9px">Save</button>
        </form>

        <form method="POST" action="{{ route('tenant.special-orders.clear-orphans') }}"
              onsubmit="return true">
          @csrf
          @foreach($sogOrphans as $so)<input type="hidden" name="ids[]" value="{{ $so->id }}">@endforeach
          <button type="submit" class="ia-btn ia-btn--sm"
                  data-confirm="Cancel {{ $sogOrphans->count() }} special order(s) whose sale or work order has gone? They are cancelled, not deleted — the history stays."
                  style="color:var(--ia-bad);padding:4px 10px">Clear all now</button>
        </form>
      </div>
    </div>

    <div class="sog-body scrolls">
      @foreach($sogOrphans as $so)
        {{-- the same arguments the needs-a-vendor
             block passes. The partial derives $og from $origins itself; what
             it cannot do without is vendorId and selectable. Nothing here is
             selectable: these are not being grouped into a vendor order. --}}
        @include('tenant.special-orders._vendor_group_row', ['so' => $so, 'vendorId' => '', 'selectable' => false])
      @endforeach
    </div>

    <div style="padding:8px 14px;font-size:11.5px;color:var(--ia-text-dim);border-top:0.5px solid var(--ia-border)">
      @if(($cleanupDays ?? 7) === 0)
        <strong>Automatic clearing is off.</strong> These stay until someone clears them.
      @else
        These are cancelled automatically once they have been orphaned for {{ $cleanupDays }}
        {{ \Illuminate\Support\Str::plural('day', $cleanupDays) }}. Cancelled, not deleted — one that
        reached a vendor may have money against it, and its history is the only record of that.
      @endif
    </div>
  </div>
@endif

{{-- ---------- 1. items still needing a vendor: one scrollable box ---------- --}}
@if(count($sogUnassigned))
  <div class="sog-box needs">
    <div class="sog-head">
      <span class="sog-name"><span class="warn">Needs a vendor</span></span>
      <span class="sog-count">{{ count($sogUnassigned) }} {{ \Illuminate\Support\Str::plural('item', count($sogUnassigned)) }} — pick a vendor to move them into a group below</span>
    </div>
    <div class="sog-body scrolls">
      @foreach($sogUnassigned as $so)
        @include('tenant.special-orders._vendor_group_row', ['so' => $so, 'vendorId' => '', 'selectable' => false])
      @endforeach
    </div>
  </div>
@endif

{{-- ---------- 2. one box per vendor ---------- --}}
@forelse($vgroups as $vendorId => $rows)
  @continue($vendorId === '')
  @php
    $vendor = $vvendors[$vendorId] ?? null;
    $groupTotal = 0;
    foreach ($rows as $r) {
      $opt  = collect($voptions[$r->inventory_item_id] ?? [])->firstWhere('vendor_id', $vendorId);
      $unit = $opt['cost'] ?? $r->unit_cost_cents_estimated ?? 0;
      $groupTotal += (int) $unit * (int) $r->quantity;
    }
    $min = $vendor->free_freight_cents ?? null;

    // (copying part numbers moved to the PO, where the order is placed)
  @endphp

  <div class="sog-box" data-vendor="{{ $vendorId }}">
    <div class="sog-head">
      <span class="sog-name">{{ $vendor->name ?? 'Vendor' }}</span>
      <span class="sog-count" data-sog-count>{{ count($rows) }} {{ \Illuminate\Support\Str::plural('item', count($rows)) }}</span>
      <span class="sog-act">
        <span class="sog-tot">${{ number_format($groupTotal / 100, 2) }}</span>
        {{-- MARKER-PO: ordering happens on a PO now, so every order ends up on one --}}
        @php
          $sogDrafts = collect($vdrafts[$vendorId] ?? []);
        @endphp
        @if($sogDrafts->isNotEmpty() && (! auth('tenant')->user() || auth('tenant')->user()->canAccessSection('purchase_orders')))
          <a class="ia-btn" style="padding:7px 13px;font-size:11.5px;text-decoration:none" href="{{ route('tenant.purchase-orders.show', ['id' => $sogDrafts->first()['id']]) }}">Open {{ $sogDrafts->first()['po'] }}</a>
        @endif
        @if(! auth('tenant')->user() || auth('tenant')->user()->canAccessSection('purchase_orders'))
        <button type="button" class="ia-btn ia-btn--primary" style="padding:7px 13px;font-size:11.5px" data-sog-order
                data-vendor-name="{{ $vendor->name ?? 'this vendor' }}" data-drafts='@json($sogDrafts->values())'>
          Add to PO
        </button>
        @endif
      </span>
    </div>

    @if($min)
      @php $pct = min(100, (int) round($groupTotal / max(1, $min) * 100)); $met = $groupTotal >= $min; @endphp
      <div class="sog-freight">
        <span class="sog-bar {{ $met ? 'met' : '' }}"><span style="width:{{ $pct }}%"></span></span>
        <span class="sog-fnote {{ $met ? 'met' : '' }}">
          @if($met)
            <b>free freight met</b> · ${{ number_format($groupTotal / 100, 2) }}
          @else
            <b>${{ number_format(($min - $groupTotal) / 100, 2) }}</b> more for free freight
          @endif
        </span>
      </div>
    @endif

    <div class="sog-body">
      @foreach($rows as $so)
        @include('tenant.special-orders._vendor_group_row', ['so' => $so, 'vendorId' => $vendorId, 'selectable' => true])
      @endforeach
    </div>
  </div>
@empty
@endforelse

@if(!count($vgroups))
  <div class="sog-box"><div class="sog-empty">Nothing waiting to be placed.</div></div>
@endif

<div class="sog-foot">
  <span>
    {{ $total }} open · ${{ number_format($sogAllTotal / 100, 2) }} across
    {{ count($sogVendorsUsed) }} {{ \Illuminate\Support\Str::plural('vendor', count($sogVendorsUsed)) }}
    @if($sogNoVendor) · <span style="color:var(--ia-bad)">{{ $sogNoVendor }} still need a vendor</span> @endif
  </span>
  @if($total > $scrollCap)
    <span style="color:var(--ia-warn)">showing the first {{ $scrollCap }}</span>
  @endif
  <span style="margin-left:auto">
    @if($vcheckedAt) live cost/stock checked {{ $vcheckedAt->diffForHumans() }} @else costs from your catalog; live stock not checked yet @endif
  </span>
</div>

<script>
(function () {
  var assignUrl = {{ \Illuminate\Support\Js::from(route('tenant.special-orders.assign-vendor', ['id' => '__ID__'])) }};
  var batchUrl  = @json(route('tenant.purchase-orders.from-special-orders')); // MARKER-PO
  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;

  function post(url, body) {
    return fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
      body: JSON.stringify(body),
    }).then(function (r) { return r.json(); });
  }

  function refresh(box) {
    if (!box) return;
    var rows = box.querySelectorAll('.sog-row');
    var sel  = box.querySelectorAll('[data-sog-cb].on');
    var c = box.querySelector('[data-sog-count]');
    if (c) c.textContent = rows.length + ' items · ' + sel.length + ' selected';
    var btn = box.querySelector('[data-sog-order]');
    if (btn) btn.disabled = sel.length === 0;
  }

  document.addEventListener('click', function (e) {
    var cb = e.target.closest('[data-sog-cb]');
    if (cb) { cb.classList.toggle('on'); refresh(cb.closest('.sog-box')); return; }

    var as = e.target.closest('[data-sog-assign]');
    if (as) {
      var row = as.closest('.sog-row');
      as.disabled = true;
      post(assignUrl.replace('__ID__', row.dataset.so), { vendor_id: row.querySelector('[data-sog-select]').value })
        .then(function (j) {
          if (j && j.ok) { window.location.reload(); }
          else { as.disabled = false; if (window.IntakeToast) IntakeToast.error((j && j.error) || 'Could not assign.'); }
        })
        .catch(function () { as.disabled = false; if (window.IntakeToast) IntakeToast.error('Network error.'); });
      return;
    }

    var ob = e.target.closest('[data-sog-order]');
    if (ob) {
      // MARKER-PO: add the ticked orders to this vendor's draft PO for their
      // pickup location (a PO ships to one place), or start one.
      var box = ob.closest('.sog-box');
      var rows = Array.prototype.map.call(box.querySelectorAll('[data-sog-cb].on'), function (c) { return c.closest('.sog-row'); });
      if (!rows.length) { if (window.IntakeToast) IntakeToast.error('Nothing selected.'); return; }
      var drafts = []; try { drafts = JSON.parse(ob.getAttribute('data-drafts') || '[]'); } catch (x) {}
      var byLoc = {};
      rows.forEach(function (r) { var k = r.dataset.loc || ''; (byLoc[k] = byLoc[k] || { name: r.dataset.locname || 'your main location', rows: [] }).rows.push(r); });
      var vname = ob.getAttribute('data-vendor-name');
      var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
      var lines = Object.keys(byLoc).map(function (k) {
        var d = drafts.filter(function (x) { return x.l === k; })[0];
        return '<tr><td style="padding:7px 4px;border-bottom:0.5px solid var(--ia-border)">' + byLoc[k].rows.length + ' → ' + (d ? 'draft ' + esc(d.po) : 'a new ' + esc(vname) + ' draft') + ' for ' + esc(byLoc[k].name) + '</td>'
          + '<td style="padding:7px 4px;border-bottom:0.5px solid var(--ia-border);color:var(--ia-text-muted);text-align:right">' + byLoc[k].rows.map(function (r) { return esc(r.dataset.name); }).join(', ') + '</td></tr>';
      }).join('');
      var multi = Object.keys(byLoc).length > 1;
      var back = document.createElement('div');
      back.className = 'ia-confirm-backdrop';
      back.innerHTML = '<div class="ia-confirm-card" style="max-width:560px"><div class="ia-confirm-title">Add ' + rows.length + ' to a ' + esc(vname) + ' PO?</div>'
        + '<div class="ia-confirm-message">They stay Needed until the PO is placed.</div>'
        + '<table style="width:100%;border-collapse:collapse;font-size:13px;margin-bottom:10px">' + lines + '</table>'
        + (multi ? '<div style="font-size:11.5px;color:var(--ia-text-muted);margin-bottom:14px">A PO ships to one location, so orders picked up elsewhere go on that location\'s draft.</div>' : '')
        + '<div class="ia-confirm-actions"><button type="button" class="ia-confirm-btn" data-x>Cancel</button><button type="button" class="ia-confirm-btn ia-confirm-btn--primary" data-go>Add to PO</button></div></div>';
      document.body.appendChild(back); void back.offsetWidth; back.classList.add('is-shown');
      var close = function () { back.classList.remove('is-shown'); setTimeout(function () { back.remove(); }, 160); };
      back.querySelector('[data-x]').onclick = close;
      back.addEventListener('click', function (ev) { if (ev.target === back) close(); });
      back.querySelector('[data-go]').onclick = function () {
        this.disabled = true;
        post(batchUrl, { ids: rows.map(function (r) { return r.dataset.so; }) }).then(function (j) {
          if (j && j.ok) { if (window.IntakeToast) IntakeToast.success(j.message); window.location.href = j.url; }
          else { close(); if (window.IntakeToast) IntakeToast.error((j && (j.error || j.message)) || 'Could not add them.'); }
        }).catch(function () { close(); if (window.IntakeToast) IntakeToast.error('Network error.'); });
      };
    }
  });

  document.querySelectorAll('.sog-box[data-vendor]').forEach(refresh);
})();
</script>
