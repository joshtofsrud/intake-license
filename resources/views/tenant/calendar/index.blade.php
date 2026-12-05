@extends('layouts.tenant.app')
@php
  $pageTitle = 'Calendar';

  // Build the date label + nav targets per current view mode.
  if ($viewMode === 'week') {
    $dateLabel = $weekStart->format('M j') . ' – ' . $weekEnd->format('M j, Y');
  } elseif ($viewMode === 'month') {
    $dateLabel = $monthLabel;
  } else {
    $dateLabel = $date->format('l, F j');
    $dateYear  = $date->format('Y');
  }
@endphp

@section('mobile-fab', 'walk-in')

@section('content')
{{-- the phone's "collapse the top" choice, applied before
     the page draws so the full header never flashes. Only phones act on it. --}}
<script>try { if (localStorage.getItem('ia-cal-compact') === '1') { document.documentElement.classList.add('ia-cal-compact'); } } catch (e) {}</script>

{{-- an override is only honest if the day shows it.
     $overCapacityDays is keyed by date: ['used' => n, 'max' => m]. --}}
@if(!empty($overCapacityDays))
  <div style="border:0.5px solid color-mix(in srgb, var(--ia-bad) 32%, transparent);background:color-mix(in srgb, var(--ia-bad) 9%, transparent);border-radius:8px;padding:10px 13px;margin-bottom:12px;font-size:12.5px;color:var(--ia-bad)">
    <b>Over capacity:</b>
    @foreach($overCapacityDays as $d => $c)
      <span style="margin-right:12px">{{ \Carbon\Carbon::parse($d)->format('D M j') }} — {{ $c['used'] }} of {{ $c['max'] }}</span>
    @endforeach
    <span style="color:var(--ia-text-dim)">Staff added these deliberately. They still count.</span>
  </div>
@endif

<div class="ia-page-head">
  <div class="ia-page-head-left">
    <h1 class="ia-page-title">Calendar</h1>
    <p class="ia-page-subtitle">Your schedule, your shop, one view.</p>
  </div>
    <div class="ia-page-actions" style="margin-left:auto">
      {{-- canonical new-appointment entry point on calendar header --}}
      <button type="button" class="ia-btn ia-btn--primary" onclick="openApptModal()">
        + New appointment
      </button>
    </div>
</div>

<x-tenant.schedule-tabs active="calendar" />

