@extends('layouts.tenant.app')
{{-- MARKER-TZ-LOCAL: stamps shown in the shop's time zone, not UTC --}}
@php
  // Option A (buy-box) item page, now live. Media + specs
  // left, sticky summary (status / price / margin / stock / identity) right,
  // tabbed Activity / Special orders / Sourced from below.
  $pageTitle = $item->name;
  $isMultiLocation = $locations->count() > 1;

  $itemLocByLocId = [];
  foreach ($item->locations as $il) {
      $itemLocByLocId[$il->location_id] = $il;
  }

  $reasonCodes = [
    'damaged' => 'Damaged',
    'expired' => 'Expired',
    'theft_shrinkage' => 'Theft / shrinkage',
    'count_correction' => 'Count correction',
    'found' => 'Found unexpectedly',
    'vendor_credit' => 'Returned to vendor',
    'donation' => 'Donation',
    'internal_use' => 'Internal use',
    'display' => 'Moved to display',
    'sample' => 'Sample / giveaway',
    'other' => 'Other (specify)',
  ];

  $movementTypeLabels = [
    'sale' => 'Sale', 'sale_void' => 'Sale voided', 'refund' => 'Refund',
    'receive' => 'Received', 'adjustment' => 'Adjustment',
    'transfer_out' => 'Transfer out', 'transfer_in' => 'Transfer in',
    'initial' => 'Initial stock',
    // a movement with no label renders blank on the one
    // page someone opens when a count looks wrong. merge_in / merge_out are
    // new; appointment / appointment_refund have been missing since they were
    // added to the enum.
    'merge_in' => 'Merged in', 'merge_out' => 'Merged out',
    'reserve' => 'Held for layaway', 'release' => 'Released from layaway',
    'appointment' => 'Used on a job', 'appointment_refund' => 'Returned from a job',
  ];

  $money = fn ($c) => $c !== null ? '$' . number_format($c / 100, 2) : '—';

  // --- here / status / locations (from show.blade.php hero) ---
  $hereIl = $currentLocation ? ($itemLocByLocId[$currentLocation->id] ?? null) : null;
  $hereStock = $hereIl ? (int) $hereIl->computed_stock_count : 0;
  $hereThreshold = $hereIl?->shop_reorder_threshold ?? $item->shop_reorder_threshold;
  if ($hereStock < 0) {
    $status = ['copy' => 'Oversold by ' . abs($hereStock), 'tone' => 'red'];
  } elseif ($hereStock === 0) {
    $status = ['copy' => 'Out of stock', 'tone' => 'red'];
  } elseif ($hereThreshold !== null && $hereStock <= $hereThreshold) {
    $status = ['copy' => 'Low — reorder soon', 'tone' => 'amber'];
  } else {
    $status = ['copy' => 'In stock', 'tone' => 'green'];
  }
  $otherLocations = $locations->filter(fn ($l) => !$currentLocation || $l->id !== $currentLocation->id);
  $totalAcrossLocations = (int) $item->computed_stock_count;

  // every distributor that can supply this item.
  //
  // This used to pick the FIRST vendor whose distributor_code was 'HLC' and
  // treat it as the item's cost and availability. On a BTI item that found
  // nothing, so the page showed blanks while Identity said "Source BTI".
  $infoCatalogId = $item->distributor_catalog_id;

  // the short names master admin set for supplier warehouses ("Q-Central", "FL"),
  // keyed "DIST|code"; a warehouse not listed falls back to its feed name
  $whLabels = \App\Services\Distributors\WarehouseRegistry::ready()
      ? \App\Models\DistributionWarehouse::query()->get()->mapWithKeys(fn ($w) => [strtoupper($w->distributor_code) . '|' . $w->code => $w->label()])->all()
      : [];

  // no filter. This used to keep only rows with a
  // distributor_code, which silently hid every hand-added vendor and left an
  // item sourced only from those with no Sourcing card at all.
  $distLabel = fn ($c) => app(\App\Services\Distributors\DistributorRegistry::class)->label((string) $c);
  $sources = $item->vendors
      ->map(function ($v) use ($infoCatalogId, $distLabel) {
          $cost = $v->pivot->live_cost_cents ?? $v->pivot->unit_cost_cents;
          return (object) [
              'vendor'    => $v,
              'code'      => $v->pivot->distributor_code,
              // what to show in the first column, and
              // whether tier-2 owns this row's cost.
              'label'     => filled($v->pivot->distributor_code ?? null)
                  ? $distLabel($v->pivot->distributor_code)
                  : $v->name,
              // MARKER-ITEM-WAREHOUSES: each warehouse's stock and restock
              // date, as the last sync reported them [{c, n, q, eta}].
              'wh'        => (function ($raw) {
                  $w = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
                  return array_values(array_filter($w, 'is_array'));
              })($v->pivot->live_warehouses ?? null),
              'manual'    => ! filled($v->pivot->distributor_code ?? null),
              'sku'       => $v->pivot->vendor_sku,
              'cost'      => $cost,
              'avail'     => $v->pivot->live_avail,
              'lead'      => $v->pivot->lead_time_days,
              'checked'   => $v->pivot->live_checked_at
                  ? \Illuminate\Support\Carbon::parse($v->pivot->live_checked_at) : null,
              // Which source supplies the name, description and specs.
              'is_info'   => $infoCatalogId && $v->pivot->distributor_catalog_id === $infoCatalogId,
              // A source that has never been synced is not the same as one
              // reporting nothing.
              'synced'    => $v->pivot->live_checked_at !== null,
          ];
      })
      // Cheapest first; a source with no cost sorts last rather than as free.
      ->sortBy(fn ($r) => $r->cost ?? PHP_INT_MAX)
      ->values();

  $bestCost = $sources->pluck('cost')->filter()->min();

  // Kept so the rest of the page still renders while it references them.
  $liveCost = $bestCost;
  $liveAvail = $sources->pluck('avail')->filter(fn ($a) => $a !== null)->max();
  $liveChecked = $sources->pluck('checked')->filter()->max();

  // --- effective + margin ---
  $effSell = $item->effectiveSellPriceCents();
  $effCost = $item->effectiveCostCents();
  $margin = ($effSell && $effCost && $effSell > 0) ? round(($effSell - $effCost) / $effSell * 100, 1) : null;

  // --- catalog image + specs ---
  $catImages = $item->distributorCatalog?->images ?? [];

  // QBP gives file names, not URLs. The URL prefix
  // belongs to THIS tenant's CLS subscription (it embeds their Image Service
  // ID), so it is read per tenant and never shared. License requires
  // hotlinking: these URLs are the only permitted display mechanism.
  $catCode  = $item->distributorCatalog?->distributor_code;
  // one copy of the URL logic lives in CatalogImages;
  // this page only keeps the prefix lookup for its "needs a CLS key" notice.
  $clsPrefix = $catCode === 'QBP' ? \App\Support\CatalogImages::qbpClsPrefix() : null;
  $catAttrs  = $item->distributorCatalog?->attributes ?? [];
  // BTI ships \n in group_text as LITERAL characters,
  // so the specs card rendered "\n - Redesigned Trail…". Repaired at display;
  // the durable fix is an unescape transform in the field map.
  $catDesc   = $item->distributorCatalog?->description;
  if ($catDesc) {
      $catDesc = str_replace(['\\n', '\\r'], "\n", $catDesc);
  }
  $hideAttr  = ['inner pack','master pack','legacy #','legacy','ean','unit of measure',
               'shipping length (l)','shipping width (w)','shipping height (h)','shipping weight','case quantity'];
  $specRows = collect($catAttrs)
    ->filter(fn ($a) => is_array($a) && isset($a['Name'], $a['Value']) && trim((string) $a['Value']) !== '')
    ->reject(fn ($a) => in_array(strtolower(trim((string) $a['Name'])), $hideAttr, true));

  // --- special orders ---
  $openSos = $item->specialOrders->whereIn('status', ['needed', 'ordered', 'arrived'])->sortBy('expected_arrival_date');
  $closedSos = $item->specialOrders->whereIn('status', ['pulled', 'cancelled'])->sortByDesc('updated_at')->take(5);
  $onOrderQty = $openSos->sum('quantity');

  // the shop's own brand wins over the catalog's,
  // the same precedence cost uses. Before this, an item with no catalog link
  // simply had no brand.
  $brand = $item->shop_brand ?: $item->distributorCatalog?->manufacturer;
@endphp

@section('content')

<div class="ia-page-head">
  <div class="ia-page-head-left">
    <h1 class="ia-page-title">{{ $item->name }}</h1>
    <p class="ia-page-subtitle">
      <a href="{{ route('tenant.inventory.index') }}">← Inventory</a>
      &nbsp;·&nbsp;
      <code>{{ $item->sku }}</code>
      @if($item->category)&nbsp;·&nbsp; {{ $item->category->name }}@endif
      @php $mpn = $item->distributorCatalog?->manufacturer_sku; @endphp
      @if($mpn)&nbsp;·&nbsp; MPN <code>{{ $mpn }}</code>@endif
    </p>
    {{-- old identifiers that still resolve here. Said
         out loud, because a label that scans to a differently-named item
         looks like a bug unless the page explains it. --}}
    @if($item->aliases->isNotEmpty())
      <p style="font-size:12px;color:var(--ia-text-dim);margin-top:4px">
        Also scans as
        @foreach($item->aliases as $al)
          <code title="{{ ucfirst($al->source) }} · was the {{ strtoupper($al->kind) }} of a merged item">{{ $al->code }}</code>@if(! $loop->last), @endif
        @endforeach
        <span style="opacity:.7">— from items merged into this one</span>
      </p>
    @endif
  </div>
  <div class="ia-page-actions">
    {{-- archiving belongs here, away from Save. --}}
    @if($item->trashed() && $item->merged_into_id)
      {{-- merged, not archived. Restoring would bring
           back an empty record: its stock, history and vendors belong to the
           survivor now, and its SKU may have been reused since. --}}
      <a href="{{ route('tenant.inventory.show', $item->merged_into_id) }}"
         class="ia-btn ia-btn--primary">Go to the item this was merged into</a>
    @elseif($item->trashed())
      <form method="POST" action="{{ route('tenant.inventory.restore', $item->id) }}">
        @csrf
        <button type="submit" class="ia-btn ia-btn--primary">Restore item</button>
      </form>
    @else
      <form method="POST" action="{{ route('tenant.inventory.destroy', $item->id) }}"
            onsubmit="if (this.dataset.ok) return true; event.preventDefault(); var f = this; IntakeConfirm.show({ title: 'Archive this item?', message: 'It disappears from search and the register, but nothing is lost. You can restore it from Inventory, Archived.', confirmText: 'Archive', danger: true }).then(function (ok) { if (ok) { f.dataset.ok = '1'; f.submit(); } }); return false;">
        @csrf
        @method('DELETE')
        <button type="submit" class="ia-btn ia-btn--ghost" style="color:var(--ia-error)">Archive</button>
      </form>
      {{-- MARKER-LABELS --}}
      <button type="button" class="ia-btn ia-btn--secondary" onclick="openLabels({ items: [@js((string) $item->id)] })">Print labels</button>
      <a href="{{ route('tenant.inventory.edit', $item->id) }}" class="ia-btn ia-btn--secondary">Edit</a>
      @if($posStock ?? false){{-- MARKER-POS-STOCK-OWNED --}}
        <span class="ia-btn ia-btn--secondary" style="cursor:default;opacity:.8">Stock from Connected POS <button type="button" class="ia-tip" aria-label="What this means">i</button><span class="ia-tip-text" hidden>Change the count in your Connected POS. It updates here within a minute.</span></span>
      @else
      <button type="button" class="ia-btn ia-btn--primary" onclick="iaShowAdjust()">Adjust stock</button>
      @endif
    @endif
  </div>
</div>

@if(session('flash'))
  <div class="ia-flash ia-flash--{{ session('flash')['type'] }}">{{ session('flash')['message'] }}</div>
@endif
@if($errors->any())
  <div class="ia-flash ia-flash--error">
    @foreach($errors->all() as $error){{ $error }}<br>@endforeach
  </div>
@endif

{{-- Adjust stock form (hidden until button clicked) --}}
<div id="adjust-stock-card" class="ia-card" style="display:{{ $errors->has('reason_code') || $errors->has('reason_text') || $errors->has('new_count') ? 'block' : 'none' }};margin-bottom:20px;border-left:4px solid var(--ia-tint)">
  <div class="ia-card-head">
    <span class="ia-card-title">Adjust stock</span>
    <button type="button" class="ia-card-action" onclick="iaHideAdjust()">Cancel</button>
  </div>
  <form method="POST" action="{{ route('tenant.inventory.stock', $item->id) }}">
    @csrf
    <div class="ia-card-body">
      @if($isMultiLocation)
        <div class="ia-form-group">
          <label class="ia-form-label">Location <span class="ia-required">*</span></label>
          <select name="location_id" class="ia-input" required>
            @foreach($locations as $loc)
              <option value="{{ $loc->id }}" @selected(old('location_id') === $loc->id)>
                {{ $loc->name }} ({{ $itemLocByLocId[$loc->id]->computed_stock_count ?? 0 }} on hand)
              </option>
            @endforeach
          </select>
        </div>
      @else
        @php $singleLoc = $locations->first(); @endphp
        <input type="hidden" name="location_id" value="{{ $singleLoc->id }}">
      @endif

      <div class="ia-input-grid-2">
        <div class="ia-form-group">
          <label class="ia-form-label">New count <span class="ia-required">*</span></label>
          <input type="number" min="0" name="new_count" class="ia-input" required value="{{ old('new_count') }}">
          <div class="ia-form-hint">The actual count on hand right now. We'll calculate the difference.</div>
        </div>
        {{-- stock coming in at a known price feeds your
             received cost, same as a receive. Leave blank to move quantity only. --}}
        <div class="ia-form-group">
          <label class="ia-form-label">Cost per unit ($)</label>
          <input type="number" min="0" step="0.01" name="unit_cost" class="ia-input" value="{{ old('unit_cost') }}"
                 placeholder="{{ $item->effectiveCostCents() !== null ? number_format($item->effectiveCostCents() / 100, 2) : 'optional' }}">
          <div class="ia-form-hint">Only used when the count goes up. Sets your received cost; blank leaves cost alone.</div>
        </div>
        <div class="ia-form-group">
          <label class="ia-form-label">Reason <span class="ia-required">*</span></label>
          <select name="reason_code" class="ia-input" required onchange="document.getElementById('reason-other-row').style.display = this.value === 'other' ? '' : 'none'">
            <option value="">Select reason…</option>
            @foreach($reasonCodes as $code => $label)
              <option value="{{ $code }}" @selected(old('reason_code') === $code)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
      </div>

      <div id="reason-other-row" class="ia-form-group" style="display:{{ old('reason_code') === 'other' ? '' : 'none' }}">
        <label class="ia-form-label">Reason details <span class="ia-required">*</span></label>
        <input type="text" name="reason_text" class="ia-input" value="{{ old('reason_text') }}" maxlength="500">
      </div>

      <div class="ia-form-group">
        <label class="ia-form-label">Notes (optional)</label>
        <textarea name="notes" class="ia-input" rows="2" maxlength="1000">{{ old('notes') }}</textarea>
      </div>
    </div>
    <div class="ia-card-foot" style="display:flex;gap:8px;justify-content:flex-end;padding:12px 16px">
      <button type="submit" class="ia-btn ia-btn--primary">Save adjustment</button>
    </div>
  </form>
</div>

{{-- ============ A LAYOUT: media + specs left, sticky summary right ============ --}}
<div class="ia-show-grid">

  <div class="ia-show-main">

    {{-- Media --}}
    <div class="ia-card">
      <div class="ia-card-body">
        @php
          // a slash comment, not
          // a Blade one. Inside a @php block a Blade comment is passed through
          // to PHP verbatim and the view then fails to compile.
          $imgSrcs = collect(\App\Support\CatalogImages::urls($catImages, $catCode));

          // Names present but no license to display them — worth saying,
          // because "no image" and "no CLS key" have different fixes.
          $imagesNeedCls = $imgSrcs->isEmpty() && ! empty($catImages) && $catCode === 'QBP' && ! $clsPrefix;
        @endphp
        {{-- one strip for both sources. displayImages()
             is the single definition of the order, so this page, the storefront
             and the register cannot disagree about which photo comes first. --}}
        @php $allImgs = $item->displayImages(); @endphp

        @if(count($allImgs))
          @php $firstVisible = collect($allImgs)->firstWhere('hidden', false); @endphp

          @if($firstVisible)
            <div class="ia-media-main"><img id="ia-media-hero" src="{{ $firstVisible['url'] }}" alt="{{ $item->name }}"></div>
          @endif

          <div class="ia-media-thumbs" id="ia-img-strip">
            @foreach($allImgs as $i => $img)
              <div class="ia-img-cell @if($img['hidden']) is-off @endif"
                   data-join="{{ $img['join_id'] }}"
                   data-src="{{ $img['url'] }}"
                   data-source="{{ $img['source'] }}"
                   @if($img['source'] === 'tenant') draggable="true" @endif>
                <button type="button" class="ia-media-thumb @if($firstVisible && $img['url'] === $firstVisible['url']) is-active @endif"
                        data-src="{{ $img['url'] }}" onclick="iaPickImage(this)">
                  <img src="{{ $img['url'] }}" alt="">
                </button>

                <span class="ia-img-badge">{{ $img['source'] === 'tenant' ? 'Yours' : ($item->distributorCatalog?->distributor_code ? $distLabel($item->distributorCatalog->distributor_code) : 'Distributor') }}</span>

                @if($img['source'] === 'tenant')
                  <button type="button" class="ia-img-x" title="Remove from this item"
                          onclick="iaDetach('{{ $img['join_id'] }}', this)">×</button>
                @else
                  <button type="button" class="ia-img-x" title="{{ $img['hidden'] ? 'Show this image again' : 'Hide this image' }}"
                          onclick="iaToggleCat('{{ $img['url'] }}', this)">{{ $img['hidden'] ? '+' : '−' }}</button>
                @endif
              </div>
            @endforeach
          </div>

          <div class="ia-media-cap">
            @php
              $mine   = collect($allImgs)->where('source', 'tenant')->count();
              $theirs = collect($allImgs)->where('source', 'distributor')->count();
              $off    = collect($allImgs)->where('hidden', true)->count();
            @endphp
            {{-- legend, because none of this is visible
                 from looking at the pictures. --}}
            {{-- @endif on its own line. Written inline
                 as "off@endif" it was not a directive at all: Blade requires a
                 non-word character before the @, so it compiled as literal text
                 and left the @if open to the end of the file. --}}
            {{ $mine }} of yours, {{ $theirs }} from {{ $item->distributorCatalog?->distributor_name ?? 'the distributor' }}
            @if($off)
              , {{ $off }} switched off
            @endif
            .
            The first one shown is the thumbnail everywhere else.
            Switching a distributor image off only affects this shop — nothing is deleted,
            and if the distributor replaces that image the new one will appear.
            Drag your own photos to reorder them.
          </div>

        @elseif($imagesNeedCls)
          {{-- this used to blame a missing CLS key, which
               sent people to a field that was already filled. The key is
               platform-wide; what's missing here is THIS shop's image URL
               prefix, which is fetched from QBP, not typed in. --}}
          <div class="ia-media-empty">
            {{ count($catImages) }} QBP image{{ count($catImages) === 1 ? '' : 's' }} available, but this shop's
            QBP image address hasn't been fetched yet. It refreshes automatically every few days,
            or an admin can run it now with <code>php artisan qbp:cls-refresh</code>.
          </div>
        @else
          <div class="ia-media-empty">No pictures yet — add one below.</div>
        @endif

        {{-- outside the branch above on purpose. It
             used to live inside the has-images case, so an item with no
             pictures showed "add one below" and then nothing to add with. --}}
        <div class="ia-img-add">
          <label class="ia-btn ia-btn--sm" style="cursor:pointer;margin:0">
            <input type="file" accept="image/jpeg,image/png,image/gif,image/webp"
                   data-max-bytes="{{ (int) config('intake.image_quotas.per_file_bytes') }}"
                   style="display:none" onchange="iaUploadImage(this)">
            Add a photo
          </label>
          <span class="ia-img-status" id="ia-img-status"></span>
          <span style="font-size:11.5px;color:var(--ia-text-dim)">
            JPEG, PNG, GIF or WebP · up to {{ round(((int) config('intake.image_quotas.per_file_bytes')) / 1024 / 1024, 1) }} MB
          </span>
        </div>
      </div>
    </div>

    {{-- directly under the hero, above Specs.
         Sourcing is the question this page exists to answer, so it comes
         before the descriptive material rather than after it. --}}
    {{-- one table answering every vendor question:
         who has it, your cost, how many, where, and their part number for
         the purchase order. --}}
    @if($sources->count())
    <div class="ia-card" style="margin-bottom:18px">
      <div class="ia-card-head">
        <span class="ia-card-title">Sourcing</span>
        <span style="margin-left:auto;font-size:11.5px;color:var(--ia-text-dim)">
          {{ $sources->count() }} source{{ $sources->count() === 1 ? '' : 's' }} for this
          @if($liveChecked) · checked {{ $liveChecked->diffForHumans() }} @endif
        </span>
      </div>
      <table class="ia-table">
        <thead>
          <tr>
            <th>Source</th><th>Their part no.</th>
            <th style="text-align:right">Your cost</th>
            <th style="text-align:right">Available</th>
            <th>Lead time</th><th></th>
          </tr>
        </thead>
        <tbody>
          @foreach($sources as $src)
            <tr>
              <td>
                <strong>{{ $src->label }}</strong>
                @if($src->manual)
                  <span class="ia-badge" style="margin-left:6px" title="Cost you entered — not refreshed from a distributor feed">Manual</span>
                @endif
                @if($src->cost !== null && $src->cost === $bestCost && $sources->count() > 1)
                  <span class="ia-badge ia-badge--accent" style="margin-left:6px">Cheapest</span>
                @endif
                @if($src->is_info)
                  <span class="ia-badge" style="margin-left:6px">Info</span>
                @endif
              </td>
              <td style="color:var(--ia-text-muted);font-family:var(--ia-mono);font-size:12px">
                {{ $src->sku ?: '—' }}
              </td>
              <td style="text-align:right">
                @if($src->cost !== null){{ format_money($src->cost) }}
                @else<span style="color:var(--ia-text-muted)">—</span>@endif
              </td>
              <td style="text-align:right">
                @if($src->avail !== null){{ $src->avail }}
                @elseif(! $src->synced)<span style="color:var(--ia-text-muted)">not synced</span>
                @else<span style="color:var(--ia-text-muted)">unknown</span>@endif
                @if(count($src->wh) > 1 || collect($src->wh)->contains(fn ($w) => ($w['q'] ?? 0) == 0 && ! empty($w['eta'])))
                  <div style="font-size:11px;color:var(--ia-text-dim);margin-top:2px;white-space:nowrap">
                    @foreach($src->wh as $w)
                      {{ $whLabels[strtoupper((string) $src->code) . '|' . ($w['c'] ?? '')] ?? \App\Models\DistributionWarehouse::defaultLabel((string) ($w['n'] ?? ''), (string) ($w['c'] ?? '?')) }} {{ (int) ($w['q'] ?? 0) }}@if(($w['q'] ?? 0) == 0 && ! empty($w['eta'])) <span title="Next available">· back {{ \Illuminate\Support\Carbon::parse($w['eta'])->format('M j') }}</span>@endif
                      @if(! $loop->last) &nbsp;·&nbsp; @endif
                    @endforeach
                  </div>
                @endif
              </td>
              <td>@if($src->lead !== null){{ $src->lead }}d @else<span style="color:var(--ia-text-muted)">—</span>@endif</td>
              <td style="text-align:right">
                <a class="ia-btn ia-btn--ghost ia-btn--sm"
                   href="{{ route('tenant.vendors.show', ['id' => $src->vendor->id]) }}">Vendor</a>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
      <div class="ia-card-body" style="border-top:.5px solid var(--ia-border);padding-top:11px">
        <div style="font-size:11.5px;color:var(--ia-text-dim);line-height:1.55">
          <b>Info</b> marks the distributor supplying this item's name, description and specs — set by
          your distributor order on Connection &amp; sync, not by price. Availability is each
          distributor's last reported figure, not live; where a distributor reports more than one
          warehouse, each is listed under the total, with its restock date when it is out.
        </div>
      </div>
    </div>
    @endif

    {{-- Specs. MARKER-PRODUCT-DETAILS: tabs for specs, geometry and the other sizes; each tab only when this item has the data --}}
    @php $pd = \App\Support\ProductDetails::for($item); $hasSpecs = ! empty($pd['specs']); $hasGeo = ! empty($pd['geometry']['rows']); $hasSizes = ! empty($pd['sizes']); $hasFit = ! empty($pd['fit']); $hasStory = ! empty($pd['story']); @endphp
    @if($hasSpecs || $hasGeo || $hasSizes || $hasFit || $hasStory || $catDesc)
    <div class="ia-card" id="pd-card">
      <div class="ia-card-head">
        <span class="ia-card-title">Specs</span>
        <span style="font-size:12px;color:var(--ia-text-muted);margin-left:8px">from {{ $item->distributorCatalog?->distributor_name ?? 'distributor' }}</span>
      </div>
      <div class="ia-card-body">
        @if($catDesc)<div class="ia-desc" style="margin-bottom:14px">{!! \App\Support\DescriptionHtml::render($catDesc) !!}</div>@endif
        @php $tabs = array_filter(['specs' => $hasSpecs ? 'Specs' : null, 'geometry' => $hasGeo ? 'Geometry' : null, 'sizes' => $hasSizes ? 'Sizes' : null, 'fit' => $hasFit ? 'Sizing' : null, 'story' => $hasStory ? ($pd['story']['title'] ?: 'Story') : null]); $firstTab = array_key_first($tabs); @endphp
        @if($tabs)
        @if(count($tabs) > 1)
        <div class="pd-tabs" role="tablist">
          @foreach($tabs as $k => $label)
            <button type="button" class="pd-tab{{ $k === $firstTab ? ' is-on' : '' }}" data-pd-tab="{{ $k }}">{{ $label }}</button>
          @endforeach
        </div>
        @endif
        @if($hasSpecs)
        <div data-pd-panel="specs" @if($firstTab !== 'specs') hidden @endif>
          <div class="pd-cols">
          @foreach($pd['specs'] as $g)
            <div class="pd-grp">
              @if($g['group'])<div class="pd-gh">{{ $g['group'] }}</div>@endif
              <table class="pd-tbl">
                @foreach($g['rows'] as $r)
                  <tr><td>{{ $r['label'] }}</td><td>{{ $r['value'] }}@if($r['all'])<div class="pd-all" title="Listed by size">All sizes: {{ $r['all'] }}</div>@endif</td></tr>
                @endforeach
              </table>
            </div>
          @endforeach
          </div>
          @if(collect($pd['specs'])->pluck('rows')->flatten(1)->contains(fn ($r) => $r['all']))
            <div class="pd-note">Parts listed by size show this item's size ({{ $pd['size'] }}), with every size underneath.</div>
          @endif
        </div>
        @endif
        @if($hasGeo)
        <div data-pd-panel="geometry" @if($firstTab !== 'geometry') hidden @endif>
          <table class="pd-geo">
            <tr><th></th>@foreach($pd['geometry']['sizes'] as $z)<th class="{{ (string) $z === (string) $pd['sizeKey'] ? 'on' : '' }}">{{ $z }}</th>@endforeach</tr>
            @foreach($pd['geometry']['rows'] as $r)
              <tr><td>{{ $r['label'] }} <span class="pd-u">{{ $r['unit'] }}</span></td>@foreach($pd['geometry']['sizes'] as $z)<td class="{{ (string) $z === (string) $pd['sizeKey'] ? 'on' : '' }}">{{ $r['values'][$z] ?? '' }}</td>@endforeach</tr>
            @endforeach
          </table>
          <div class="pd-note">This item is the {{ $pd['size'] }}, highlighted.</div>
        </div>
        @endif
        @if($hasSizes)
        <div data-pd-panel="sizes" @if($firstTab !== 'sizes') hidden @endif>
          <div class="pd-sizes">
            @foreach($pd['sizes'] as $z)
              @if($z['current'])
                <span class="pd-chip on">{{ $z['size'] }}<b>this item · {{ $z['stock'] ?? 0 }}</b></span>
              @elseif($z['item_id'])
                <a class="pd-chip{{ ($z['stock'] ?? 0) < 1 ? ' out' : '' }}" href="{{ route('tenant.inventory.show', $z['item_id']) }}">{{ $z['size'] }}<b>{{ (int) $z['stock'] }} in stock</b></a>
              @else
                <span class="pd-chip none">{{ $z['size'] }}<b>not in inventory</b></span>
              @endif
            @endforeach
          </div>
          <div class="pd-note">The other sizes of this model and what you have of each.</div>
        </div>
        @endif
        @if($hasFit)
        <div data-pd-panel="fit" @if($firstTab !== 'fit') hidden @endif>
          @if($pd['fit']['range'])<div class="pd-note" style="margin:0 0 10px">The {{ $pd['size'] }} fits riders about <b>{{ $pd['fit']['range'] }}</b>. Brand's chart for the {{ $pd['fit']['model'] }}.</div>@endif
          <table class="pd-geo">
            <tr><th style="text-align:left">Height</th><th>Metric</th><th>Inseam</th><th>Inseam metric</th><th>Size</th></tr>
            @foreach($pd['fit']['rows'] as $r)
              <tr class="{{ $r['fits'] ? 'pd-fit' : '' }}"><td style="text-align:left">{{ $r['height_in'] }}</td><td>{{ $r['height_cm'] }}</td><td>{{ $r['inseam_in'] }}</td><td>{{ $r['inseam_cm'] }}</td><td>{{ $r['size'] }}</td></tr>
            @endforeach
          </table>
          <div class="pd-note">Highlighted rows are where the {{ $pd['size'] }} fits.</div>
        </div>
        @endif
        @if($hasStory)
        <div data-pd-panel="story" @if($firstTab !== 'story') hidden @endif>
          @foreach($pd['story']['blocks'] as $b)
            @if($b['t'] === 'p')<p class="pd-story-p">{{ $b['text'] }}</p>
            @elseif($b['t'] === 'h')<div class="pd-story-h">{{ $b['text'] }}</div>
            @else
              <div class="pd-story-imgs">@foreach($b['items'] as $im)<figure><img src="{{ $im['src'] }}" alt="" loading="lazy">@if($im['caption'] !== '')<figcaption>{{ $im['caption'] }}</figcaption>@endif</figure>@endforeach</div>
            @endif
          @endforeach
        </div>
        @endif
        @endif
      </div>
    </div>
    <style>
      .pd-tabs{display:flex;gap:4px;border-bottom:.5px solid var(--ia-border);margin:0 0 14px}
      .pd-tab{background:none;border:0;border-bottom:2px solid transparent;color:var(--ia-text-muted);font:inherit;font-size:13px;padding:7px 10px;cursor:pointer;margin-bottom:-.5px}
      .pd-tab.is-on{color:var(--ia-text);border-bottom-color:var(--ia-accent)}
      .pd-cols{columns:2 280px;column-gap:28px}
      .pd-grp{break-inside:avoid;margin:0 0 16px}
      .pd-gh{font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:var(--ia-text-dim);font-weight:600;margin:0 0 4px}
      .pd-tbl{width:100%;border-collapse:collapse;font-size:13px}
      .pd-tbl td{padding:5px 0;border-bottom:.5px solid var(--ia-border);vertical-align:top}
      .pd-tbl td:first-child{color:var(--ia-text-muted);width:118px;padding-right:10px}
      .pd-all,.pd-note{font-size:11.5px;color:var(--ia-text-dim);margin-top:2px;line-height:1.5}
      .pd-note{margin-top:10px}
      .pd-geo{width:100%;border-collapse:collapse;font-size:13px;font-variant-numeric:tabular-nums}
      .pd-geo th,.pd-geo td{padding:6px 8px;border-bottom:.5px solid var(--ia-border);text-align:right}
      .pd-geo th{font-size:12px;color:var(--ia-text-muted);font-weight:600}
      .pd-geo td:first-child,.pd-geo th:first-child{text-align:left;color:var(--ia-text-muted);padding-left:0}
      .pd-geo .on{background:var(--ia-hover);color:var(--ia-text);font-weight:600}
      .pd-u{font-size:11px;color:var(--ia-text-dim)}
      .pd-geo tr.pd-fit td{background:var(--ia-hover);color:var(--ia-text);font-weight:600}
      .pd-story-p{font-size:13.5px;line-height:1.6;color:var(--ia-text-muted);margin:0 0 12px;max-width:720px}
      .pd-story-h{font-size:14px;font-weight:600;margin:14px 0 6px}
      .pd-story-imgs{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin:0 0 12px;max-width:720px}
      .pd-story-imgs figure{margin:0}.pd-story-imgs img{width:100%;aspect-ratio:3/2;object-fit:cover;border-radius:8px;background:#f3f3f1;display:block}
      .pd-story-imgs figcaption{font-size:11.5px;color:var(--ia-text-dim);margin-top:4px}
      .pd-sizes{display:flex;flex-wrap:wrap;gap:6px}
      .pd-chip{display:inline-flex;flex-direction:column;gap:1px;padding:6px 11px;border-radius:8px;border:.5px solid var(--ia-border-strong);font-size:13px;font-weight:600;color:var(--ia-text);text-decoration:none;min-width:64px}
      .pd-chip b{font-size:11px;font-weight:500;color:var(--ia-text-muted)}
      .pd-chip.on{border-color:var(--ia-accent);box-shadow:inset 0 0 0 1px var(--ia-accent)}
      .pd-chip.out b{color:var(--ia-warn)}
      .pd-chip.none{border-style:dashed;color:var(--ia-text-muted)}
      a.pd-chip:hover{background:var(--ia-hover)}
    </style>
    <script>
      (function(){var c=document.getElementById('pd-card');if(!c)return;c.addEventListener('click',function(e){var b=e.target.closest('[data-pd-tab]');if(!b)return;var t=b.getAttribute('data-pd-tab');c.querySelectorAll('[data-pd-tab]').forEach(function(x){x.classList.toggle('is-on',x===b)});c.querySelectorAll('[data-pd-panel]').forEach(function(p){p.hidden=p.getAttribute('data-pd-panel')!==t});});})();
    </script>
    @endif

    {{-- Pricing & catalog (consolidated: catalog / yours / effective) --}}
    <div class="ia-card">
      <div class="ia-card-head">
        <span class="ia-card-title">Pricing &amp; catalog</span>
        <span style="font-size:12px;color:var(--ia-text-muted);margin-left:8px">your settings override catalog · effective is what the register uses</span>
      </div>
      <div class="ia-card-body">
        <table class="ia-cmp">
          <thead><tr><th></th><th>Catalog</th><th>Your settings</th><th class="ia-cmp-eff">Effective</th></tr></thead>
          <tbody>
            <tr><td>Cost</td><td>{{ $money($item->catalog_cost_cents) }}</td><td>{{ $money($item->shop_cost_cents) }}</td><td class="ia-cmp-eff">{{ $money($effCost) }}</td></tr>
            <tr><td>Sell / MSRP</td><td>{{ $money($item->catalog_msrp_cents) }}</td><td>{{ $money($item->shop_sell_price_cents) }}</td><td class="ia-cmp-eff">{{ $money($effSell) }}</td></tr>
            <tr><td>Case qty</td><td>{{ $item->catalog_case_quantity ?? '—' }}</td><td>{{ $item->shop_case_quantity ?? '—' }}</td><td class="ia-cmp-eff">—</td></tr>
            <tr><td>Margin</td><td>—</td><td>—</td><td class="ia-cmp-eff">{{ $margin !== null ? $margin . '%' : '—' }}</td></tr>
          </tbody>
        </table>

        <table class="ia-key-value" style="margin-top:16px">
          {{-- cost and availability belong to a source,
               not to the item, so they live in the Sourcing card. --}}
          <tr><td>Cost checked</td><td>{{ $liveChecked?->diffForHumans() ?? 'never' }}</td></tr>
          <tr><td>UPC</td><td><code>{{ $item->catalog_upc ?? '—' }}</code></td></tr>
          {{-- MARKER-ITEM-MAP: the distributor's minimum advertised price --}}
          @if($item->catalog_map_cents)
            <tr><td>Advertised price</td><td>
              <span class="ia-badge" style="margin-right:6px">MAP</span>
              {{ $item->distributorCatalog?->distributor_code ? $distLabel($item->distributorCatalog->distributor_code) : 'The distributor' }}
              sets a minimum advertised price of <b>{{ format_money($item->catalog_map_cents) }}</b> on this item.
              @if($effSell && $effSell < $item->catalog_map_cents)
                <span style="color:var(--ia-error)">Your price is below it.</span>
              @endif
            </td></tr>
          @endif
          <tr><td>Last synced</td><td>{{ $item->catalog_synced_at?->diffForHumans() ?? 'never' }}</td></tr>
          <tr><td>Reorder at</td><td>{{ $item->shop_reorder_threshold ?? '—' }}</td></tr>
          <tr><td>Reorder qty</td><td>{{ $item->shop_reorder_quantity ?? '—' }}</td></tr>
          <tr><td>Bin location</td><td>{{ $item->shop_bin_location ?? '—' }}</td></tr>
        </table>
      </div>
    </div>

    @if($isMultiLocation)
    <div class="ia-card">
      <div class="ia-card-head">
        <span class="ia-card-title">Stock by location</span>
      </div>
      <div class="ia-card-body">
        <table class="ia-table">
          {{-- three numbers, not one. On hand is what you count;
               reserved is held for a layaway; available is what the register sells. --}}
          <thead><tr><th>Location</th><th style="text-align:right">On hand</th><th style="text-align:right">Reserved</th><th style="text-align:right">Available</th><th style="text-align:right">Reorder at</th><th>Bin</th></tr></thead>
          <tbody>
            @foreach($locations as $loc)
              @php $il = $itemLocByLocId[$loc->id] ?? null; @endphp
              <tr>
                <td>{{ $loc->name }} @if($loc->is_default)<span class="ia-badge">default</span>@endif</td>
                <td style="text-align:right">
                  <span @if($il && 0 > $il->computed_stock_count) style="color:var(--ia-bad);font-weight:600" @endif>{{ $il ? $il->computed_stock_count : 0 }}</span>
                  @if($il && $il->isLowStock())<span class="ia-badge ia-badge--amber">Low</span>@endif
                </td>
                <td style="text-align:right" @if($il && $il->reserved_count > 0) title="Held on layaway" @endif>
                  @if($il && $il->reserved_count > 0)<span style="color:var(--warn,#f5c451)">{{ $il->reserved_count }}</span>@else<span style="color:var(--ia-text-dim)">0</span>@endif
                </td>
                <td style="text-align:right;font-weight:600">{{ $il ? $il->available() : 0 }}</td>
                <td style="text-align:right;color:var(--ia-text-muted)">{{ $il && $il->shop_reorder_threshold !== null ? $il->shop_reorder_threshold : '—' }}</td>
                <td>{{ $il && $il->shop_bin_location ? $il->shop_bin_location : '—' }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
        {{-- legend, because three numbers with no explanation
             read as a discrepancy. --}}
        <div style="font-size:11.5px;color:var(--ia-text-dim);margin-top:8px;line-height:1.5">
          <strong>On hand</strong> is what is physically here and what a stock count checks against.
          <strong>Reserved</strong> is held for a layaway and cannot be sold to anyone else.
          <strong>Available</strong> is the difference, and is the number the register and the storefront use.
        </div>
      </div>
    </div>
    @endif

  </div>

  {{-- sticky summary --}}
  <aside class="ia-show-side">
    <div class="ia-card">
      <div class="ia-card-body">
        <span class="ia-badge @if($status['tone']==='red')ia-badge--red @elseif($status['tone']==='amber')ia-badge--amber @else ia-badge--green @endif" style="padding:4px 10px;font-size:12px">{{ $status['copy'] }}</span>
        <div class="ia-sum-price">
          <span class="ia-sum-sell">{{ $money($effSell) }}</span>
          <span class="ia-sum-sub">sell</span>
        </div>
        <div class="ia-sum-ref">
          <span>Cost <b>{{ $money($effCost) }}</b></span>
          <span>Margin <b @if($margin!==null)style="color:var(--ia-success)"@endif>{{ $margin !== null ? $margin . '%' : '—' }}</b></span>
        </div>
        @if($item->catalog_msrp_cents !== null)
          <div class="ia-sum-msrp">MSRP {{ $money($item->catalog_msrp_cents) }} <span style="opacity:.6">(catalog)</span></div>
        @endif
        @if($posStock ?? false){{-- MARKER-POS-STOCK-OWNED --}}
          <div style="margin-top:14px;font-size:12.5px;color:var(--ia-text-muted);text-align:center">Stock from your Connected POS <button type="button" class="ia-tip" aria-label="What this means">i</button><span class="ia-tip-text" hidden>Change the count in your Connected POS. It updates here within a minute.</span></div>
        @else
        <button type="button" class="ia-btn ia-btn--primary" style="width:100%;justify-content:center;margin-top:14px" onclick="iaShowAdjust()">Adjust stock</button>
        @endif
      </div>
    </div>

    <div class="ia-card">
      <div class="ia-card-head"><span class="ia-card-title">Stock</span></div>
      <div class="ia-card-body">
        <div class="ia-sum-stock">
          <div class="row"><span>Here @if($currentLocation)· {{ $currentLocation->name }}@endif</span><span class="n @if($status['tone']==='red')neg @endif">{{ $hereStock }}</span></div>
          @if($isMultiLocation)
            <div class="row"><span>All locations</span><span class="n">{{ $totalAcrossLocations }}</span></div>
          @endif
          <div class="row"><span>On special order</span><span class="n">{{ $onOrderQty }}</span></div>
        </div>
        @if($isMultiLocation && !$otherLocations->isEmpty())
          <div style="margin-top:10px;padding-top:10px;border-top:1px solid var(--ia-border)">
            @foreach($otherLocations as $ol)
              @php $oil = $itemLocByLocId[$ol->id] ?? null; $oStock = $oil ? (int)$oil->computed_stock_count : 0; @endphp
              <div style="display:flex;justify-content:space-between;font-size:13px;padding:3px 0;color:var(--ia-text-muted)"><span>{{ $ol->name }}</span><span>{{ $oStock }}</span></div>
            @endforeach
          </div>
        @endif
      </div>
    </div>

    <div class="ia-card">
      <div class="ia-card-head"><span class="ia-card-title">Identity</span>
        {{-- per-item storefront publish toggle --}}
        @if(tenant()->online_store_enabled)
          <form method="POST" action="{{ route('tenant.storefront.item.toggle', $item->id) }}" style="margin-left:auto">
            @csrf
            <button class="ia-btn ia-btn--ghost ia-btn--sm" title="{{ $item->show_online ? 'Visible at /shop — click to remove' : 'Not in your online store — click to publish' }}">
              {{ $item->show_online ? '● In online store' : '○ Not in store' }}
            </button>
          </form>
        @endif
      </div>
      <div class="ia-card-body">
        <table class="ia-key-value">
          @if($brand)<tr><td>Brand</td><td>{{ $brand }}</td></tr>@endif
          @if($item->category)<tr><td>Category</td><td>{{ $item->category->name }}</td></tr>@endif
          {{-- only what belongs to the PRODUCT. A part
               number is per distributor and now sits on that distributor's row
               in Sourcing; showing one unlabelled MPN meant it was right for
               at most one of them. --}}
          {{-- MARKER-ITEM-MODEL: the product this variant belongs to, and the
               other colors the distributor lists for it. --}}
          @php
            $idCat   = $item->distributorCatalog;
            $idModel = $idCat?->distributor_product_no;
            $idModel = ($idModel && ! ctype_digit((string) $idModel) && strcasecmp((string) $idModel, (string) $item->sku) !== 0) ? $idModel : null;
            $idColors = $idModel
                ? \App\Models\PlatformDistributorCatalog::query()
                    ->where('distributor_code', $idCat->distributor_code)->where('distributor_product_no', $idCat->distributor_product_no)
                    ->where('is_active', true)->whereNotNull('color')->where('color', '<>', '')
                    ->orderBy('color')->distinct()->pluck('color')
                : collect();
          @endphp
          @if($idModel)
            <tr><td>Model</td><td>{{ $idModel }}
              @if($idColors->count() > 1)
                <div style="font-size:12px;color:var(--ia-text-dim);margin-top:2px">{{ $idColors->count() }} colors from {{ $distLabel($idCat->distributor_code) }}: {{ $idColors->implode(', ') }}</div>
              @endif
            </td></tr>
          @endif
          @if($item->color)<tr><td>Color</td><td>{{ $item->color }}</td></tr>@endif
          @if($item->size)<tr><td>Size</td><td>{{ $item->size }}</td></tr>@endif
          <tr><td>Your SKU</td><td><code>{{ $item->sku }}</code></td></tr>
          <tr><td>UPC</td><td><code>{{ $item->catalog_upc ?: ($item->distributorCatalog?->upc ?: '—') }}</code></td></tr>
          @if($item->distributorCatalog?->ean)
            <tr><td>EAN</td><td><code>{{ $item->distributorCatalog->ean }}</code></td></tr>
          @endif
        </table>
      </div>
    </div>
  </aside>

</div>

{{-- serialized items get a Units tab. --}}
@php
  $serIsTracked = \App\Support\SerialTracking::isTracked($item);
  $serNeed = $serIsTracked ? \App\Support\SerialTracking::needsSerialByLocation($item) : [];
  $serNeedTotal = array_sum($serNeed);
  $serUnits = $serIsTracked
      ? \App\Models\Tenant\TenantInventoryUnit::where('tenant_id', $item->tenant_id)->where('inventory_item_id', $item->id)
          ->orderByRaw("CASE status WHEN 'in_stock' THEN 0 WHEN 'sold' THEN 1 ELSE 2 END")->orderByDesc('received_at')->limit(300)->get()
      : collect();
  $serLocName = $locations->pluck('name', 'id');
@endphp
{{-- ============ tabbed: activity / special orders / sourced from ============ --}}
<div class="ia-card ia-show-tabs" style="margin-top:4px">
  <div class="ia-tabbar">
    <button type="button" class="ia-tab is-active" data-tab="activity">Recent activity</button>
    @if($serIsTracked)<button type="button" class="ia-tab" data-tab="units">Units @if($serNeedTotal)<span class="ia-tab-badge" title="Need a serial">{{ $serNeedTotal }}</span>@endif</button>@endif
    <button type="button" class="ia-tab" data-tab="so">Special orders @if($openSos->count())<span class="ia-tab-badge">{{ $openSos->count() }}</span>@endif</button>
    {{-- the Sourced from tab is now a card above. --}}
  </div>

  {{-- Activity --}}
  <div class="ia-tabpanel" data-panel="activity">
    @if($recentMovements->isEmpty())
      <div style="text-align:center;color:var(--ia-text-muted);padding:20px">No movements yet.</div>
    @else
      <table class="ia-table">
        <thead><tr><th>When</th><th>Type</th><th>Location</th><th style="text-align:right">Delta</th><th>Reason / Notes</th></tr></thead>
        <tbody>
          @foreach($recentMovements as $mv)
            <tr>
              <td>{{ $mv->created_at?->diffForHumans() ?? '—' }}</td>
              <td>{{ $movementTypeLabels[$mv->movement_type] ?? $mv->movement_type }}</td>
              <td>{{ $mv->location?->name ?? '—' }}</td>
              <td style="text-align:right;color:{{ $mv->quantity_delta > 0 ? 'var(--ia-success)' : ($mv->quantity_delta < 0 ? 'var(--ia-error)' : 'inherit') }}">{{ $mv->quantity_delta > 0 ? '+' : '' }}{{ $mv->quantity_delta }}</td>
              <td style="font-size:13px;color:var(--ia-text-muted)">{{ $mv->reason ? $mv->reason . ($mv->notes ? ' · ' : '') : '' }}{{ $mv->notes }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @endif
  </div>

  {{-- Special orders --}}
  @if($serIsTracked)
  {{-- every unit of this item by serial --}}
  <div class="ia-tabpanel" data-panel="units" hidden>
    <div style="font-size:12.5px;color:var(--ia-text-muted);line-height:1.6;margin-bottom:12px">
      Stock here is counted as usual; each unit below is one of those pieces, by serial. <b style="color:var(--ia-text)">Needs a serial</b> means pieces
      that were on hand before serials were switched on — they can still be sold, and you can add their serials here.
    </div>
    @foreach($serNeed as $serLoc => $serGap)
      <form method="POST" action="{{ route('tenant.inventory.units.store', $item->id) }}"
            style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;padding:10px 12px;margin-bottom:8px;border:1px dashed color-mix(in srgb, var(--ia-warn) 40%, transparent);border-radius:8px">
        @csrf
        <input type="hidden" name="location_id" value="{{ $serLoc }}">
        <span style="font-size:13px"><b style="color:var(--ia-warn)">{{ $serGap }} need{{ $serGap === 1 ? 's' : '' }} a serial</b>{{ $isMultiLocation ? ' · ' . ($serLocName[$serLoc] ?? '') : '' }}</span>
        <input type="text" name="serial" class="ia-input" placeholder="Scan or type a serial" maxlength="100" required style="flex:1;min-width:160px;font-family:var(--ia-font-mono,monospace)">
        <button type="submit" class="ia-btn ia-btn--primary ia-btn--sm">Add serial</button>
      </form>
    @endforeach
    @if($serUnits->isEmpty())
      <div style="text-align:center;color:var(--ia-text-muted);padding:16px">No serials recorded yet.</div>
    @else
      <input type="search" class="ia-input" placeholder="Find a serial…" style="max-width:260px;margin:4px 0 10px"
             oninput="var q=this.value.toUpperCase().replace(/\s+/g,'');document.querySelectorAll('[data-ser-row]').forEach(function(r){r.hidden=q&&r.getAttribute('data-ser-row').indexOf(q)===-1;});">
      <table class="ia-table">
        <thead><tr><th>Serial</th>@if($isMultiLocation)<th>Location</th>@endif<th>Received</th><th style="text-align:right">Cost</th><th>Status</th></tr></thead>
        <tbody>
          @foreach($serUnits as $su)
            <tr data-ser-row="{{ $su->serial_key }}">
              <td style="font-family:var(--ia-font-mono,monospace);font-size:12.5px">{{ $su->serial }}</td>
              @if($isMultiLocation)<td>{{ $su->status === 'in_stock' ? ($serLocName[$su->location_id] ?? '—') : '—' }}</td>@endif
              <td>{{ $su->received_at ? tlocal_date($su->received_at, 'M j, Y') : '—' }}</td>
              <td style="text-align:right">{{ $su->cost_cents !== null ? format_money($su->cost_cents) : '—' }}</td>
              <td>
                @if($su->status === 'in_stock')<span class="ia-badge ia-badge--green">In stock</span>
                @elseif($su->status === 'sold')<span class="ia-badge">Sold</span>
                @else<span class="ia-badge ia-badge--red">Written off</span>@endif
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @endif
  </div>
  @endif

  <div class="ia-tabpanel" data-panel="so" hidden>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
      <div style="display:flex;align-items:baseline;gap:24px">
        <div>
          <div style="font-size:28px;font-weight:600">{{ $onOrderQty }}</div>
          <div style="font-size:13px;color:var(--ia-text-muted)">on order across {{ $openSos->count() }} SO{{ $openSos->count() === 1 ? '' : 's' }}</div>
        </div>
      </div>
      <button type="button" class="ia-btn ia-btn--primary ia-btn--sm" onclick='SoDrawer.open({item_id: @json($item->id), item_name: @json($item->name), origin: "item"})'>+ Special order this item</button>
    </div>

    @if($openSos->count() > 0)
      <table class="ia-table">
        <thead><tr><th>SO</th><th>Qty</th><th>For</th><th>Vendor</th><th>Status</th><th>ETA</th></tr></thead>
        <tbody>
          @foreach($openSos as $so)
            <tr style="cursor:pointer" onclick="window.location.href='{{ route('tenant.special-orders.show', ['id' => $so->id]) }}'">
              <td><strong>{{ $so->so_number }}</strong></td>
              <td>{{ $so->quantity }}</td>
              <td>@if($so->customer){{ $so->customer->fullName() }}@else<span style="color:var(--ia-text-muted)">Shop stock</span>@endif</td>
              <td>{{ $so->vendor?->name ?? '—' }}</td>
              <td>
                @php $isOverdue = $so->status === 'ordered' && $so->expected_arrival_date && $so->expected_arrival_date->isPast(); @endphp
                <span class="so-status so-status--{{ $isOverdue ? 'overdue' : $so->status }}">{{ $isOverdue ? 'Overdue' : $so->statusLabel() }}</span>
              </td>
              <td style="color:var(--ia-text-muted);font-size:12px">@if($so->expected_arrival_date){{ $so->expected_arrival_date->format('M j') }}@else — @endif</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @else
      <p style="font-size:13px;color:var(--ia-text-muted);margin:0">No open special orders for this item.</p>
    @endif

    @if($closedSos->count() > 0)
      <details style="margin-top:16px">
        <summary style="font-size:12px;color:var(--ia-text-muted);cursor:pointer">Recent closed ({{ $closedSos->count() }})</summary>
        <table class="ia-table" style="margin-top:8px">
          <tbody>
            @foreach($closedSos as $so)
              <tr style="cursor:pointer;opacity:.7" onclick="window.location.href='{{ route('tenant.special-orders.show', ['id' => $so->id]) }}'">
                <td><strong>{{ $so->so_number }}</strong></td>
                <td>{{ $so->quantity }}</td>
                <td>{{ $so->customer ? $so->customer->fullName() : 'Stock' }}</td>
                <td><span class="so-status so-status--{{ $so->status }}">{{ $so->statusLabel() }}</span></td>
                <td style="color:var(--ia-text-muted);font-size:12px">{{ tlocal($so->updated_at, 'M j, Y') }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </details>
    @endif
  </div>

</div>

@include('tenant.special-orders._drawer', ['vendors' => $vendors ?? collect()])

@push('styles')
<style>
/* MARKER-ITEM-DESC */
.ia-desc { color: var(--ia-text-muted); font-size: 13.5px; line-height: 1.55; margin: 0 0 14px; }
.ia-desc p { margin: 0 0 10px; }
.ia-desc b { color: var(--ia-text); font-weight: 600; }
.ia-desc-list { margin: 0 0 10px; padding-left: 18px; }
.ia-desc-list li { margin: 0 0 4px; }
  .ia-show-grid{display:grid;grid-template-columns:minmax(0,1fr) 340px;gap:20px;align-items:start;margin-bottom:20px}
  .ia-show-main{display:flex;flex-direction:column;gap:20px;min-width:0}
  .ia-show-side{position:sticky;top:20px;display:flex;flex-direction:column;gap:16px}

  .ia-media-main{background:#f3f3f1;border-radius:10px;overflow:hidden;display:flex;align-items:center;justify-content:center;aspect-ratio:4/3;max-height:360px}
  .ia-media-main img{max-width:100%;max-height:100%;object-fit:contain}
  .ia-media-thumbs{display:flex;gap:8px;margin-top:10px;flex-wrap:wrap}
  .ia-media-thumb{width:56px;height:56px;border-radius:7px;background:#f3f3f1;border:1px solid var(--ia-border);overflow:hidden;padding:0;cursor:pointer}
  .ia-media-thumb.is-active{border-color:var(--ia-accent);box-shadow:0 0 0 1px var(--ia-accent)}
  .ia-media-thumb img{width:100%;height:100%;object-fit:contain}
  .ia-media-cap{margin-top:10px;font-size:11.5px;color:var(--ia-text-muted)}
  .ia-media-empty{color:var(--ia-text-muted);font-size:13px;padding:30px 0;text-align:center}

  .ia-sum-price{display:flex;align-items:baseline;gap:8px;margin-top:14px}
  .ia-sum-sell{font-size:30px;font-weight:680;letter-spacing:-.02em}
  .ia-sum-sub{color:var(--ia-text-muted);font-size:13px}
  .ia-sum-ref{display:flex;gap:18px;color:var(--ia-text-muted);font-size:12.5px;margin-top:4px}
  .ia-sum-ref b{color:var(--ia-text);font-weight:600}
  .ia-sum-msrp{color:var(--ia-text-muted);font-size:12px;margin-top:8px}
  .ia-sum-stock .row{display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid var(--ia-border)}
  .ia-sum-stock .row:last-child{border-bottom:0}
  .ia-sum-stock .row span:first-child{color:var(--ia-text-muted)}
  .ia-sum-stock .n{font-variant-numeric:tabular-nums;font-weight:600}
  .ia-sum-stock .n.neg{color:var(--ia-bad)}

  table.ia-cmp{width:100%;border-collapse:collapse;font-size:13px}
  table.ia-cmp th,table.ia-cmp td{padding:9px 10px;border-bottom:1px solid var(--ia-border);text-align:right;font-variant-numeric:tabular-nums}
  table.ia-cmp th:first-child,table.ia-cmp td:first-child{text-align:left;color:var(--ia-text-muted)}
  table.ia-cmp thead th{color:var(--ia-text-muted);font-weight:600;font-size:11px;letter-spacing:.04em;text-transform:uppercase}
  table.ia-cmp .ia-cmp-eff{color:var(--ia-text);font-weight:600}
  table.ia-cmp thead .ia-cmp-eff{color:var(--ia-link)}
  table.ia-cmp tr:last-child td{border-bottom:0}

  .ia-tabbar{display:flex;gap:4px;border-bottom:1px solid var(--ia-border);padding:0 4px;margin-bottom:14px}
  .ia-tab{background:none;border:0;color:var(--ia-text-muted);font:inherit;font-size:13px;font-weight:600;
    padding:11px 14px;border-bottom:2px solid transparent;cursor:pointer}
  .ia-tab.is-active{color:var(--ia-text);border-bottom-color:var(--ia-accent)}
  .ia-tab-badge{display:inline-block;font-size:11px;background:var(--ia-accent);color:var(--ia-accent-text);border-radius:99px;padding:1px 7px;margin-left:5px;font-weight:700}
  .ia-tabpanel[hidden]{display:none}

  .so-status{display:inline-block;padding:2px 8px;border-radius:99px;font-size:10.5px;font-weight:600;text-transform:uppercase;letter-spacing:.05em}
  .so-status--needed{background:color-mix(in srgb, var(--ia-violet) 10%, transparent);color:var(--ia-violet)}
  .so-status--ordered{background:color-mix(in srgb, var(--ia-info) 10%, transparent);color:var(--ia-info)}
  .so-status--arrived{background:color-mix(in srgb, var(--ia-tint) 10%, transparent);color:var(--ia-link)}
  .so-status--pulled{background:rgba(200,200,200,.06);color:var(--ia-text-muted)}
  .so-status--cancelled{background:color-mix(in srgb, var(--ia-bad) 10%, transparent);color:var(--ia-bad);text-decoration:line-through}
  .so-status--overdue{background:color-mix(in srgb, var(--ia-bad) 15%, transparent);color:var(--ia-bad)}

  @media(max-width:900px){
    .ia-show-grid{grid-template-columns:1fr}
    .ia-show-side{position:static}
  }
</style>
<script>
  function iaPickImage(btn){var h=document.getElementById('ia-media-hero');if(h){h.src=btn.getAttribute('data-src');}var p=btn.parentElement;if(p){p.querySelectorAll('.ia-media-thumb').forEach(function(t){t.classList.toggle('is-active',t===btn);});}}
  function iaShowAdjust(){var c=document.getElementById('adjust-stock-card');if(c){c.style.display='block';c.scrollIntoView({behavior:'smooth',block:'nearest'});}}
  function iaHideAdjust(){var c=document.getElementById('adjust-stock-card');if(c){c.style.display='none';}}
  // "Add stock" from the duplicate prompt lands here ready to count.
  if (new URLSearchParams(window.location.search).get('adjust') === '1') { setTimeout(iaShowAdjust, 0); }
  (function(){
    document.querySelectorAll('.ia-show-tabs .ia-tab').forEach(function(btn){
      btn.addEventListener('click', function(){
        var root = btn.closest('.ia-show-tabs'), t = btn.getAttribute('data-tab');
        root.querySelectorAll('.ia-tab').forEach(function(x){ x.classList.toggle('is-active', x === btn); });
        root.querySelectorAll('[data-panel]').forEach(function(p){ p.hidden = (p.getAttribute('data-panel') !== t); });
      });
    });
  })();
</script>
@endpush

@include('tenant.inventory._labels')
@endsection

@push('styles')
<style>
  .ia-img-cell{position:relative;display:inline-block}
  .ia-img-cell.is-off{opacity:.35}
  .ia-img-cell[draggable="true"]{cursor:grab}
  .ia-img-cell.dragging{opacity:.4}
  .ia-img-badge{position:absolute;left:3px;bottom:3px;font-size:9px;padding:1px 5px;
    border-radius:999px;background:rgba(0,0,0,.72);color:var(--ia-text);pointer-events:none}
  .ia-img-x{position:absolute;top:2px;right:2px;width:18px;height:18px;line-height:1;
    border-radius:50%;border:0;background:rgba(0,0,0,.72);color:var(--ia-text);cursor:pointer;font-size:12px}
  .ia-img-add{margin-top:10px;display:flex;align-items:center;gap:10px;flex-wrap:wrap}
  .ia-img-status{font-size:11.5px;color:var(--ia-text-dim)}
</style>
@endpush

@push('scripts')
<script>
(function () {
  var strip  = document.getElementById('ia-img-strip');
  var status = document.getElementById('ia-img-status');
  var itemId = '{{ $item->id }}';
  var token  = document.querySelector('meta[name="csrf-token"]').content;

  function say(msg) { if (status) { status.textContent = msg || ''; } }

  window.iaUploadImage = function (input) {
    var file = input.files && input.files[0];
    if (!file) { return; }

    // Checked here so an oversized file is refused instantly rather than
    // after the upload — and before PHP can discard it and report nothing.
    var max = parseInt(input.dataset.maxBytes || '0', 10);
    if (max > 0 && file.size > max) {
      say('That image is ' + (file.size / 1024 / 1024).toFixed(1)
        + ' MB — the limit is ' + (max / 1024 / 1024).toFixed(1) + ' MB.');
      input.value = '';
      return;
    }

    say('Uploading…');
    var fd = new FormData();
    fd.append('image', file);

    fetch('/admin/inventory/' + itemId + '/images', {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' },
      body: fd
    })
      .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
      .then(function (res) {
        if (!res.ok) { say(res.d.error || 'Upload failed.'); return; }
        window.location.reload();
      })
      .catch(function () { say('Upload failed.'); })
      .finally(function () { input.value = ''; });
  };

  window.iaDetach = function (joinId, btn) {
    fetch('/admin/inventory/' + itemId + '/images/' + joinId, {
      method: 'DELETE',
      headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' }
    }).then(function () { window.location.reload(); });
  };

  window.iaToggleCat = function (url, btn) {
    fetch('/admin/inventory/' + itemId + '/images/toggle-catalog', {
      method: 'POST',
      headers: {
        'X-CSRF-TOKEN': token,
        'Accept': 'application/json',
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({ url: url })
    }).then(function () { window.location.reload(); });
  };

  // Drag to reorder — only the shop's own photos are draggable, because the
  // distributor's order is not ours to hold an opinion about.
  if (strip) {
    var dragged = null;

    strip.addEventListener('dragstart', function (e) {
      var cell = e.target.closest('.ia-img-cell[draggable="true"]');
      if (!cell) { return; }
      dragged = cell;
      cell.classList.add('dragging');
    });

    strip.addEventListener('dragend', function () {
      if (dragged) { dragged.classList.remove('dragging'); }
      dragged = null;
    });

    strip.addEventListener('dragover', function (e) {
      if (!dragged) { return; }
      e.preventDefault();
      var over = e.target.closest('.ia-img-cell[draggable="true"]');
      if (!over || over === dragged) { return; }
      var rect = over.getBoundingClientRect();
      strip.insertBefore(dragged, (e.clientX - rect.left) < rect.width / 2 ? over : over.nextSibling);
    });

    strip.addEventListener('drop', function (e) {
      e.preventDefault();
      var ids = Array.prototype.slice
        .call(strip.querySelectorAll('.ia-img-cell[data-join]'))
        .map(function (c) { return c.dataset.join; })
        .filter(Boolean);

      if (!ids.length) { return; }

      say('Saving order…');
      fetch('/admin/inventory/' + itemId + '/images/reorder', {
        method: 'POST',
        headers: {
          'X-CSRF-TOKEN': token,
          'Accept': 'application/json',
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({ ids: ids })
      })
        .then(function () { say('Order saved.'); })
        .catch(function () { say('Could not save the order.'); });
    });
  }
})();
</script>
@endpush
