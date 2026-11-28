@extends('layouts.tenant.app')
@php $pageTitle = 'New inventory item'; @endphp

@section('content')

<div class="ia-page-head">
  <div class="ia-page-head-left">
    <h1 class="ia-page-title">New inventory item</h1>
    <p class="ia-page-subtitle">
      <a href="{{ route('tenant.inventory.index') }}">← Back to inventory</a>
    </p>
  </div>
</div>

@if($errors->any())
  <div class="ia-flash ia-flash--error">
    <strong>Please fix the following:</strong>
    <ul style="margin:8px 0 0 0;padding-left:20px">
      @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
    </ul>
  </div>
@endif

<form method="POST" action="{{ route('tenant.inventory.store') }}"
      data-identify-url="{{ route('tenant.inventory.identify') }}" data-identify-mode="create">
  @csrf
  <input type="hidden" name="duplicate_ok" value="">

  {{-- the barcode is already on an item. --}}
  @if(session('barcode_duplicate'))
    @php $bd = session('barcode_duplicate'); @endphp
    <div class="ia-flash" style="border:0.5px solid var(--ia-accent);margin-bottom:16px">
      <strong>Already in your inventory</strong>
      <div style="margin:6px 0 12px">
        {{ $bd['name'] }}
        · {{ $bd['price'] !== null ? '$' . number_format($bd['price'] / 100, 2) : 'no price' }}
        · {{ $bd['stock'] }} in stock
        · barcode {{ $bd['code'] }}
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <a href="{{ route('tenant.inventory.show', $bd['id']) }}" class="ia-btn ia-btn--secondary ia-btn--sm">Open it</a>
        <a href="{{ route('tenant.inventory.show', $bd['id']) }}?adjust=1" class="ia-btn ia-btn--primary ia-btn--sm">Add stock</a>
        <button type="submit" name="duplicate_ok" value="1" class="ia-btn ia-btn--ghost ia-btn--sm" style="margin-left:auto">It's a different product</button>
      </div>
    </div>
  @endif

  <div class="ia-card" style="margin-bottom:20px">
    <div class="ia-card-head"><span class="ia-card-title">Item details</span></div>
    <div class="ia-card-body">

      {{-- first thing on the form: the question is
           whether this product is already known, and every other field
           depends on the answer.
           look it up before typing it. Picking a row
           fills the fields below AND links the item, so it behaves like an
           imported one from then on: cost updates, rename flags, reordering. --}}
      <div class="ia-form-group" id="cat-lookup-wrap">
        <label class="ia-form-label">Find it in a distributor catalog</label>
        <input type="text" id="cat-lookup" class="ia-input"
               placeholder="Scan a barcode, or type a product name"
               autocomplete="off">
        <div class="ia-form-hint" id="cat-lookup-hint">
          Searches the distributors your shop is connected to. Optional — fill the form in by
          hand for anything they do not carry.
        </div>
        <div id="cat-lookup-results" style="display:none;margin-top:8px;border:0.5px solid var(--ia-border);border-radius:6px;max-height:280px;overflow:auto"></div>
        <input type="hidden" name="distributor_catalog_id" id="cat-chosen-id" value="">
        <div id="cat-chosen" style="display:none;margin-top:8px;padding:8px 10px;border:0.5px solid var(--ia-accent);border-radius:6px;font-size:12.5px">
          <span id="cat-chosen-label"></span>
          <button type="button" id="cat-clear" class="ia-btn ia-btn--sm" style="margin-left:8px">Unlink</button>
        </div>
      </div>

      <div class="ia-input-grid-2">
        <div class="ia-form-group">
          <label class="ia-form-label">Name <span class="ia-required">*</span></label>
          <input type="text" name="name" class="ia-input" required value="{{ old('name') }}">
        </div>
        <div class="ia-form-group">
          <label class="ia-form-label">SKU <span class="ia-required">*</span></label>
          <div style="display:flex;gap:8px">
            <input type="text" name="sku" class="ia-input" required value="{{ old('sku') }}"
              placeholder="Your own code for this item" style="flex:1;min-width:0">
            <button type="button" class="ia-btn ia-btn--secondary ia-btn--sm" data-sku-generate="{{ route('tenant.inventory.sku.next') }}">Generate</button>
          </div>
          <div class="ia-form-hint">Must be unique within your shop. Generate uses your prefix, {{ \App\Support\SkuNumbering::prefix($currentTenant) }}, set in Settings &rsaquo; Business.</div>
        </div>
      </div>

      {{-- these three are what link an item to a
           distributor catalog. Without them a hand-entered item matches
           nothing, never updates its cost, and cannot be reordered. --}}
      
      <div class="ia-form-row">
        <div class="ia-form-group">
          <label class="ia-form-label">Barcode (UPC)</label>
          <input type="text" name="catalog_upc" class="ia-input ia-scan-field"
                 value="{{ old('catalog_upc') }}" placeholder="Scan or type">
          <div class="ia-form-hint">The number under the barcode. Not the same as your SKU.</div>
        </div>
        <div class="ia-form-group">
          <label class="ia-form-label">EAN</label>
          <input type="text" name="catalog_ean" class="ia-input ia-scan-field"
                 value="{{ old('catalog_ean') }}" placeholder="If different from the barcode">
        </div>
      </div>

      <div class="ia-form-row">
        <div class="ia-form-group">
          <label class="ia-form-label">Manufacturer part number</label>
          <input type="text" name="catalog_mpn" class="ia-input ia-scan-field"
                 value="{{ old('catalog_mpn') }}" placeholder="Supplier or maker code">
          <div class="ia-form-hint">The maker's own code, if you have it.</div>
        </div>
        <div class="ia-form-group"></div>
      </div>

      <div class="ia-form-group">
        <div class="nc-lbl"><label class="ia-form-label">Category <span class="ia-required">*</span></label>
          @if(\Illuminate\Support\Facades\Route::has('tenant.inventory.categories.quick'))<button type="button" class="nc-add" id="ncOpen">+ New category</button>@endif</div>
        {{-- see edit.blade.php --}}
        @php
          $catOpts = [];
          foreach ($categories as $opt) {
              // one marker per level, so a grandchild
              // reads as a grandchild instead of a sibling of its parent.
              $catOpts[$opt['cat']->id] = str_repeat("\u{00A0}\u{00A0}\u{00A0}", max(0, $opt['depth'] - 1))
                  . ($opt['depth'] ? '└ ' : '') . $opt['cat']->name;
          }
        @endphp
        <x-tenant.searchable-select name="category_id" :options="$catOpts"
          :selected="old('category_id') ?? ''"
          any="— Select a category —" noun="categories" :searchable="count($catOpts) >= 12" />
        @include('tenant.inventory._partials.new-category', ['catOpts' => $catOpts])
        
      </div>

      {{-- patch-99 color/size fields --}}
      <div class="ia-input-grid-2">
        <div class="ia-form-group">
          <label class="ia-form-label">Color</label>
          <input type="text" name="color" class="ia-input" maxlength="60" value="{{ old('color') }}" placeholder="Color or finish">
        </div>
        <div class="ia-form-group">
          <label class="ia-form-label">Size</label>
          <input type="text" name="size" class="ia-input" maxlength="60" value="{{ old('size') }}" placeholder="Size or dimensions">
        </div>
      </div>

      <div class="ia-form-group">
        <label class="ia-form-label">Description</label>
        <textarea name="description" class="ia-input" rows="3">{{ old('description') }}</textarea>
      </div>

    </div>
  </div>

  <div class="ia-card" style="margin-bottom:20px;border-left:4px solid var(--ia-accent)">
    <div class="ia-card-head">
      <span class="ia-card-title">Your settings</span>
      <span style="font-size:12px;color:var(--ia-text-muted);margin-left:8px">Never overwritten by distributor sync</span>
    </div>
    <div class="ia-card-body">

      <div class="ia-input-grid-2">
        <div class="ia-form-group">
          <label class="ia-form-label">Your cost ($)</label>
          <input type="number" step="0.01" min="0" name="shop_cost_dollars" class="ia-input" value="{{ old('shop_cost_dollars') }}">
        </div>
        <div class="ia-form-group">
          <label class="ia-form-label">Sell price ($)</label>
          <input type="number" step="0.01" min="0" name="shop_sell_price_dollars" class="ia-input" value="{{ old('shop_sell_price_dollars') }}">
        </div>
      </div>

      {{-- MARKER-SHOP-SEARCH-V2: a "was" price makes the item show as on sale online --}}
      <div class="ia-input-grid-2">
        <div class="ia-form-group">
          <label class="ia-form-label">Was price ($) <span style="font-weight:400;color:var(--ia-text-muted)">optional</span></label>
          <input type="number" step="0.01" min="0" name="compare_at_dollars" class="ia-input" value="{{ old('compare_at_dollars') }}">
        </div>
        <div class="ia-form-group" style="align-self:end">
          <div style="font-size:12px;color:var(--ia-text-muted);line-height:1.45;padding-bottom:10px">Online, a was price above the sell price shows crossed out with a Sale badge, and the item appears under "On sale". Leave it empty when the item is not on sale.</div>
        </div>
      </div>

      <div class="ia-input-grid-2">
        <div class="ia-form-group">
          <label class="ia-form-label">Reorder when stock hits</label>
          <input type="number" min="0" name="shop_reorder_threshold" class="ia-input" value="{{ old('shop_reorder_threshold') }}">
          <div class="ia-form-hint">Triggers a low-stock alert.</div>
        </div>
        <div class="ia-form-group">
          <label class="ia-form-label">Reorder quantity</label>
          <input type="number" min="1" name="shop_reorder_quantity" class="ia-input" value="{{ old('shop_reorder_quantity') }}">
          <div class="ia-form-hint">How many to order when reordering.</div>
        </div>
      </div>

      <div class="ia-input-grid-2">
        <div class="ia-form-group">
          <label class="ia-form-label">Bin location</label>
          <input type="text" name="shop_bin_location" class="ia-input" value="{{ old('shop_bin_location') }}"
            placeholder="e.g. A-3-2">
        </div>
        <div class="ia-form-group">
          <label class="ia-form-label">Case quantity</label>
          <input type="number" min="1" name="shop_case_quantity" class="ia-input" value="{{ old('shop_case_quantity') }}">
          <div class="ia-form-hint">Units per case from your distributor.</div>
        </div>
      </div>

      <div class="ia-form-group">
        <label class="ia-form-label">
          <input type="hidden" name="allow_oversell" value="0" data-marker="MARKER-CHECKBOX-OFF"><input type="checkbox" name="allow_oversell" value="1" {{ old('allow_oversell', '1') === '1' ? 'checked' : '' }}>
          Allow selling below zero stock (recommended)
        </label>
        <div class="ia-form-hint">When on, sales go through even if stock count is 0. We log oversold sales for you to reconcile later.</div>
      </div>

    </div>
  </div>

  <div class="ia-card" style="margin-bottom:20px">
    <div class="ia-card-head"><span class="ia-card-title">Starting stock (optional)</span></div>
    <div class="ia-card-body">
      <div class="ia-form-group">
        <label class="ia-form-label">How many do you have on hand right now?</label>
        <input type="number" min="0" name="initial_stock" class="ia-input" value="{{ old('initial_stock', 0) }}" style="max-width:200px">
        <div class="ia-form-hint">Records this as the initial stock at your default location. You can adjust per-location after creating the item.</div>
      </div>
    </div>
  </div>

  @include('tenant.inventory._sources')

  <div style="display:flex;gap:8px;justify-content:flex-end">
    <a href="{{ route('tenant.inventory.index') }}" class="ia-btn ia-btn--ghost">Cancel</a>
    <button type="submit" class="ia-btn ia-btn--primary">Create item</button>
  </div>