<div class="ia-cal-shell"
     data-view-mode="{{ $viewMode }}"
     @if($viewMode === 'day')
       data-cal-open-min="{{ $openMin }}"
       data-cal-close-min="{{ $closeMin }}"
       data-cal-px-per-min="1.4"
       data-cal-is-today="{{ $isToday ? '1' : '0' }}"
       data-cal-slot-min="{{ $slotMin ?? 30 }}"
     @endif>

  {{-- ===== Toolbar ===== --}}
  <div class="ia-cal-toolbar">
    <div class="ia-cal-toolbar-left">
      <a href="{{ route('tenant.calendar.index', ['view' => $viewMode, 'date' => $todayStr]) }}"
         class="ia-cal-today-btn {{ ($viewMode === 'day' && $isToday) ? 'is-active' : '' }}">
        Today
      </a>
      <div class="ia-cal-nav-group">
        <a href="{{ route('tenant.calendar.index', ['view' => $viewMode, 'date' => $prevDate]) }}"
           class="ia-cal-nav-btn"
           aria-label="Previous {{ $viewMode }}">‹</a>
        <a href="{{ route('tenant.calendar.index', ['view' => $viewMode, 'date' => $nextDate]) }}"
           class="ia-cal-nav-btn"
           aria-label="Next {{ $viewMode }}">›</a>
      </div>
      <div class="ia-cal-date-label">
        {{ $dateLabel }}
        @if($viewMode === 'day')
          <span class="ia-cal-date-year">{{ $dateYear }}</span>
        @endif
      </div>
    </div>
    <div class="ia-cal-toolbar-right">
      @if($viewMode === 'day')
        <button type="button" class="ia-cal-new-appt-btn" id="ia-cal-new-appt-btn"
                data-armed="0"
                aria-label="Place a new appointment on the calendar">
          <span class="ia-cal-new-appt-btn-idle" title="Click a free time on the calendar to book it">Place on calendar</span>
          <span class="ia-cal-new-appt-btn-armed">◉ Placing appointment</span>
        </button>
      @endif
      <button type="button" class="ia-cal-legend-trigger" id="ia-cal-legend-trigger"
              aria-label="Show calendar legend" aria-expanded="false">
        <svg width="14" height="14" viewBox="0 0 14 14" fill="none">
          <circle cx="7" cy="7" r="6" stroke="currentColor" stroke-width="1.2"/>
          <path d="M5.4 5.2c0-.9.7-1.6 1.6-1.6s1.6.7 1.6 1.6c0 .7-.4 1.1-1 1.4-.4.2-.6.4-.6.7v.5"
                stroke="currentColor" stroke-width="1.2" stroke-linecap="round" fill="none"/>
          <circle cx="7" cy="10" r=".7" fill="currentColor"/>
        </svg>
        <span class="ia-cal-legend-trigger-label">Legend</span>
      </button>
      <div class="ia-cal-view-switch">
        <a href="{{ route('tenant.calendar.index', ['view' => 'day', 'date' => ($viewMode === 'day' ? $dateStr : ($viewMode === 'week' ? $weekStartStr : $monthAnchor->toDateString()))]) }}"
           class="ia-cal-view-btn {{ $viewMode === 'day' ? 'is-active' : '' }}"
           data-view="day">Day</a>
        <a href="{{ route('tenant.calendar.index', ['view' => 'week', 'date' => ($viewMode === 'day' ? $dateStr : ($viewMode === 'week' ? $weekStartStr : $monthAnchor->toDateString()))]) }}"
           class="ia-cal-view-btn {{ $viewMode === 'week' ? 'is-active' : '' }}"
           data-view="week">Week</a>
        <a href="{{ route('tenant.calendar.index', ['view' => 'month', 'date' => ($viewMode === 'day' ? $dateStr : ($viewMode === 'week' ? $weekStartStr : $monthAnchor->toDateString()))]) }}"
           class="ia-cal-view-btn {{ $viewMode === 'month' ? 'is-active' : '' }}"
           data-view="month">Month</a>
      </div>
    </div>
  </div>

  {{-- ===== Legend panel (collapsible, persisted in localStorage) ===== --}}
  <div class="ia-cal-legend" id="ia-cal-legend" hidden>
    <div class="ia-cal-legend-section">
      <div class="ia-cal-legend-heading">Appointment status</div>
      <div class="ia-cal-legend-rows">
        <div class="ia-cal-legend-row">
          <span class="ia-cal-legend-swatch is-status-pending"></span>
          <span class="ia-cal-legend-text"><strong>Pending</strong> · dashed border. Booked but not yet confirmed.</span>
        </div>
        <div class="ia-cal-legend-row">
          <span class="ia-cal-legend-swatch is-status-confirmed"></span>
          <span class="ia-cal-legend-text"><strong>Confirmed</strong> · solid block. Customer is locked in.</span>
        </div>
        <div class="ia-cal-legend-row">
          <span class="ia-cal-legend-swatch is-status-in-progress"></span>
          <span class="ia-cal-legend-text"><strong>In progress</strong> · accent border. Work has started.</span>
        </div>
        <div class="ia-cal-legend-row">
          <span class="ia-cal-legend-swatch is-status-completed"></span>
          <span class="ia-cal-legend-text"><strong>Completed</strong> · muted with check. Done and closed.</span>
        </div>
        <div class="ia-cal-legend-row">
          <span class="ia-cal-legend-text ia-cal-legend-note">Cancelled appointments are hidden from the grid by default. Find them in the Appointments list with the status filter.</span>
        </div>
      </div>
    </div>

    @if($viewMode === 'day')
    <div class="ia-cal-legend-section">
      <div class="ia-cal-legend-heading">Time blocks</div>
      <div class="ia-cal-legend-rows">
        <div class="ia-cal-legend-row">
          <span class="ia-cal-legend-swatch is-bookend"></span>
          <span class="ia-cal-legend-text"><strong>Prep / cleanup</strong> · hatched bands above and below an appointment. Time the customer doesn't see, but the resource is occupied.</span>
        </div>
        <div class="ia-cal-legend-row">
          <span class="ia-cal-legend-swatch is-hold"></span>
          <span class="ia-cal-legend-text"><strong>Walk-in hold</strong> · lime dashed. Reserved capacity for walk-in customers — converts to an appointment when one arrives.</span>
        </div>
        <div class="ia-cal-legend-row">
          <span class="ia-cal-legend-swatch is-break"></span>
          <span class="ia-cal-legend-text"><strong>Break</strong> · hatched neutral. Lunch, vendor visits, anything that takes a resource off the schedule.</span>
        </div>
      </div>
    </div>

    <div class="ia-cal-legend-section">
      <div class="ia-cal-legend-heading">Resource color</div>
      <div class="ia-cal-legend-rows">
        <div class="ia-cal-legend-row">
          <span class="ia-cal-legend-text">The colored strip on the left of each block matches the resource's dot in the column header. Set or change resource colors on the <a href="{{ route('tenant.resources.index') }}">Resources page</a>.</span>
        </div>
      </div>
    </div>
    @endif
  </div>

  {{-- ===== Resource filter (day + week only; month merges resources) ===== --}}
  @if($viewMode !== 'month' && $allResources->count() > 1)
    @php
      $visibleCount = $resources->count();
      if ($filterMode === 'all') {
        $filterButtonLabel = 'All';
      } elseif ($visibleCount === 1) {
        $filterButtonLabel = $resources->first()->name;
      } else {
        $filterButtonLabel = $visibleCount . ' selected';
      }
    @endphp

    <button type="button" class="ia-cal-filter-trigger" id="ia-cal-filter-trigger"
            aria-label="Filter resources" aria-haspopup="dialog">
      <svg width="14" height="14" viewBox="0 0 14 14" fill="none">
        <path d="M2 3h10M3.5 7h7M5 11h4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/>
      </svg>
      <span class="ia-cal-filter-trigger-label">{{ $filterButtonLabel }}</span>
      @if($filterMode !== 'all')
        <span class="ia-cal-filter-trigger-dot" aria-hidden="true"></span>
      @endif
    </button>

    <div class="ia-cal-filter-bar" id="ia-cal-filter-bar"
         data-current-mode="{{ $filterMode }}">
      <span class="ia-cal-filter-label">Show</span>
      <button type="button"
              class="ia-cal-fchip ia-cal-fchip-all {{ $filterMode === 'all' ? 'is-on' : '' }}"
              data-action="all">All</button>
      @foreach($allResources as $r)
        @php $isVisible = in_array($r->id, $resources->pluck('id')->all()); @endphp
        <button type="button"
                class="ia-cal-fchip {{ $isVisible ? 'is-on' : '' }}"
                data-resource-id="{{ $r->id }}">
          <span class="ia-cal-fchip-dot" style="background: {{ $r->color_hex ?: '#888' }};"></span>
          {{ $r->name }}
        </button>
      @endforeach
    </div>

    <div class="ia-cal-filter-sheet" id="ia-cal-filter-sheet" aria-hidden="true" role="dialog" aria-modal="true">
      <div class="ia-cal-filter-sheet-backdrop" onclick="CalendarFilterSheet.close()"></div>
      <div class="ia-cal-filter-sheet-panel">
        <div class="ia-cal-filter-sheet-handle"></div>
        <div class="ia-cal-filter-sheet-head">
          <span class="ia-cal-filter-sheet-title">Filter resources</span>
          <button type="button" class="ia-cal-filter-sheet-close" onclick="CalendarFilterSheet.close()" aria-label="Close">×</button>
        </div>
        <div class="ia-cal-filter-sheet-body">
          <button type="button"
                  class="ia-cal-sheet-row {{ $filterMode === 'all' ? 'is-on' : '' }}"
                  data-action="all">
            <span class="ia-cal-sheet-row-label">All resources</span>
            @if($filterMode === 'all')
              <span class="ia-cal-sheet-check" aria-hidden="true">✓</span>
            @endif
          </button>
          @foreach($allResources as $r)
            @php $isVisible = in_array($r->id, $resources->pluck('id')->all()); @endphp
            <button type="button"
                    class="ia-cal-sheet-row {{ $isVisible ? 'is-on' : '' }}"
                    data-resource-id="{{ $r->id }}">
              <span class="ia-cal-sheet-row-dot" style="background: {{ $r->color_hex ?: '#888' }};"></span>
              <span class="ia-cal-sheet-row-label">
                {{ $r->name }}
                @if($r->subtitle)
                  <span class="ia-cal-sheet-row-sub">· {{ $r->subtitle }}</span>
                @endif
              </span>
