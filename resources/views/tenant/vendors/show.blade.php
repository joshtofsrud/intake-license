@extends('layouts.tenant.app')
{{-- MARKER-TZ-LOCAL: stamps shown in the shop's time zone, not UTC --}}
@php $pageTitle = $vendor->name; @endphp
@section('content')

{{-- VENDOR-SHOW · stat tiles + items + open SOs + recent shipments --}}

<div class="ia-page-head">
  <div class="ia-page-head-left">
    <div class="ia-text-muted" style="font-size:11px;text-transform:uppercase;letter-spacing:0.06em;font-weight:600;margin-bottom:4px">
      <a href="{{ route('tenant.vendors.index') }}" style="color:inherit;text-decoration:none">← Vendors</a>
    </div>
    <h1 class="ia-page-title">
      {{ $vendor->name }}
      @if(!$vendor->is_active)
        <span class="ia-pill ia-pill--muted" style="margin-left:8px;vertical-align:middle;font-size:11px">Inactive</span>
      @endif
    </h1>
    <p class="ia-page-subtitle">
      @if($vendor->website){{ $vendor->website }}@endif
      @if($vendor->account_number) · account #{{ $vendor->account_number }} @endif
    </p>
  </div>
  <div class="ia-page-actions">
    <a href="{{ route('tenant.vendors.edit', ['id' => $vendor->id]) }}"
       class="ia-btn ia-btn--secondary">Edit</a>
  </div>
</div>

@if(session('flash'))
  <div class="ia-flash ia-flash--{{ session('flash')['type'] }}">{{ session('flash')['message'] }}</div>
@endif

{{-- ========== STAT TILES ========== --}}
<div class="vendor-stats">
  <div class="vendor-stat">
    <div class="vendor-stat-label">Items sourced</div>
    <div class="vendor-stat-value">{{ number_format($itemCount) }}</div>
    <div class="vendor-stat-sub">
      @if($itemCount > 0) through item-vendor pivot @else none yet @endif
    </div>
  </div>
  {{-- MARKER-PO: the lead time you set, and the one learned from your own POs --}}
  @php $learnedOk = (int) $vendor->learned_po_count >= 3 && $vendor->learned_lead_days !== null; @endphp
  <div class="vendor-stat">
    <div class="vendor-stat-label">Lead time</div>
    <div class="vendor-stat-value">
      @if($vendor->learned_lead_days !== null){{ rtrim(rtrim(number_format((float) $vendor->learned_lead_days, 1), '0'), '.') }}<span style="font-size:14px;color:var(--ia-text-muted);font-weight:500">d learned</span>
      @elseif($vendor->lead_time_days !== null){{ $vendor->lead_time_days }}<span style="font-size:14px;color:var(--ia-text-muted);font-weight:500">d set</span>
      @else <span class="ia-text-muted">—</span> @endif
    </div>
    <div class="vendor-stat-sub">
      @if($vendor->learned_lead_days !== null)
        placed → received in full, {{ $vendor->learned_po_count }} {{ Str::plural('PO', $vendor->learned_po_count) }}{{ $vendor->lead_time_days !== null ? ' · you set ' . $vendor->lead_time_days . 'd' : '' }}
      @elseif($vendor->lead_time_days !== null)
        learned once POs are received
      @else
        set one on Edit; new POs' expected dates start from it
      @endif
      · new POs use {{ $vendor->lead_time_mode === 'learned' && $learnedOk ? 'learned' : ($vendor->lead_time_days !== null ? 'the one you set' : 'none yet') }}
    </div>
  </div>
  <div class="vendor-stat">
    <div class="vendor-stat-label">Open SOs</div>
    <div class="vendor-stat-value">{{ number_format($openSoCount) }}</div>
    <div class="vendor-stat-sub">
      @if($openSoCount > 0) needed / ordered / arrived @else nothing in flight @endif
    </div>
  </div>
  <div class="vendor-stat">
    <div class="vendor-stat-label">Recent shipments</div>
    <div class="vendor-stat-value">{{ number_format($recentShipments->count()) }}</div>
    <div class="vendor-stat-sub">last 10 · all-time history</div>
  </div>
</div>

<div class="vendor-show-grid">

  {{-- LEFT COLUMN --}}
  <div class="vendor-show-col">

    {{-- Items sourced from this vendor --}}
    <div class="ia-card">
      <div class="ia-card-head">
        <span class="ia-card-title">Items sourced from {{ $vendor->name }}</span>
        @if($items->count() > 0)
          <span class="ia-text-muted" style="font-size:11.5px">{{ $items->count() }} {{ Str::plural('item', $items->count()) }}</span>
        @endif
      </div>
      @if($items->isEmpty())
        <div class="ia-card-body">
          <p class="ia-text-muted" style="font-size:13px;margin:0">
            No items linked yet. Items get linked when staff sets this vendor as a source on an item detail page (Stage 5), or when a special order is placed and arrives.
          </p>
        </div>
      @else
        <table class="ia-table ia-table--inset">
          <thead>
            <tr>
              <th>Item</th>
              <th>Vendor SKU</th>
              <th>Unit cost</th>
              <th>Last ordered</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            @foreach($items as $item)
              <tr>
                <td>
                  <strong>{{ $item->name }}</strong>
                  @if($item->sku)<div class="ia-text-muted" style="font-size:11.5px">{{ $item->sku }}</div>@endif
                </td>
                <td class="ia-text-muted">{{ $item->pivot->vendor_sku ?: '—' }}</td>
                <td>
                  @if($item->pivot->unit_cost_cents !== null)
                    {{ format_money($item->pivot->unit_cost_cents) }}
                  @else
                    <span class="ia-text-muted">—</span>
                  @endif
                </td>
                <td class="ia-text-muted" style="font-size:12px">
                  @if($item->pivot->last_ordered_at)
                    {{ \Carbon\Carbon::parse($item->pivot->last_ordered_at)->format('M j, Y') }}
                  @else
                    <em>never</em>
                  @endif
                </td>
                <td>
                  @if($item->pivot->is_preferred)
                    <span class="ia-pill ia-pill--accent">Preferred</span>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      @endif
    </div>

    {{-- Open special orders for this vendor --}}
    <div class="ia-card" style="margin-top:18px">
      <div class="ia-card-head">
        <span class="ia-card-title">Open special orders</span>
        @if($openSos->count() > 0)
          <span class="ia-text-muted" style="font-size:11.5px">{{ $openSos->count() }} open</span>
        @endif
      </div>
      @if($openSos->isEmpty())
        <div class="ia-card-body">
          <p class="ia-text-muted" style="font-size:13px;margin:0">
            No open special orders with this vendor. Once Stage 4b (SO list + detail) ships, this list will populate from {{ $vendor->name }}'s outstanding orders.
          </p>
        </div>
      @else
        <table class="ia-table ia-table--inset">
          <thead>
            <tr>
              <th>SO</th>
              <th>Item</th>
              <th>Status</th>
              <th>ETA</th>
            </tr>
          </thead>
          <tbody>
            @foreach($openSos as $so)
              <tr>
                <td class="ia-text-muted">{{ $so->so_number }}</td>
                <td>
                  <strong>{{ $so->item_name_snapshot }}</strong>
                  @if($so->quantity > 1)<span class="ia-text-muted"> ×{{ $so->quantity }}</span>@endif
                </td>
                <td>
                  <span class="so-status so-status--{{ $so->status }}">{{ $so->statusLabel() }}</span>
                </td>
                <td class="ia-text-muted" style="font-size:12px">
                  @if($so->expected_arrival_date)
                    @php $eta = $so->expected_arrival_date; @endphp
                    @php $isOverdue = $so->status === 'ordered' && $eta->isPast(); @endphp
                    @if($isOverdue)
                      <span style="color:var(--ia-bad);font-weight:600">{{ $eta->format('M j') }} — overdue</span>
                    @else
                      {{ $eta->format('M j') }}
                    @endif
                  @else
                    <em>—</em>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      @endif
    </div>

  </div>

  {{-- RIGHT COLUMN --}}
  <div class="vendor-show-col">

    {{-- Contact card --}}
    <div class="ia-card">
      <div class="ia-card-head">
        <span class="ia-card-title">Contact</span>
      </div>
      <div class="ia-card-body" style="padding-top:14px">
        <div class="vendor-contact-grid">
          <div class="vendor-contact-row">
            <span class="vendor-contact-label">Email</span>
            <span class="vendor-contact-value">{{ $vendor->contact_email ?: '—' }}</span>
          </div>
          <div class="vendor-contact-row">
            <span class="vendor-contact-label">Phone</span>
            <span class="vendor-contact-value">{{ $vendor->contact_phone ?: '—' }}</span>
          </div>
          <div class="vendor-contact-row">
            <span class="vendor-contact-label">Website</span>
            <span class="vendor-contact-value">{{ $vendor->website ?: '—' }}</span>
          </div>
          <div class="vendor-contact-row">
            <span class="vendor-contact-label">Account #</span>
            <span class="vendor-contact-value">{{ $vendor->account_number ?: '—' }}</span>
          </div>
        </div>
        @if($vendor->notes)
          <div class="vendor-notes">
            <div class="vendor-contact-label" style="margin-bottom:6px">Notes</div>
            <div style="font-size:13px;color:var(--ia-text);line-height:1.55">{{ $vendor->notes }}</div>
          </div>
        @endif
      </div>
    </div>

    {{-- MARKER-PO: purchase orders with this vendor --}}
    <div class="ia-card" style="margin-top:18px">
      <div class="ia-card-head">
        <span class="ia-card-title">Purchase orders</span>
        <a href="{{ route('tenant.purchase-orders.index', ['vendor' => $vendor->id, 'tab' => 'open']) }}" style="font-size:12px;color:var(--ia-link)">All →</a>
      </div>
      @if($recentPos->isEmpty())
        <div class="ia-card-body"><p class="ia-text-muted" style="font-size:13px;margin:0">No purchase orders placed with {{ $vendor->name }} yet.</p></div>
      @else
        <div class="ia-card-body" style="padding-top:8px">
          @foreach($recentPos as $p)
            @php
              $ord = (int) $p->lines->sum('qty_ordered'); $got = (int) $p->lines->sum(fn ($l) => min($l->qty_received, $l->qty_ordered));
              $days = $p->placed_at && $p->received_at ? (int) $p->placed_at->copy()->startOfDay()->diffInDays($p->received_at->copy()->startOfDay()) : null;
            @endphp
            <div style="display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-bottom:0.5px solid var(--ia-border);font-size:13px">
              <div>
                <a href="{{ route('tenant.purchase-orders.show', ['id' => $p->id]) }}" style="font-weight:600;color:var(--ia-text);text-decoration:none">{{ $p->po_number }}</a>
                <div class="ia-text-muted" style="font-size:11.5px">{{ $p->statusLabel() }} · placed {{ tlocal($p->placed_at, 'M j') }}{{ $days !== null ? ' · ' . $days . ' ' . Str::plural('day', $days) : '' }}</div>
              </div>
              <div class="ia-text-muted" style="font-size:12px;text-align:right">
                @if(in_array($p->status, ['received', 'closed_short'], true) && $ord) {{ (int) round($got / $ord * 100) }}% filled @elseif($p->isOpen()) {{ $p->owedUnits() }} still owed @endif
              </div>
            </div>
          @endforeach
        </div>
      @endif
    </div>

    {{-- Recent receive shipments --}}
    <div class="ia-card" style="margin-top:18px">
      <div class="ia-card-head">
        <span class="ia-card-title">Recent receive shipments</span>
        @if($recentShipments->count() > 0)
          <span class="ia-text-muted" style="font-size:11.5px">{{ $recentShipments->count() }} {{ Str::plural('shipment', $recentShipments->count()) }}</span>
        @endif
      </div>
      @if($recentShipments->isEmpty())
        <div class="ia-card-body">
          <p class="ia-text-muted" style="font-size:13px;margin:0">
            No receive shipments linked to this vendor yet.
          </p>
        </div>
      @else
        <div class="ia-card-body" style="padding-top:8px">
          @foreach($recentShipments as $sh)
            <div style="display:flex;justify-content:space-between;padding:8px 0;border-bottom:0.5px solid var(--ia-border);font-size:13px">
              <div>
                <strong>{{ $sh->shipment_number }}</strong>
                <div class="ia-text-muted" style="font-size:11.5px">
                  {{ $sh->received_count }} {{ Str::plural('item', $sh->received_count) }}
                  · {{ ucfirst($sh->status) }}
                </div>
              </div>
              <div class="ia-text-muted" style="font-size:12px;text-align:right">
                @if($sh->received_date){{ \Carbon\Carbon::parse($sh->received_date)->format('M j, Y') }}@else <em>draft</em> @endif
              </div>
            </div>
          @endforeach
        </div>
      @endif
    </div>

    {{-- Delete card — last, separate, with confirmation --}}
    <div class="ia-card" style="margin-top:18px;border-color:color-mix(in srgb, var(--ia-bad) 18%, transparent)">
      <div class="ia-card-head">
        <span class="ia-card-title">Danger zone</span>
      </div>
      <div class="ia-card-body">
        <p class="ia-text-muted" style="font-size:12.5px;margin:0 0 12px;line-height:1.55">
          Soft-deletes the vendor. Existing item-vendor pivot rows and SO records still resolve their vendor (via withTrashed). Blocked if any open SOs reference this vendor.
        </p>
        <form method="POST"
              action="{{ route('tenant.vendors.destroy', ['id' => $vendor->id]) }}"
              onsubmit="return confirm('Remove this vendor? Existing data stays linked but the vendor will no longer appear in lists.');">
          @csrf
          @method('DELETE')
          <button type="submit" class="ia-btn ia-btn--danger ia-btn--small">Remove vendor</button>
        </form>
      </div>
    </div>

  </div>

</div>

@push('styles')
<style>
/* VENDOR-SHOW · stat tiles + 2-column grid */

.vendor-stats {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 12px;
  margin-bottom: 20px;
}
@media (max-width: 800px) {
  .vendor-stats { grid-template-columns: repeat(2, 1fr); }
}
.vendor-stat {
  background: var(--ia-surface);
  border: 0.5px solid var(--ia-border);
  border-radius: var(--ia-r-lg);
  padding: 14px 16px;
}
.vendor-stat-label {
  font-size: 10.5px; text-transform: uppercase; letter-spacing: 0.08em;
  color: var(--ia-text-muted); font-weight: 600; margin-bottom: 6px;
}
.vendor-stat-value {
  font-size: 22px; font-weight: 700; letter-spacing: -0.01em;
  font-variant-numeric: tabular-nums;
}
.vendor-stat-sub {
  font-size: 11px; color: var(--ia-text-muted); margin-top: 2px;
}

.vendor-show-grid {
  display: grid;
  grid-template-columns: 1.6fr 1fr;
  gap: 18px;
}
@media (max-width: 900px) {
  .vendor-show-grid { grid-template-columns: 1fr; }
}
.vendor-show-col { display: flex; flex-direction: column; }

.vendor-contact-grid { display: grid; gap: 10px; }
.vendor-contact-row {
  display: grid;
  grid-template-columns: 80px 1fr;
  gap: 8px;
  font-size: 13px;
}
.vendor-contact-label {
  font-size: 10.5px; text-transform: uppercase; letter-spacing: 0.06em;
  color: var(--ia-text-muted); font-weight: 600;
  align-self: center;
}
.vendor-contact-value { color: var(--ia-text); }
.vendor-notes {
  margin-top: 14px; padding-top: 14px; border-top: 0.5px solid var(--ia-border);
}

/* SO status pills — copy-friendly with the design language */
.so-status {
  display: inline-block; padding: 2px 8px; border-radius: 99px;
  font-size: 10.5px; font-weight: 600;
  text-transform: uppercase; letter-spacing: 0.05em;
}
.so-status--needed   { background: color-mix(in srgb, var(--ia-violet) 10%, transparent); color: var(--ia-violet); }
.so-status--ordered  { background: color-mix(in srgb, var(--ia-info) 10%, transparent);  color: var(--ia-info); }
.so-status--arrived  { background: color-mix(in srgb, var(--ia-tint) 10%, transparent); color: var(--ia-link); }
.so-status--pulled   { background: rgba(200,200,200,0.06); color: var(--ia-text-muted); }
.so-status--cancelled{ background: color-mix(in srgb, var(--ia-bad) 10%, transparent); color: var(--ia-bad); text-decoration: line-through; }

/* Small variant of the destructive button */
.ia-btn--danger {
  background: color-mix(in srgb, var(--ia-bad) 6%, transparent);
  color: var(--ia-bad);
  border: 0.5px solid color-mix(in srgb, var(--ia-bad) 30%, transparent);
}
.ia-btn--danger:hover { background: color-mix(in srgb, var(--ia-bad) 12%, transparent); }

.ia-table--inset {
  border: none;
  border-top: 0.5px solid var(--ia-border);
  border-radius: 0;
}
</style>
@endpush

@endsection
