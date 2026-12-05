@extends('layouts.tenant.app')
@php
  $pageTitle = 'Shipment ' . $shipment->shipment_number;
  $statusLabels = [
    'expected' => 'Expected',
    'received' => 'Received',
    'backorder' => 'Backorder',
    'unexpected_pending' => 'Pending',
    'unexpected_added' => 'Added',
    'unexpected_hold' => 'On hold',
  ];
@endphp


@push('styles')
<style>
/* "Best on desktop" mobile notice (patch #38). Hidden on >640px. */
.recv-mobile-notice{display:none;background:color-mix(in srgb, var(--ia-warn) 8%, transparent);border:0.5px solid color-mix(in srgb, var(--ia-warn) 25%, transparent);border-radius:var(--ia-r-lg);padding:14px 16px;margin-bottom:16px}
.recv-mobile-notice-title{font-size:13px;font-weight:600;color:var(--ia-warn);margin-bottom:4px;display:flex;align-items:center;gap:6px}
.recv-mobile-notice-body{font-size:12px;color:var(--ia-text-muted);line-height:1.5}
@media(max-width:640px){
  .recv-mobile-notice{display:block}
}
</style>
@endpush

@section('content')


{{-- Mobile "best on desktop" notice (patch #38). Receiving is line-by-line
     entry that doesn't fit a phone — v1.1 will likely add barcode scanning
     and a different mobile flow. For now we surface the limitation rather
     than rebuild the form. --}}
<div class="recv-mobile-notice">
  <div class="recv-mobile-notice-title">
    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    Best on desktop
  </div>
  <div class="recv-mobile-notice-body">
    Receiving works on mobile, but line-by-line entry is faster on a larger screen. Mobile-optimized receiving (with barcode scanning) is on the roadmap.
  </div>
</div>

<div class="ia-page-head">
  <div class="ia-page-head-left">
    <h1 class="ia-page-title">{{ $shipment->shipment_number }}</h1>
    <p class="ia-page-subtitle">
      {{ ucfirst($shipment->status) }} ·
      {{ $shipment->location?->name ?? '—' }} ·
      {{ $shipment->received_date?->format('M j, Y') ?? '—' }}
    </p>
  </div>
  <div class="ia-page-actions">
    <a href="{{ route('tenant.inventory.receiving.index') }}" class="ia-btn ia-btn--ghost">← Back</a>
    {{-- MARKER-LABELS --}}
    <button type="button" class="ia-btn ia-btn--secondary" onclick="openLabels({ shipment: @js((string) $shipment->id) })">Print labels</button>
    {{-- MARKER-PO: tell the people whose orders this filled --}}
    @php $filled = array_values(array_filter((array) $shipment->filled_special_order_ids)); @endphp
    @if($filled)
      <button type="button" class="ia-btn ia-btn--primary" onclick="IntakeSO.notify(@js($filled), { reload: true })">Tell customers</button>
    @endif
  </div>
</div>

@if(session('flash'))
  <div class="ia-flash ia-flash--{{ session('flash')['type'] }}">{{ session('flash')['message'] }}</div>
@endif

<div class="ia-card" style="margin-bottom:14px">
  <div class="ia-card-body" style="padding:16px 20px">
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:14px 18px;font-size:13px">
      <div>
        <div style="font-size:11px;color:var(--ia-text-muted);text-transform:uppercase;letter-spacing:.05em">Distributor</div>
        <div style="margin-top:2px">{{ $shipment->distributor_name ?? '—' }} @if($shipment->distributor_code) <span style="color:var(--ia-text-muted)">· {{ $shipment->distributor_code }}</span>@endif</div>
      </div>
      <div>
        <div style="font-size:11px;color:var(--ia-text-muted);text-transform:uppercase;letter-spacing:.05em">Freight</div>
        <div style="margin-top:2px">{{ '$' . number_format($shipment->shipping_cost_cents / 100, 2) }}
          @if($shipment->shipping_cost_cents) <span style="color:var(--ia-text-muted)">· {{ ['value' => 'spread by line value', 'units' => 'spread by units', 'off' => 'not spread onto cost'][$shipment->freight_method ?: 'value'] ?? '' }}</span>@endif
        </div>
      </div>
      {{-- MARKER-PO: the vendor's invoice, and whether it matched --}}
      <div>
        <div style="font-size:11px;color:var(--ia-text-muted);text-transform:uppercase;letter-spacing:.05em">Invoice</div>
        <div style="margin-top:2px">
          {{ $shipment->vendor_invoice_number ?: '—' }}
          @if($shipment->vendor_invoice_date)<span style="color:var(--ia-text-muted)"> · {{ $shipment->vendor_invoice_date->format('M j, Y') }}</span>@endif
          @if($shipment->invoice_total_cents !== null)<span style="color:var(--ia-text-muted)"> · ${{ number_format($shipment->invoice_total_cents / 100, 2) }}</span>@endif
          @if($shipment->invoice_mismatch_cents)
            <div style="color:var(--ia-warn);font-size:12px">Doesn't match: off by ${{ number_format(abs($shipment->invoice_mismatch_cents) / 100, 2) }} ({{ $shipment->invoice_mismatch_cents > 0 ? 'invoice higher' : 'invoice lower' }})</div>
          @endif
        </div>
      </div>
      @php $shipPos = \App\Models\Tenant\TenantPurchaseOrder::whereIn('id', \App\Models\Tenant\TenantPurchaseOrderLine::whereIn('id', $shipment->items->pluck('purchase_order_line_id')->filter())->select('purchase_order_id'))->get(); @endphp
      @if($shipPos->isNotEmpty())
        <div>
          <div style="font-size:11px;color:var(--ia-text-muted);text-transform:uppercase;letter-spacing:.05em">Purchase orders</div>
          <div style="margin-top:2px">
            @foreach($shipPos as $sp)
              <a href="{{ route('tenant.purchase-orders.show', ['id' => $sp->id]) }}" style="color:var(--ia-link)">{{ $sp->po_number }}</a> <span style="color:var(--ia-text-muted)">· {{ strtolower($sp->statusLabel()) }}</span>@if(! $loop->last)<br>@endif
            @endforeach
          </div>
        </div>
      @endif
      <div>
        <div style="font-size:11px;color:var(--ia-text-muted);text-transform:uppercase;letter-spacing:.05em">Committed</div>
        <div style="margin-top:2px">
          @if($shipment->committed_at)
            {{ tlocal($shipment->committed_at, 'M j, Y g:i A') }}
            @if($shipment->committedBy) <span style="color:var(--ia-text-muted)">· {{ $shipment->committedBy->name }}</span>@endif
          @else
            —
          @endif
        </div>
      </div>
      @if($shipment->notes)
        <div style="grid-column:1 / -1">
          <div style="font-size:11px;color:var(--ia-text-muted);text-transform:uppercase;letter-spacing:.05em">Notes</div>
          <div style="margin-top:2px;white-space:pre-wrap">{{ $shipment->notes }}</div>
        </div>
      @endif
    </div>
  </div>
</div>

<div style="display:grid;grid-template-columns:repeat(4,1fr);gap:0;margin-bottom:14px;border:1px solid var(--ia-border);border-radius:6px;overflow:hidden">
  <div style="padding:12px 14px;border-right:1px solid var(--ia-border)">
    <div style="font-size:11px;color:var(--ia-text-muted);letter-spacing:.05em;text-transform:uppercase">Expected</div>
    <div style="font-size:22px;font-weight:600;margin-top:2px">{{ $shipment->expected_count }}</div>
  </div>
  <div style="padding:12px 14px;border-right:1px solid var(--ia-border)">
    <div style="font-size:11px;color:var(--ia-text-muted);letter-spacing:.05em;text-transform:uppercase">Received</div>
    <div style="font-size:22px;font-weight:600;color:var(--ia-link);margin-top:2px">{{ $shipment->received_count }}</div>
  </div>
  <div style="padding:12px 14px;border-right:1px solid var(--ia-border)">
    <div style="font-size:11px;color:var(--ia-text-muted);letter-spacing:.05em;text-transform:uppercase">Backorder</div>
    <div style="font-size:22px;font-weight:600;color:var(--ia-warn);margin-top:2px">{{ $shipment->backorder_count }}</div>
  </div>
  <div style="padding:12px 14px">
    <div style="font-size:11px;color:var(--ia-text-muted);letter-spacing:.05em;text-transform:uppercase">Unexpected</div>
    <div style="font-size:22px;font-weight:600;color:var(--ia-warn);margin-top:2px">{{ $shipment->unexpected_count }}</div>
  </div>
</div>

<div class="ia-table-wrap">
  <table class="ia-table">
    <thead>
      <tr>
        <th>Item</th>
        <th>SKU</th>
        <th style="text-align:right">Expected</th>
        <th style="text-align:right">Received</th>
        <th>Status</th>
        <th style="text-align:right">Unit cost</th>
        <th style="text-align:right">Line total</th>
      </tr>
    </thead>
    <tbody>
      @foreach($shipment->items as $line)
        @php $isUnx = str_starts_with($line->status, 'unexpected_'); @endphp
        <tr @if($isUnx) style="background:color-mix(in srgb, var(--ia-warn) 6%, transparent)" @endif>
          <td>
            <div style="font-weight:500">{{ $line->name }}</div>
            @if($line->item?->category?->name)
              <div style="font-size:11px;color:var(--ia-text-muted);margin-top:1px">{{ $line->item->category->name }}</div>
            @endif
          </td>
          <td><code style="font-size:11.5px;color:var(--ia-link)">{{ $line->sku }}</code></td>
          <td style="text-align:right;font-variant-numeric:tabular-nums">{{ $isUnx ? '—' : $line->expected_quantity }}</td>
          <td style="text-align:right;font-variant-numeric:tabular-nums">{{ $line->received_quantity }}</td>
          <td>{{ $statusLabels[$line->status] ?? $line->status }}
            @if($line->rejected_quantity)<div style="font-size:11.5px;color:var(--ia-bad)">{{ $line->rejected_quantity }} not accepted · {{ strtolower((string) $line->rejected_reason) }}</div>@endif
            @if($line->freight_cents)<div style="font-size:11.5px;color:var(--ia-text-muted)">+ ${{ number_format($line->freight_cents / 100, 2) }} freight</div>@endif
          </td>
          <td style="text-align:right;font-variant-numeric:tabular-nums">
            {{ $line->unit_cost_cents !== null ? '$' . number_format($line->unit_cost_cents / 100, 2) : '—' }}
          </td>
          <td style="text-align:right;font-variant-numeric:tabular-nums">
            {{ $line->total_cost_cents !== null ? '$' . number_format($line->total_cost_cents / 100, 2) : '—' }}
          </td>
        </tr>
      @endforeach
    </tbody>
  </table>
</div>

<div style="margin-top:18px;padding-top:14px;border-top:1px solid var(--ia-border);font-size:12.5px;color:var(--ia-text-muted)">
  Started by {{ $shipment->createdBy?->name ?? 'Unknown' }} on {{ tlocal($shipment->created_at, 'M j, Y g:i A') }}.
  @if($shipment->isCommitted())
    Movements written under reference <code style="font-size:11.5px;color:var(--ia-link)">receive_shipment / {{ $shipment->id }}</code>.
  @endif
</div>

@include('tenant.inventory._labels')
@endsection