@if($isVisible)
                <span class="ia-cal-sheet-check" aria-hidden="true">✓</span>
              @endif
            </button>
          @endforeach
        </div>
      </div>
    </div>
  @endif

  {{-- ===== View dispatcher ===== --}}
  @if($viewMode === 'week')
    @include('tenant.calendar._week-grid')
  @elseif($viewMode === 'month')
    @include('tenant.calendar._month-grid')
  @else
    @include('tenant.calendar._day-grid')
  @endif

</div>

{{-- MOBILE-SCHEDULE v1 — renders below desktop calendar; CSS hides whichever
     view isn't appropriate for the current viewport. Both views use the same
     controller data. --}}
@include('tenant.calendar._mobile-schedule')

{{-- Drag-to-reschedule ghost preview (hidden by default; JS shows during drag) --}}
<div class="ia-cal-drag-ghost" id="ia-cal-drag-ghost" hidden>
  <div class="ia-cal-drag-ghost-name" id="ia-cal-drag-ghost-name"></div>
  <div class="ia-cal-drag-ghost-time" id="ia-cal-drag-ghost-time"></div>
</div>
<div class="ia-cal-drag-time-label" id="ia-cal-drag-time-label" hidden></div>

{{-- Quick-book modal (day view only — week/month drill to day to book) --}}
@if($viewMode === 'day')
<div class="qb-modal" id="qb-modal" style="display:none">
  <div class="qb-modal-backdrop" onclick="QuickBook.close()"></div>
  <div class="qb-modal-card">
    <div class="qb-modal-head">
      <div>
        <div class="qb-modal-title">New appointment</div>
        <div class="qb-modal-context" id="qb-context">—</div>
      </div>
      <button type="button" class="qb-modal-close" onclick="QuickBook.close()" aria-label="Close">×</button>
    </div>

    <div class="qb-tabs">
      <button type="button" class="qb-tab is-active" data-qb-tab="appointment">Appointment</button>
      <button type="button" class="qb-tab" data-qb-tab="break">Break</button>
    </div>

    <div class="qb-modal-body">
      <div class="qb-pane" data-qb-pane="appointment">
      <div class="qb-field">
        <label>Customer</label>
        <input type="text" id="qb-customer-search" placeholder="Search by name or email, or fill in the fields below" autocomplete="off">
        <div id="qb-customer-results" class="qb-results" style="display:none"></div>
      </div>

      <div id="qb-new-customer">
        <div class="qb-field-row">
          <div class="qb-field"><label>First name</label><input type="text" id="qb-first-name"></div>
          <div class="qb-field"><label>Last name</label><input type="text" id="qb-last-name"></div>
        </div>
        <div class="qb-field-row">
          <div class="qb-field"><label>Email</label><input type="email" id="qb-email"></div>
          <div class="qb-field"><label>Phone</label><input type="tel" id="qb-phone"></div>
        </div>
      </div>

      <div class="qb-field-row">
        <div class="qb-field">
          <label>Date</label>
          <input type="date" id="qb-date">
        </div>
        <div class="qb-field">
          <label>Time</label>
          <input type="time" id="qb-time" step="900">
        </div>
      </div>

      <div class="qb-field">
        <label>Resource</label>
        <select id="qb-resource"><option value="">Select a resource…</option></select>
      </div>

      <div class="qb-field">
        <label>Service</label>
        <select id="qb-service"><option value="">Select a service…</option></select>
      </div>
      </div><!-- /qb-pane appointment -->

      <div class="qb-pane" data-qb-pane="break" style="display:none">
        <div class="qb-mode-toggle" role="radiogroup">
          <button type="button" class="qb-mode-btn is-active" data-qb-mode="duration" role="radio" aria-checked="true">Duration</button>
          <button type="button" class="qb-mode-btn" data-qb-mode="rest_of_day" role="radio" aria-checked="false">Rest of day</button>
        </div>

        <div class="qb-mode-pane" data-qb-mode-pane="duration">
          <div class="qb-chip-row">
            <button type="button" class="qb-chip" data-qb-duration="15">15m</button>
            <button type="button" class="qb-chip is-active" data-qb-duration="30">30m</button>
            <button type="button" class="qb-chip" data-qb-duration="60">1h</button>
            <button type="button" class="qb-chip" data-qb-duration="120">2h</button>
          </div>
          <div class="qb-field qb-field-inline">
            <label>Or custom</label>
            <input type="number" id="qb-duration-custom" min="5" max="1440" step="5" placeholder="minutes">
          </div>
        </div>

        <div class="qb-mode-pane" data-qb-mode-pane="rest_of_day" style="display:none">
          <div class="qb-rest-helper" id="qb-rest-helper">
            Blocks from start time until close.
          </div>
        </div>

        <div class="qb-field">
          <label>Label (shows on calendar)</label>
          <input type="text" id="qb-break-label" placeholder="Out for the day" maxlength="100">
        </div>
      </div><!-- /qb-pane break -->

      <div id="qb-error" class="qb-error" style="display:none"></div>
    </div>

    <div class="qb-modal-foot">
      <button type="button" class="ia-btn ia-btn--ghost" onclick="QuickBook.close()">Cancel</button>
      <button type="button" class="ia-btn ia-btn--primary" id="qb-submit" onclick="QuickBook.submit()" data-default-text="Book appointment">Book appointment</button>
    </div>
  </div>