</form>

@endsection

@push('scripts')
<script src="{{ asset('js/tenant/item-identify.js') }}?v=2"></script>
<script>
// barcode scanners send Enter the moment they finish
// reading. On a form that submits on Enter this saves a half-filled item and
// clears the screen, which is why WMM had been typing everything else FIRST and
// scanning last. These fields swallow it and move on instead.
document.querySelectorAll('.ia-scan-field').forEach(function (el) {
  el.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter') { return; }
    e.preventDefault();
    var fields = Array.prototype.slice.call(document.querySelectorAll('input, select, textarea'));
    var i = fields.indexOf(el);
    if (i > -1 && fields[i + 1]) { fields[i + 1].focus(); }
  });
});

(function () {
  var box     = document.getElementById('cat-lookup');
  var results = document.getElementById('cat-lookup-results');
  var hint    = document.getElementById('cat-lookup-hint');
  var chosen  = document.getElementById('cat-chosen');
  var label   = document.getElementById('cat-chosen-label');
  var hidden  = document.getElementById('cat-chosen-id');
  if (!box) { return; }

  var timer = null;
  var rows  = [];

  function val(name) { return document.querySelector('[name="' + name + '"]'); }

  function setIfEmpty(name, v) {
    var el = val(name);
    if (el && v !== null && v !== undefined && v !== '' && !el.value) { el.value = v; }
  }

  box.addEventListener('keydown', function (e) {
    // A scanner firing Enter here must search, never submit the form.
    if (e.key === 'Enter') { e.preventDefault(); run(); }
  });

  box.addEventListener('input', function () {
    clearTimeout(timer);
    timer = setTimeout(run, 250);
  });

  function run() {
    var q = box.value.trim();
    if (q.length < 3) { results.style.display = 'none'; return; }

    fetch('{{ route('tenant.inventory.catalog-lookup') }}?q=' + encodeURIComponent(q), {
      headers: { 'Accept': 'application/json' }
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        rows = data.rows || [];

        if (data.note === 'no_subscriptions') {
          hint.textContent = 'Your shop is not connected to any distributor catalogs yet, so there is nothing to search. Fill the form in by hand.';
          results.style.display = 'none';
          return;
        }
        if (!rows.length) {
          results.innerHTML = '<div style="padding:10px 12px;font-size:12.5px;color:var(--ia-text-dim)">Nothing matched. Fill the form in by hand.</div>';
          results.style.display = '';
          return;
        }

        results.innerHTML = rows.map(function (r, i) {
          var bits = [r.manufacturer, r.product_key, r.upc || r.ean].filter(Boolean).join(' · ');
          return '<button type="button" data-i="' + i + '" style="display:block;width:100%;text-align:left;background:none;border:0;border-bottom:0.5px solid var(--ia-border);padding:9px 12px;color:var(--ia-text);cursor:pointer;font-family:inherit">'
            + '<div style="font-size:13px">' + escapeHtml(r.name || '') + '</div>'
            + '<div style="font-size:11.5px;color:var(--ia-text-dim)">' + escapeHtml(r.distributor + ' · ' + bits) + '</div>'
            + '</button>';
        }).join('');
        results.style.display = '';
      })
      .catch(function () {
        results.innerHTML = '<div style="padding:10px 12px;font-size:12.5px;color:var(--ia-text-dim)">Lookup failed. Fill the form in by hand.</div>';
        results.style.display = '';
      });
  }

  results.addEventListener('click', function (e) {
    var btn = e.target.closest('button[data-i]');
    if (!btn) { return; }
    var r = rows[parseInt(btn.dataset.i, 10)];
    if (!r) { return; }

    // Only ever fills blanks — anything already typed is the shop's own choice.
    setIfEmpty('name', r.name);
    // not every catalog row carries a product_key, and
    // an empty SKU on a required field sends the user back to typing one.
    setIfEmpty('sku', r.product_key || r.variant_no || r.mpn);
    setIfEmpty('description', r.description);
    setIfEmpty('catalog_upc', r.upc);
    setIfEmpty('catalog_ean', r.ean);
    setIfEmpty('catalog_mpn', r.mpn);
    setIfEmpty('color', r.color);
    setIfEmpty('size', r.size);
    setIfEmpty('shop_cost_dollars', r.cost);
    setIfEmpty('shop_sell_price_dollars', r.map || r.msrp);
    setIfEmpty('shop_case_quantity', r.case_qty);

    hidden.value = r.id;
    // the full title is already in the Name field
    // directly above; repeating it here and in the result row put the same
    // 90 characters on screen three times. Identify the LINK, not the product.
    label.textContent = 'Linked to ' + r.distributor
      + (r.product_key ? ' · ' + r.product_key : '')
      + (r.upc || r.ean ? ' · ' + (r.upc || r.ean) : '');
    chosen.style.display = '';
    results.style.display = 'none';
    results.innerHTML = '';
    box.value = '';
  });

  document.getElementById('cat-clear').addEventListener('click', function () {
    hidden.value = '';
    chosen.style.display = 'none';
  });

  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
})();
</script>
@endpush