</div>
@endif

@if($viewMode === 'day' && !empty($prefillCustomer ?? null))
<script>
  window.IntakeCalendarPrefill = @json($prefillCustomer);
</script>
@endif

@if($viewMode === 'day')
{{-- ===== Placement-mode banner (hidden until armed) ===== --}}
<div class="ia-cal-placement-banner" id="ia-cal-placement-banner" hidden>
  <div class="ia-cal-placement-banner-left">
    <span class="ia-cal-placement-banner-icon">+</span>
    <span class="ia-cal-placement-banner-text">
      Click any open slot to place a <strong id="ia-cal-placement-duration">{{ $slotMin ?? 30 }}-minute</strong> appointment
    </span>
    <span class="ia-cal-placement-banner-meta">· duration adjusts when you pick services</span>
  </div>
  <button type="button" class="ia-cal-placement-banner-cancel" id="ia-cal-placement-cancel-btn">
    Cancel (Esc)
  </button>
</div>

{{-- ===== Ghost block (placeholder; JS positions/hides) ===== --}}
<div class="ia-cal-ghost-block" id="ia-cal-ghost-block" hidden>
  <div class="ia-cal-ghost-title">+ New appointment</div>
  <div class="ia-cal-ghost-meta" id="ia-cal-ghost-meta">—</div>
</div>

@endif

{{-- defines window.openApptModal() --}}
@include('tenant.appointments._create_modal')

@endsection

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/tenant/calendar.css') }}?v={{ filemtime(public_path('css/tenant/calendar.css')) }}">
@endpush

@push('scripts')
  <script src="{{ asset('js/tenant/calendar.js') }}?v={{ filemtime(public_path('js/tenant/calendar.js')) }}" defer></script>
@endpush
