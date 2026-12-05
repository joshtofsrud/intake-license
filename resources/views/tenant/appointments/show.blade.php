@extends('layouts.tenant.app')
@php
  $pageTitle = $appointment->ra_number;
  $statusLabels = \App\Support\AppointmentStatus::LABELS; // single source
  $transitionLabels = [
    'confirmed'   => 'Confirm',
    'in_progress' => 'Start work',
    'completed'   => 'Mark completed',
    'shipped'     => 'Mark shipped',
    'closed'      => 'Close job',
    'cancelled'   => 'Cancel appointment',
    'refunded'    => 'Refund',
  ];
  $updateUrl = route('tenant.appointments.update', $appointment->id);
@endphp

<style>
.appt-layout { display: grid; grid-template-columns: 1fr 300px; gap: 20px; align-items: start; }
.appt-section-label { font-size: 11px; text-transform: uppercase; letter-spacing: .07em; font-weight: 500; opacity: .45; margin-bottom: 10px; }
.appt-line-items { width: 100%; border-collapse: collapse; font-size: 13px; }
.appt-line-items th { font-size: 11px; text-transform: uppercase; letter-spacing: .06em; font-weight: 500; opacity: .45; padding: 6px 0; text-align: left; border-bottom: 0.5px solid var(--ia-border); }
.appt-line-items td { padding: 10px 0; border-bottom: 0.5px solid var(--ia-border); vertical-align: middle; }
.appt-line-items tr:last-child td { border-bottom: none; }
.appt-line-items .ia-num { text-align: right; font-variant-numeric: tabular-nums; }
.appt-total-row { display: flex; justify-content: space-between; padding: 10px 0; border-top: 0.5px solid var(--ia-border); font-weight: 500; }
.appt-response { display: flex; flex-direction: column; gap: 2px; padding: 10px 0; border-bottom: 0.5px solid var(--ia-border); }
.appt-response:last-child { border-bottom: none; }
.appt-response-label { font-size: 11px; opacity: .45; }
.appt-response-value { font-size: 13px; }
.appt-charge-row { display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 0.5px solid var(--ia-border); font-size: 13px; }
.appt-charge-row:last-child { border-bottom: none; }
.sidebar-stat { display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 0.5px solid var(--ia-border); font-size: 13px; }
.sidebar-stat:last-child { border-bottom: none; }
.sidebar-stat-label { opacity: .5; }
.sidebar-stat-value { font-weight: 500; }
.add-charge-form { display: none; margin-top: 12px; padding-top: 12px; border-top: 0.5px solid var(--ia-border); }
.add-charge-form.open { display: block; }
@media (max-width: 900px) { .appt-layout { grid-template-columns: 1fr; } }

/* Status progress bar */
.appt-progress-card { padding: 18px 24px; margin-bottom: 20px; }
.appt-progress-bar { display: flex; align-items: flex-start; justify-content: space-between; position: relative; gap: 4px; }
.appt-progress-bar::before { content: ''; position: absolute; top: 12px; left: 12px; right: 12px; height: 2px; background: var(--ia-border); z-index: 0; }
.appt-progress-bar::after {
  content: ''; position: absolute; top: 12px; left: 12px; height: 2px; background: var(--ia-accent); z-index: 0;
  width: calc((100% - 24px) * var(--progress, 0));
  transition: width .25s ease;
}
.appt-progress-step {
  display: flex; flex-direction: column; align-items: center; gap: 6px;
  position: relative; z-index: 1; background: transparent; border: none; cursor: pointer; padding: 0;
  flex: 1; min-width: 0; font-family: inherit;
}
.appt-progress-step:disabled { cursor: default; }
.appt-progress-dot {
  width: 24px; height: 24px; border-radius: 50%;
  background: var(--ia-surface); border: 0.5px solid var(--ia-border);
  display: flex; align-items: center; justify-content: center;
  transition: background var(--ia-t), border-color var(--ia-t);
  color: var(--ia-text);
}
.appt-progress-step.is-done .appt-progress-dot { background: var(--ia-accent); border-color: var(--ia-accent); color: var(--ia-accent-text); }
.appt-progress-step.is-current .appt-progress-dot { border: 2px solid var(--ia-accent); background: var(--ia-surface); }
.appt-progress-dot-inner { width: 8px; height: 8px; border-radius: 50%; background: var(--ia-accent); }
.appt-progress-label { font-size: 11px; color: var(--ia-text-muted); transition: color var(--ia-t); }
.appt-progress-step.is-current .appt-progress-label { font-weight: 500; color: var(--ia-text); }
.appt-progress-step:not(:disabled):hover .appt-progress-dot { border-color: var(--ia-accent); }
.appt-progress-step.is-saving .appt-progress-dot { opacity: .5; }

/* Terminal state card (cancelled / refunded) */
.appt-terminal-card { display: flex; align-items: center; gap: 14px; padding: 18px 24px; margin-bottom: 20px; }
.appt-terminal-icon { width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; flex-shrink: 0; color: var(--ia-text); }
.appt-terminal-icon--cancelled { background: var(--ia-bad); }
.appt-terminal-icon--refunded { background: var(--ia-warn); }
.appt-terminal-title { font-size: 15px; font-weight: 500; }
.appt-terminal-sub { font-size: 13px; color: var(--ia-text-muted); margin-top: 2px; }
.appt-terminal-card .appt-reopen-btn { margin-left: auto; }

.appt-cancel-btn { margin-top: 4px; }

/* LAYOUT-B-CSS v1 */
.appt-b-shell { display: grid; grid-template-columns: 280px 1fr; gap: 20px; align-items: start; }
.appt-b-rail { display: flex; flex-direction: column; gap: 14px; position: sticky; top: 16px; }
.appt-b-main { display: flex; flex-direction: column; gap: 18px; }
@media (max-width: 900px) { .appt-b-shell { grid-template-columns: 1fr; } .appt-b-rail { position: static; } }

/* Time/date hero band — left rail, accent border-left */
.appt-b-when {
  background: var(--ia-surface);
  border: 0.5px solid var(--ia-border);
  border-left: 3px solid var(--ia-tint);
  border-radius: var(--ia-r-md);
  padding: 14px 16px;
}
.appt-b-when-time {
  font-size: 22px; font-weight: 500; letter-spacing: -.01em; line-height: 1.15;
  color: var(--ia-text);
}
.appt-b-when-date { font-size: 12px; color: var(--ia-text-muted); margin-top: 4px; }
.appt-b-when-dur  { font-size: 11px; color: var(--ia-text-muted); margin-top: 6px; opacity: .7; }
.appt-b-when-resource {
  margin-top: 12px; padding-top: 10px;
  border-top: 0.5px solid var(--ia-border);
  font-size: 12px; color: var(--ia-text-muted);
}
.appt-b-when-resource .who { color: var(--ia-text); font-weight: 500; }
.appt-b-when-resource .swatch {
  display: inline-block; width: 8px; height: 8px;
  border-radius: 50%; margin-right: 6px; vertical-align: 1px;
}

/* Vertical status pipeline — overrides the horizontal one when wrapped in .appt-b-rail */
.appt-b-rail .appt-progress-card { padding: 14px 16px; }
.appt-b-rail .appt-progress-bar {
  flex-direction: column;
  align-items: stretch;
  gap: 0;
}
.appt-b-rail .appt-progress-bar::before,
.appt-b-rail .appt-progress-bar::after { display: none; }
.appt-b-rail .appt-progress-step {
  flex-direction: row;
  justify-content: flex-start;
  gap: 12px;
  padding: 8px 0;
  text-align: left;
  position: relative;
}
.appt-b-rail .appt-progress-step:not(:last-child)::after {
  content: ''; position: absolute;
  left: 11.25px; top: calc(50% + 12px); bottom: -8px;
  width: 1.5px; background: var(--ia-border);
  z-index: 0;
}
.appt-b-rail .appt-progress-step.is-done:not(:last-child)::after { background: var(--ia-accent); }
.appt-b-rail .appt-progress-step.is-done + .appt-progress-step.is-current::after,
.appt-b-rail .appt-progress-step.is-done + .appt-progress-step.is-done::after { background: var(--ia-accent); }
.appt-b-rail .appt-progress-dot { flex-shrink: 0; }
.appt-b-rail .appt-progress-label {
  font-size: 13px; line-height: 1.3;
}

/* Action button stack */
.appt-b-actions {
  background: var(--ia-surface);
  border: 0.5px solid var(--ia-border);
  border-radius: var(--ia-r-md);
  padding: 8px;
  display: flex; flex-direction: column; gap: 4px;
}
.appt-b-actions .ia-btn { width: 100%; justify-content: flex-start; padding: 8px 12px; font-size: 13px; }
.appt-b-actions-divider { height: 0.5px; background: var(--ia-border); margin: 4px 4px; }
.appt-b-action-coming-soon {
  font-size: 11px; color: var(--ia-text-muted);
  padding: 0 12px 6px; opacity: .55;
}

/* Rail customer card — slightly tighter than the original */
.appt-b-rail .ia-card { padding: 14px 16px; }
.appt-b-rail .appt-section-label { margin-bottom: 8px; }

/* Time/date inline meta on hero (re-shows at bottom of band) */
.appt-b-meta-grid {
  display: grid; grid-template-columns: auto 1fr; gap: 4px 10px;
  font-size: 12px; color: var(--ia-text-muted);
  margin-top: 10px;
}
.appt-b-meta-grid .lbl { opacity: .65; }

/* Inline capacity-in-work-order grid (3-up) */
.appt-b-wo-grid {
  display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px;
  margin-top: 8px;
}
.appt-b-wo-cell .lbl { font-size: 11px; color: var(--ia-text-muted); margin-bottom: 4px; }
.appt-b-wo-cell .val { font-size: 13px; }

/* Hide the original right-rail cancel button when in B layout — JS still finds it,
   but visually the new rail action handles it. */
.appt-b-shell .appt-cancel-btn-original { display: none !important; }


/* LAYOUT-B-CUST-MODAL-CSS v1 */
.appt-b-cust-modal {
  position: fixed; inset: 0; z-index: 1000;
  display: flex; align-items: center; justify-content: center;
  padding: 20px;
}
.appt-b-cust-modal[hidden] { display: none; }
.appt-b-cust-modal-backdrop {
  position: absolute; inset: 0;
  background: rgba(0,0,0,.55);
  backdrop-filter: blur(4px);
}
.appt-b-cust-modal-card {
  position: relative;
  background: var(--ia-surface);
  border: 0.5px solid var(--ia-border);
  border-radius: var(--ia-r-lg, 12px);
  width: 100%; max-width: 560px;
  max-height: 80vh;
  display: flex; flex-direction: column;
  box-shadow: 0 20px 60px rgba(0,0,0,.4);
}
.appt-b-cust-modal-head {
  display: flex; align-items: center; justify-content: space-between;
  padding: 16px 20px;
  border-bottom: 0.5px solid var(--ia-border);
}
.appt-b-cust-modal-title {
  margin: 0;
  font-size: 15px; font-weight: 500; letter-spacing: -.01em;
}
.appt-b-cust-modal-close {
  background: none; border: none; color: inherit;
  font-size: 22px; line-height: 1; cursor: pointer;
  padding: 4px 8px; border-radius: 4px;
  opacity: .6;
}
.appt-b-cust-modal-close:hover { opacity: 1; background: rgba(255,255,255,.06); }
.appt-b-cust-modal-body {
  padding: 18px 20px;
  overflow-y: auto;
}

/* Capacity collapsible — hide default disclosure triangle */
.appt-b-cap-override summary { list-style: none; }
.appt-b-cap-override summary::-webkit-details-marker { display: none; }
.appt-b-cap-override[open] summary { color: var(--ia-text-muted); }

/* RESCHEDULE-MODAL-CSS v1 */
.resch-modal { position: fixed; inset: 0; z-index: 1000; display: flex; align-items: center; justify-content: center; padding: 20px; }
.resch-modal[hidden] { display: none; }
.resch-modal-backdrop { position: absolute; inset: 0; background: rgba(0,0,0,.55); backdrop-filter: blur(4px); }
.resch-modal-card {
  position: relative;
  background: var(--ia-surface);
  border: 0.5px solid var(--ia-border);
  border-radius: var(--ia-r-lg, 12px);
  width: 100%; max-width: 520px;
  max-height: 86vh;
  display: flex; flex-direction: column;
  box-shadow: 0 20px 60px rgba(0,0,0,.4);
}
.resch-modal-head {
  display: flex; align-items: center; justify-content: space-between;
  padding: 16px 20px;
  border-bottom: 0.5px solid var(--ia-border);
}
.resch-modal-title { margin: 0; font-size: 15px; font-weight: 500; letter-spacing: -.01em; }
.resch-modal-close {
  background: none; border: none; color: inherit;
  font-size: 22px; line-height: 1; cursor: pointer;
  padding: 4px 8px; border-radius: 4px; opacity: .6;
}
.resch-modal-close:hover { opacity: 1; background: rgba(255,255,255,.06); }
.resch-modal-body { padding: 18px 20px; overflow-y: auto; }
.resch-modal-foot {
  display: flex; justify-content: flex-end; gap: 8px;
  padding: 14px 20px;
  border-top: 0.5px solid var(--ia-border);
}

.resch-from {
  background: var(--ia-surface-2, rgba(255,255,255,.03));
  border: 0.5px solid var(--ia-border);
  border-radius: var(--ia-r-md, 8px);
  padding: 12px 14px;
  margin-bottom: 16px;
}
.resch-from-label, .resch-to-label {
  font-size: 11px; text-transform: uppercase; letter-spacing: .07em;
  font-weight: 500; opacity: .5; margin-bottom: 6px;
}
.resch-from-when, .resch-to-when { font-size: 14px; font-weight: 500; }
.resch-from-resource, .resch-to-resource {
  font-size: 12px; opacity: .7; margin-top: 4px;
  display: flex; align-items: center; gap: 6px;
}
.resch-swatch { display: inline-block; width: 8px; height: 8px; border-radius: 50%; }

.resch-to {
  background: color-mix(in srgb, var(--ia-tint) 7%, transparent);
  border: 1px solid color-mix(in srgb, var(--ia-tint) 25%, transparent);
  border-radius: var(--ia-r-md, 8px);
  padding: 12px 14px;
  margin-top: 12px;
}
.resch-to-label { color: var(--ia-link); opacity: 1; }

.resch-field { margin-bottom: 14px; }
.resch-label {
  display: block; font-size: 12px; opacity: .7;
  margin-bottom: 6px;
}
.resch-input {
  width: 100%; padding: 9px 12px;
  background: var(--ia-surface-2, rgba(255,255,255,.03));
  border: 0.5px solid var(--ia-border);
  border-radius: var(--ia-r-md, 6px);
  color: inherit; font-family: inherit; font-size: 13px;
}

.resch-times-head {
  display: flex; align-items: center; justify-content: space-between;
  margin-bottom: 8px;
}
.resch-week-nav { display: flex; align-items: center; gap: 4px; }
.resch-week-btn {
  background: transparent; border: 0.5px solid var(--ia-border);
  color: inherit; cursor: pointer;
  width: 24px; height: 24px; border-radius: 4px;
  font-size: 14px; line-height: 1; padding: 0;
}
.resch-week-btn:hover:not(:disabled) { background: rgba(255,255,255,.04); }
.resch-week-btn:disabled { opacity: .3; cursor: not-allowed; }
.resch-week-label { font-size: 12px; opacity: .7; min-width: 110px; text-align: center; }

.resch-times-list {
  max-height: 240px; overflow-y: auto;
  border: 0.5px solid var(--ia-border);
  border-radius: var(--ia-r-md, 6px);
}
.resch-times-empty { padding: 24px 16px; text-align: center; font-size: 12px; opacity: .5; }
.resch-times-empty.error { color: var(--ia-bad); }
.resch-time-row {
  display: flex; justify-content: space-between; align-items: center;
  padding: 10px 14px;
  border-bottom: 0.5px solid var(--ia-border);
  cursor: pointer;
  font-size: 13px;
  transition: background .1s;
}
.resch-time-row:last-child { border-bottom: none; }
.resch-time-row:hover { background: rgba(255,255,255,.04); }
.resch-time-row.selected {
  background: color-mix(in srgb, var(--ia-tint) 10%, transparent);
  color: var(--ia-link);
  font-weight: 500;
}
.resch-time-date { opacity: .7; }
.resch-time-time { font-variant-numeric: tabular-nums; }

/* CANCEL-RED-DARK v1 — rail Cancel needs visible red on dark surface */
.appt-b-cancel-btn.ia-btn--danger {
  background: color-mix(in srgb, var(--ia-bad) 22%, var(--ia-surface));
  color: var(--ia-bad);
  border: 1px solid var(--ia-bad);
}
.appt-b-cancel-btn.ia-btn--danger:hover {
  background: var(--ia-bad);
  color: var(--ia-text);
}

/* APPT-MOBILE-OVERFLOW-FIX v1 — keep the page from exceeding viewport width.
   The status pipeline's `min-width: max-content` rule in the block below
   makes the bar take its content width. Without these constraints, that
   width propagates up through .appt-progress-card → .appt-b-rail →
   .appt-b-shell → page, causing horizontal scroll. We constrain the chain
   so the bar can scroll horizontally inside its card while the card stays
   inside the rail stays inside the page. */
@media (max-width: 900px) {
  .appt-b-shell, .appt-b-rail, .appt-b-main { max-width: 100%; min-width: 0; }
  .appt-b-rail > * { max-width: 100%; min-width: 0; }
  .appt-b-rail .appt-progress-card {
    max-width: 100%;
    min-width: 0;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
  }
  /* Body block too — services/work order/payment cards shouldn't push width */
  .appt-b-main > * { max-width: 100%; min-width: 0; overflow-x: hidden; }
}

/* APPT-DETAIL-MOBILE v1 — phone polish at ≤700px */
@media (max-width: 700px) {

  /* Tighten the hero band on phones */
  .appt-b-when {
    padding: 12px 14px;
  }
  .appt-b-when-time {
    font-size: 20px;
  }

  /* ── Status pipeline: vertical → horizontal pill chain ── */
  .appt-b-rail .appt-progress-card {
    padding: 10px 12px;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
  }
  .appt-b-rail .appt-progress-bar {
    flex-direction: row !important;
    gap: 6px;
    align-items: center;
    min-width: max-content;
  }
  .appt-b-rail .appt-progress-step {
    flex-direction: row !important;
    padding: 4px 10px !important;
    border-radius: 99px;
    background: var(--ia-surface-2, rgba(255,255,255,.04));
    border: 0.5px solid var(--ia-border);
    flex-shrink: 0;
    gap: 6px;
  }
  .appt-b-rail .appt-progress-step::after {
    display: none !important;  /* no connecting line in horizontal mode */
  }
  .appt-b-rail .appt-progress-step.is-done {
    background: var(--ia-accent-soft);
    border-color: color-mix(in srgb, var(--ia-tint) 30%, transparent);
    color: var(--ia-link);
  }
  .appt-b-rail .appt-progress-step.is-current {
    background: var(--ia-accent);
    border-color: var(--ia-accent);
    color: var(--ia-accent-text);
    font-weight: 600;
  }
  .appt-b-rail .appt-progress-dot {
    width: 12px; height: 12px;
  }
  .appt-b-rail .appt-progress-label {
    font-size: 12px;
    white-space: nowrap;
  }

  /* ── Action stack: vertical → 2-col grid ── */
  .appt-b-actions {
    display: grid !important;
    grid-template-columns: 1fr 1fr;
    gap: 6px;
    padding: 6px;
  }
  .appt-b-actions .ia-btn {
    width: 100%;
    justify-content: center !important;
    padding: 10px 8px !important;
    font-size: 13px;
  }
  /* The "Reschedule shipping tomorrow" hint is no longer present, but keep
     the rule defensive for any future inline hint row. */
  .appt-b-action-coming-soon { display: none; }
  /* Divider spans full row */
  .appt-b-actions-divider { grid-column: 1 / -1; }
  /* Cancel button spans full row */
  .appt-b-cancel-btn { grid-column: 1 / -1; }

  /* ── Reschedule modal → bottom sheet ── */
  .resch-modal {
    align-items: flex-end !important;
    padding: 0 !important;
  }
  .resch-modal-card {
    max-width: 100% !important;
    width: 100%;
    border-top-left-radius: 18px;
    border-top-right-radius: 18px;
    border-bottom-left-radius: 0;
    border-bottom-right-radius: 0;
    max-height: 88vh;
    padding-bottom: env(safe-area-inset-bottom, 0);
    animation: appt-sheet-up 280ms cubic-bezier(.2, .8, .2, 1);
  }
  /* Drag handle */
  .resch-modal-card::before {
    content: '';
    display: block;
    width: 36px;
    height: 4px;
    background: var(--ia-text-dim, rgba(255,255,255,.18));
    border-radius: 2px;
    margin: 10px auto 0;
  }
  .resch-modal-head { padding-top: 10px; }
  .resch-modal-foot {
    flex-wrap: wrap;
    gap: 6px;
  }
  .resch-modal-foot .ia-btn { flex: 1; min-width: 0; }

  /* ── Booking-notes modal → bottom sheet ── */
  .appt-b-cust-modal {
    align-items: flex-end !important;
    padding: 0 !important;
  }
  .appt-b-cust-modal-card {
    max-width: 100% !important;
    width: 100%;
    border-top-left-radius: 18px;
    border-top-right-radius: 18px;
    border-bottom-left-radius: 0;
    border-bottom-right-radius: 0;
    max-height: 88vh;
    padding-bottom: env(safe-area-inset-bottom, 0);
    animation: appt-sheet-up 280ms cubic-bezier(.2, .8, .2, 1);
  }
  .appt-b-cust-modal-card::before {
    content: '';
    display: block;
    width: 36px;
    height: 4px;
    background: var(--ia-text-dim, rgba(255,255,255,.18));
    border-radius: 2px;
    margin: 10px auto 0;
  }
  .appt-b-cust-modal-head { padding-top: 10px; }
}

/* APPT-MOBILE-FIX v1 — duplicate back button + FAB padding */
@media (max-width: 700px) {
  /* The mobile top-bar already shows "‹ Schedule"; hide the page-head Back. */
  .ia-page-actions .ia-btn--ghost { display: none; }
  /* So .ia-page-actions doesn't render as an empty box, hide it when empty. */
  .ia-page-actions:empty { display: none; }
}
@media (max-width: 1023px) {
  /* Push content above the FAB so the last card isn't covered. */
  .ia-content { padding-bottom: calc(160px + env(safe-area-inset-bottom, 0px)) !important; }
}

@keyframes appt-sheet-up {
  from { transform: translateY(100%); }
  to   { transform: translateY(0); }
}
</style>

@section('mobile-back', 'Schedule|' . route('tenant.calendar.index'))
@section('mobile-fab', 'walk-in')

@push('styles')
  @foreach (['dashboard-simple', 'dashboard-studio', 'rentals-studio', 'appointments-studio'] as $apCss)
    <link rel="stylesheet" href="{{ asset('css/tenant/'.$apCss.'.css') }}?v={{ filemtime(public_path('css/tenant/'.$apCss.'.css')) }}">
  @endforeach
@endpush
@section('content')
<div class="sd rf ap ap-b">

{{-- time-slot shops book a time, not a repair: drop-off
     only sections (capacity slots, promised date, print tag) hide, and the page
     is an "Appointment", not a "Work order". --}}
@php $apptIsTimeSlots = (tenant()->booking_mode ?? 'drop_off') === 'time_slots'; @endphp
<script>document.documentElement.dataset.apptTimeslots = @json($apptIsTimeSlots ? '1' : '0');</script>
{{-- MARKER-APPT-STUDIO: Studio header. Status, the next step and the
     print / reschedule actions live here on desktop; the phone keeps its own
     summary and three-button bar below. --}}
@include('tenant.appointments._studio_head', ['apStepSel' => '.appt-progress-step', 'apReopenSel' => '.appt-reopen-btn', 'apHeadClass' => 'appt-head'])

{{-- a bent rule says so on the record it produced. --}}
@if($appointment->isOverride())
  <div class="ap-ban ap-ban--warn ap-ban--text">
    <b>{{ $appointment->overrideLabel() }}.</b>
    @if($appointment->override_reason)
      <span style="color:var(--ia-text-muted)">{{ $appointment->override_reason }}</span>
    @endif
    <span style="color:var(--ia-text-dim)">This job still counts toward the day's total.</span>
  </div>
@endif

@php
  // Banner state — drives the top-of-page status banner.
  // Three cases: open draft sale (amber, take payment), paid (green),
  // overage (amber warning, refund customer). Anything else = no banner.
  $bannerPendingLink = $appointment->pendingPaymentLinkSale();
  $bannerSale     = $appointment->openRegisterSale();
  $bannerBalance  = max(0, (int)$appointment->total_cents - (int)$appointment->paid_cents);
  $bannerOverage  = max(0, (int)$appointment->paid_cents - (int)$appointment->total_cents);
  $bannerPaidFull = ($appointment->payment_status === 'paid');
@endphp

{{-- above the payment banners: a note written
     about this person is context for everything below it, including whether
     to take the money yet. Also sets $noteCustomer so the pad button
     pre-attaches them. --}}
@php $noteCustomer = $appointment->customer ?? null; @endphp
@include('tenant._notes-banner', ['bannerCustomer' => $noteCustomer])

@if($bannerPendingLink)
  {{-- a payment link is out and awaiting the customer. --}}
  <div class="ap-ban ap-ban--info">
    
    <div style="flex:1">
      <div style="font-weight:500;font-size:13px;color:var(--ia-text)">Payment link sent — awaiting customer · {{ format_money($bannerPendingLink->total_cents) }}</div>
      <div style="font-size:12px;color:var(--ia-text-muted);margin-top:2px">
        Sale {{ $bannerPendingLink->sale_number ?? 'pending' }} · the customer can pay on their own time; this updates automatically when they do.
      </div>
    </div>
    <a href="{{ route('tenant.register.index', []) }}?status={{ $bannerPendingLink->id }}"
       class="ia-btn ia-btn--ghost ia-btn--sm">View status →</a>
  </div>
@elseif($bannerSale)
  <div class="ap-ban ap-ban--due">
    
    <div style="flex:1">
      <div style="font-weight:500;font-size:13px;color:var(--ia-text)">Ready for checkout — {{ format_money($bannerBalance) }}</div>
      <div style="font-size:12px;color:var(--ia-text-muted);margin-top:2px">
        Sale {{ $bannerSale->sale_number }} parked in the register for {{ $appointment->customerName() }}.
      </div>
    </div>
    <a href="{{ route('tenant.register.index', []) }}?resume={{ $bannerSale->id }}&{{ http_build_query(['return_to' => parse_url(route('tenant.appointments.show', $appointment->id), PHP_URL_PATH), 'return_label' => 'Back to ' . $appointment->ra_number]) }}"
       class="ia-btn ia-btn--primary ia-btn--sm">Open in register →</a>
  </div>
@elseif($bannerPaidFull)
  <div class="appt-banner-paidfull ap-ban ap-ban--ok">
    
    <div style="flex:1">
      <div style="font-weight:500;font-size:13px;color:var(--ia-text)">Paid in full — {{ format_money($appointment->paid_cents) }}</div>
      <div style="font-size:12px;color:var(--ia-text-muted);margin-top:2px">
        @if($appointment->payments()->count() === 1 && $appointment->payments()->first()->kind === 'deposit')
          Customer prepaid before service. No checkout needed.
        @else
          {{ $appointment->payments()->count() }} {{ $appointment->payments()->count() === 1 ? 'payment' : 'payments' }} on file.
        @endif
      </div>
    </div>
  </div>
@elseif($bannerOverage > 0)
  <div class="ap-ban ap-ban--warn">
    
    <div style="flex:1">
      <div style="font-weight:500;font-size:13px;color:var(--ia-text)">Customer owed {{ format_money($bannerOverage) }}</div>
      <div style="font-size:12px;color:var(--ia-text-muted);margin-top:2px">
        Customer paid more than the final total.
      </div>
    </div>
    <button type="button" class="ia-btn ia-btn--primary ia-btn--sm" onclick="woRefundOpen()">Refund</button>
  </div>
@endif


{{-- the phone view: what you need first, on one screen.
     Time, staff, customer with Call · Text · Email, services, total and paid.
     Everything else below becomes a row you tap open. Desktop is unchanged. --}}
@php
  $amDur = (int) ($appointment->total_duration_minutes ?? 0);
  $amStart = null; $amEnd = null;
  try {
    if ($appointment->appointment_time) {
      $amStart = \Carbon\Carbon::parse($appointment->appointment_date->toDateString() . ' ' . $appointment->appointment_time);
      $amEnd = $amDur > 0 ? $amStart->copy()->addMinutes($amDur) : null;
    }
  } catch (\Throwable $e) { $amStart = null; $amEnd = null; }
  $amDurLabel = $amDur >= 60
    ? intdiv($amDur, 60) . ' h' . ($amDur % 60 ? ' ' . ($amDur % 60) . ' min' : '')
    : ($amDur > 0 ? $amDur . ' min' : '');
  $amRes   = ($availableResources ?? collect())->firstWhere('id', $appointment->resource_id);
  $amPhone = preg_replace('/[^0-9+]/', '', (string) $appointment->customer_phone);
  $amEmail = (string) $appointment->customer_email;
  $amTotal = (int) $appointment->total_cents;
  $amPaid  = (int) $appointment->paid_cents;
  // the status as a chip, and the next step as a button.
  $amStatus   = (string) $appointment->status;
  $amSteps    = \App\Support\AppointmentStatus::pipeline();
  $amTerminal = \App\Support\AppointmentStatus::isTerminal($amStatus);
  $amIdx      = array_search($amStatus, $amSteps, true);
  $amNext     = ($amIdx !== false && isset($amSteps[$amIdx + 1])) ? $amSteps[$amIdx + 1] : null;
  $amLabel    = fn ($st) => ($statusLabels ?? [])[$st] ?? ucwords(str_replace('_', ' ', (string) $st));
  $amVerb     = ['confirmed' => 'Confirm', 'in_progress' => 'Start', 'completed' => 'Complete'];
  // only the moves the server allows from here, so a
  // choice always sticks; cancelling keeps its own button and confirm.
  $amAllowed   = \App\Support\AppointmentStatus::TRANSITIONS[$amStatus] ?? [];
  $amCanCancel = ! $amTerminal && in_array('cancelled', $amAllowed, true);
  if ($amNext && ! in_array($amNext, $amAllowed, true)) { $amNext = null; }
  $amSheetSteps = array_values(array_filter($amSteps, fn ($st) => $st === $amStatus || in_array($st, $amAllowed, true)));
  $amPaidLabel = $amTotal > 0 && $amPaid >= $amTotal ? format_money($amPaid) . ' paid'
      : ($amPaid > 0 ? format_money(max(0, $amTotal - $amPaid)) . ' due' : ($amTotal > 0 ? format_money($amTotal) . ' due' : ''));
@endphp
<div class="appt-m-summary" data-am-paid="{{ $amPaidLabel }}">
  <div class="appt-m-top">
    <div class="appt-m-when">
      @if($amStart)
        {{ $amStart->format('g:i A') }}@if($amEnd) – {{ $amEnd->format('g:i A') }}@endif
      @else
        No time set
      @endif
    </div>
    <button type="button" class="appt-m-chip s-{{ $amStatus }}" id="amChip" {{ $amTerminal ? 'disabled' : '' }}>
      <i></i>{{ $amLabel($amStatus) }}
      @unless($amTerminal)
        <span aria-hidden="true">▾</span>
      @endunless
    </button>
  </div>
  <div class="appt-m-sub">
    {{ $appointment->appointment_date->format('l, M j, Y') }}@if($amDurLabel) · {{ $amDurLabel }}@endif
  </div>
  @if($amRes)
    <div class="appt-m-res"><i style="background: {{ $amRes->color_hex ?? '#888' }}"></i>{{ $amRes->name }}</div>
  @endif

  <div class="appt-m-hr"></div>
  <div class="appt-m-cust">
    <b>{{ $appointment->customerName() }}</b>
    @if($appointment->customer_id)
      <a href="{{ route('tenant.customers.show', $appointment->customer_id) }}">Profile ›</a>
    @endif
  </div>
  <div class="appt-m-tiles">
    <a href="{{ $amPhone ? 'tel:' . $amPhone : '#' }}" class="appt-m-tile {{ $amPhone ? '' : 'is-disabled' }}">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
      <span>Call</span>
    </a>
    @if($amMsg = \App\Support\MessageTarget::forAppointment($appointment))
    <button type="button" class="appt-m-tile {{ ($amMsg['phone'] ?? null) && ($amMsg['sms'] ?? false) ? '' : 'is-disabled' }}" data-ia-message="{{ \App\Support\MessageTarget::attr($amMsg, 'sms') }}">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
      <span>Text</span>
    </button>
    <button type="button" class="appt-m-tile {{ ($amMsg['email'] ?? null) ? '' : 'is-disabled' }}" data-ia-message="{{ \App\Support\MessageTarget::attr($amMsg, 'email') }}">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
      <span>Email</span>
    </button>
    @else
    <a href="{{ $amPhone ? 'sms:' . $amPhone : '#' }}" class="appt-m-tile {{ $amPhone ? '' : 'is-disabled' }}">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
      <span>Text</span>
    </a>
    <a href="{{ $amEmail ? 'mailto:' . $amEmail : '#' }}" class="appt-m-tile {{ $amEmail ? '' : 'is-disabled' }}">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
      <span>Email</span>
    </a>
    @endif
  </div>

  @if($appointment->items->isNotEmpty() || $appointment->addons->isNotEmpty())
    <div class="appt-m-hr"></div>
    @foreach($appointment->items as $amItem)
      @php $amMin = (int) ($amItem->duration_minutes_override ?? $amItem->duration_minutes_snapshot ?? 0); @endphp
      <div class="appt-m-svc">
        <span>{{ $amItem->item_name_snapshot }}@if($amMin)<small>{{ $amMin >= 60 ? intdiv($amMin, 60) . ' h' . ($amMin % 60 ? ' ' . ($amMin % 60) . ' min' : '') : $amMin . ' min' }}</small>@endif</span>
        <span>{{ format_money((int) ($amItem->price_cents_override ?? $amItem->price_cents)) }}</span>
      </div>
    @endforeach
    @foreach($appointment->addons as $amAddon)
      @php $amMin = (int) ($amAddon->duration_minutes_override ?? $amAddon->duration_minutes_snapshot ?? 0); @endphp
      <div class="appt-m-svc is-addon">
        <span>+ {{ $amAddon->addon_name_snapshot }}@if($amMin)<small>{{ $amMin }} min</small>@endif</span>
        <span>{{ format_money((int) ($amAddon->price_cents_override ?? $amAddon->price_cents)) }}</span>
      </div>
    @endforeach
  @endif

  <div class="appt-m-hr"></div>
  <div class="appt-m-tot"><span>Total with tax</span><b>{{ format_money($amTotal) }}</b></div>
  <div class="appt-m-paid">
    @if($amTotal > 0 && $amPaid >= $amTotal)
      <span class="appt-m-pill is-ok">Paid in full</span>
    @elseif($amPaid > 0)
      <span class="appt-m-pill">Paid {{ format_money($amPaid) }} · {{ format_money(max(0, $amTotal - $amPaid)) }} due</span>
    @elseif($amTotal > 0)
      <span class="appt-m-pill">{{ format_money($amTotal) }} due</span>
    @endif
  </div>
  <div class="appt-m-ref">{{ $apptIsTimeSlots ? 'Appointment' : 'Work order' }} {{ $appointment->ra_number }}</div>
</div>

{{-- the same three buttons every time: next step,
     Reschedule, Cancel. One that doesn't apply is greyed out, not removed. --}}
<div class="appt-m-actions">
  @if($amNext)
    <button type="button" class="ia-btn ia-btn--primary" data-am-status="{{ $amNext }}">{{ $amVerb[$amNext] ?? 'Mark ' . $amLabel($amNext) }}</button>
  @else
    <button type="button" class="ia-btn ia-btn--secondary" disabled>✓ {{ $amLabel($amStatus) }}</button>
  @endif
  <button type="button" class="ia-btn ia-btn--secondary" data-am-proxy=".appt-b-reschedule-btn" {{ $amTerminal ? 'disabled' : '' }}>Reschedule</button>
  <button type="button" class="ia-btn ia-btn--secondary appt-m-cancel-btn" data-am-proxy=".appt-b-cancel-btn" {{ $amCanCancel ? '' : 'disabled' }}>Cancel</button>
</div>
@unless($amTerminal)
  <div class="appt-m-sheet" id="amSheet" hidden>
    <div class="appt-m-sheet-card">
      <div class="appt-m-grab"></div>
      <div class="appt-m-sheet-h">Status</div>
      @unless(in_array($amStatus, $amSheetSteps, true))
        <button type="button" class="appt-m-opt is-on" disabled>{{ $amLabel($amStatus) }}</button>
      @endunless
      @foreach($amSheetSteps as $amSt)
        <button type="button" class="appt-m-opt {{ $amSt === $amStatus ? 'is-on' : '' }}" data-am-status="{{ $amSt }}" {{ $amSt === $amStatus ? 'disabled' : '' }}>{{ $amLabel($amSt) }}</button>
      @endforeach
      <div class="appt-m-sheet-note">Go back a step or jump ahead. To cancel, use the Cancel button.</div>
    </div>
  </div>
@endunless

<style>
/* phone summary and rows. Scoped to .appt-m-* and a
   phone breakpoint; the contact tiles copy the customer page's .cmd-tile look. */
.appt-m-summary, .appt-m-actions, .appt-m-cancel { display: none; }
@media (max-width: 900px) {
  .appt-head, .appt-banner-paidfull,
  .appt-b-rail > .appt-b-when, .appt-b-cust-card { display: none !important; }
  .appt-m-actions { display: grid; }
  .appt-m-cancel { display: block; }
  .appt-m-summary { display: block; background: var(--ia-surface); border: 0.5px solid var(--ia-border);
    border-radius: 14px; padding: 16px; margin-bottom: 14px; }
  .appt-m-when { font-size: 24px; font-weight: 700; letter-spacing: -.01em; line-height: 1.15; }
  .appt-m-sub { font-size: 13px; color: var(--ia-text-dim); margin-top: 3px; }
  .appt-m-res { display: flex; align-items: center; gap: 7px; font-size: 13px; color: var(--ia-text-muted); margin-top: 8px; }
  .appt-m-res i { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
  .appt-m-hr { height: 0.5px; background: var(--ia-border); margin: 14px 0; }
  .appt-m-cust { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; }
  .appt-m-cust b { font-size: 17px; font-weight: 600; }
  .appt-m-cust a { font-size: 12.5px; color: var(--ia-link); text-decoration: none; }
  .appt-m-tiles { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px; margin-top: 12px; }
  .appt-m-tile { display: flex; flex-direction: column; align-items: center; gap: 4px; background: var(--ia-surface);
    border: 0.5px solid var(--ia-border); border-radius: 10px; padding: 12px 6px; color: var(--ia-text);
    text-decoration: none; -webkit-tap-highlight-color: transparent; }
  .appt-m-tile svg { color: var(--ia-link); }
  .appt-m-tile span { font-size: 11px; color: var(--ia-text-muted); font-weight: 500; }
  .appt-m-tile.is-disabled { opacity: .35; pointer-events: none; }
  .appt-m-svc { display: flex; justify-content: space-between; gap: 10px; font-size: 14px; padding: 4px 0; }
  .appt-m-svc small { color: var(--ia-text-dim); font-size: 12.5px; margin-left: 6px; }
  .appt-m-svc.is-addon span:first-child { color: var(--ia-text-muted); }
  .appt-m-tot { display: flex; justify-content: space-between; align-items: center; }
  .appt-m-tot span { color: var(--ia-text-dim); font-size: 13px; }
  .appt-m-tot b { font-size: 18px; }
  .appt-m-paid { display: flex; justify-content: flex-end; margin-top: 6px; }
  .appt-m-pill { display: inline-flex; align-items: center; padding: 4px 10px; border-radius: 99px; font-size: 11px;
    font-weight: 500; background: var(--ia-surface-2); color: var(--ia-text-muted); border: 0.5px solid var(--ia-border); }
  .appt-m-pill.is-ok { background: color-mix(in srgb, var(--ia-tint) 10%, transparent); color: var(--ia-link); border-color: color-mix(in srgb, var(--ia-tint) 25%, transparent); }
  .appt-m-ref { font-size: 11.5px; color: var(--ia-text-dim); margin-top: 12px; }

  /* status lives in the chip; the pill row is hidden
     (kept in the page, since the chip and the sheet drive it). */
  .appt-progress-card { display: none !important; }
  .appt-m-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; }
  /* MARKER-SCHEDULE-STATUS: the status colours every Schedule screen uses */
  .appt-m-chip { --st: var(--ia-st-pending); flex: none; display: inline-flex; align-items: center; gap: 6px; padding: 6px 11px; border-radius: 99px;
    font: 600 12.5px var(--ia-font); cursor: pointer; background: color-mix(in srgb, var(--st) 14%, transparent); color: var(--st);
    border: 0.5px solid color-mix(in srgb, var(--st) 35%, transparent); }
  .appt-m-chip i { width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
  .appt-m-chip span { opacity: .7; font-size: 10px; }
  .appt-m-chip.s-confirmed { --st: var(--ia-st-confirmed); }
  .appt-m-chip.s-in_progress { --st: var(--ia-st-progress); }
  .appt-m-chip.s-completed, .appt-m-chip.s-closed, .appt-m-chip.s-shipped { --st: var(--ia-st-completed); }
  .appt-m-chip.s-cancelled, .appt-m-chip.s-refunded, .appt-m-chip.s-no_show { --st: var(--ia-st-cancelled); }
  .appt-m-chip:disabled { cursor: default; }

  .appt-m-actions { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 8px; margin: 0 0 8px; }
  .appt-m-actions .ia-btn { padding: 11px 6px; font-size: 13px; }
  .appt-m-actions .ia-btn:disabled { opacity: .4; cursor: default; }
  .appt-m-cancel-btn:not(:disabled) { color: var(--ia-bad) !important; border-color: color-mix(in srgb, var(--ia-bad) 45%, transparent) !important; }
  .appt-m-opt:disabled { cursor: default; }
  .appt-m-actions .ia-btn { width: 100%; justify-content: center; }
  /* the rail's own buttons stay in the page for the actions above to drive;
     only Send confirmation (with its Text / Email choices) shows */
  .appt-b-actions { display: block !important; background: transparent !important; border: 0 !important;
    padding: 0 !important; box-shadow: none !important; margin: 0 !important; }
  .appt-b-actions > .ia-btn, .appt-b-actions-divider { display: none !important; }
  .appt-m-cancel { display: block; margin: 18px auto 6px; background: none; border: 0; color: var(--ia-bad);
    font-size: 13.5px; font-weight: 500; cursor: pointer; }

  .appt-m-sheet { position: fixed; inset: 0; z-index: 1000; background: rgba(0,0,0,.55); display: flex; align-items: flex-end; }
  .appt-m-sheet[hidden] { display: none; }
  .appt-m-sheet-card { width: 100%; background: var(--ia-surface); border-radius: 18px 18px 0 0;
    border-top: 0.5px solid var(--ia-border); padding: 10px 18px calc(24px + env(safe-area-inset-bottom, 0px)); }
  .appt-m-grab { width: 38px; height: 4px; border-radius: 2px; background: rgba(255,255,255,.2); margin: 0 auto 10px; }
  .appt-m-sheet-h { font-size: 15px; font-weight: 600; margin: 4px 0 10px; }
  .appt-m-opt { display: block; width: 100%; text-align: left; background: none; border: 0; color: var(--ia-text);
    padding: 13px 12px; border-radius: 10px; font-size: 15px; cursor: pointer; }
  .appt-m-opt.is-on { background: rgba(255,255,255,.07); font-weight: 600; }
  .appt-m-opt.is-on::after { content: '✓'; float: right; color: var(--ia-link); }
  .appt-m-sheet-note { font-size: 12px; color: var(--ia-text-dim); margin-top: 10px; }

  /* one list, as in the mockup: sentence-case titles,
     the answer on the right, each card's own buttons inside when opened. */
  .appt-m-rows { border: 0.5px solid var(--ia-border); border-radius: 14px; overflow: hidden;
    background: var(--ia-surface); margin: 12px 0 0; }
  .appt-m-rows > .appt-row { border: 0 !important; border-top: 0.5px solid var(--ia-border) !important; border-radius: 0 !important;
    margin: 0 !important; padding: 0 !important; box-shadow: none !important; background: transparent !important; }
  .appt-m-rows > .appt-row:first-child { border-top: 0 !important; }
  .appt-row-h { display: flex; align-items: center; gap: 10px; padding: 14px 16px; cursor: pointer; -webkit-tap-highlight-color: transparent; }
  .appt-row-t { font-size: 15px; font-weight: 600; color: var(--ia-text); }
  .appt-row-v { margin-left: auto; font-size: 13.5px; color: var(--ia-text-dim); text-align: right; }
  .appt-row-c { color: var(--ia-text-dim); transition: transform .15s; font-size: 15px; }
  .appt-row.open .appt-row-c { transform: rotate(90deg); }
  .appt-row > .appt-row-b { display: none; padding: 0 16px 16px; }
  .appt-row.open > .appt-row-b { display: block; }
}
</style>
<script>
// the phone layout: status chip and sheet, the next-step
// and Reschedule buttons, and every card as a row in one list.
document.addEventListener('DOMContentLoaded', function () {
  var q = function (s, r) { return (r || document).querySelector(s); };

  // Buttons that drive the page's own controls.
  document.querySelectorAll('[data-am-proxy]').forEach(function (b) {
    b.addEventListener('click', function () { var t = q(b.dataset.amProxy); if (t) { t.click(); } });
  });
  // straight to the server, not through the hidden
  // pill row (whose index logic misread legacy statuses, so picks didn't stick).
  var sheet = q('#amSheet');
  var amUrl = @json(route('tenant.appointments.update', $appointment->id));
  var amCsrf = (q('meta[name="csrf-token"]') || {}).content;
  document.querySelectorAll('[data-am-status]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (sheet) { sheet.hidden = true; }
      var fd = new FormData();
      fd.append('_token', amCsrf); fd.append('_method', 'PATCH');
      fd.append('op', 'status'); fd.append('status', b.dataset.amStatus);
      b.disabled = true;
      fetch(amUrl, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
        .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, body: j }; }); })
        .then(function (res) {
          if (res.ok && res.body && res.body.ok) {
            if (window.IntakeToast) { IntakeToast.success(b.textContent.trim()); }
            setTimeout(function () { window.location.reload(); }, 500);
          } else {
            b.disabled = false;
            if (window.IntakeToast) { IntakeToast.error((res.body && res.body.message) || 'Could not update the status.'); }
          }
        })
        .catch(function () { b.disabled = false; if (window.IntakeToast) { IntakeToast.error('Network error.'); } });
    });
  });
  var chip = q('#amChip');
  if (chip && sheet) {
    chip.addEventListener('click', function () { sheet.hidden = false; });
    sheet.addEventListener('click', function (e) { if (e.target === sheet) { sheet.hidden = true; } });
  }

  if (!window.matchMedia('(max-width: 900px)').matches) { return; }

  // One list, in this order, each card with a plain title and a short answer.
  var count = function (sel, root) { return root ? root.querySelectorAll(sel).length : 0; };
  var none = function (n) { return n ? String(n) : 'None'; };
  var summary = q('.appt-m-summary');
  var find = {
    services: function () { var t = q('#line-items-table'); return t && t.closest('.ia-card'); },
    resource: function () { return q('[data-appt-resource-card]'); },
    details:  function () { return q('#work-order-card'); },
    products: function () { var t = q('#parts-table'); return t && t.closest('.ia-card'); },
    so:       function () { return q('#so-parts-card'); },
    charges:  function () {
      var hit = null;
      document.querySelectorAll('.appt-b-main > .ia-card').forEach(function (c) {
        if (!hit && /additional charges/i.test(c.textContent.slice(0, 200))) { hit = c; }
      });
      return hit;
    },
    payment:  function () {
      var hit = null;
      document.querySelectorAll('.appt-b-shell .ia-card').forEach(function (c) {
        var l = c.querySelector('.appt-section-label');
        if (!hit && l && l.textContent.trim() === 'Payment') { hit = c; }
      });
      return hit;
    },
    notes:    function () { var n = q('#notes-list'); return n && n.closest('.ia-card'); },
  };
  var rows = [
    ['services', 'Services',  function () { return 'Edit'; }],
    ['resource', 'Resource',  function (c) { var w = c.querySelector('.sidebar-stat-value'); return w ? w.textContent.trim() : ''; }],
    ['details',  document.documentElement.dataset.apptTimeslots === '1' ? 'Details' : 'Work order details', function () { return ''; }],
    ['products', 'Products',  function (c) { return none(count('tr.part-row', c)); }],
    ['so',       'Special orders', function (c) { return none(count('tbody tr', c)); }],
    ['charges',  'Extra charges',  function (c) { return none(count('.appt-charge-row', c)); }],
    ['payment',  'Payment',   function () { return summary ? summary.dataset.amPaid || '' : ''; }],
    ['notes',    'Notes',     function (c) { return String(count('.ia-note', c)); }],
  ];

  var list = document.createElement('div');
  list.className = 'appt-m-rows';
  rows.forEach(function (r) {
    var card = find[r[0]]();
    if (!card || getComputedStyle(card).display === 'none') { return; }
    var value = r[2](card);
    var body = document.createElement('div');
    body.className = 'appt-row-b';
    while (card.firstChild) { body.appendChild(card.firstChild); }
    var head = document.createElement('div');
    head.className = 'appt-row-h';
    head.innerHTML = '<span class="appt-row-t"></span><span class="appt-row-v"></span><span class="appt-row-c">›</span>';
    head.children[0].textContent = r[1];
    head.children[1].textContent = value;
    head.addEventListener('click', function () { card.classList.toggle('open'); });
    card.appendChild(head);
    card.appendChild(body);
    card.classList.add('appt-row');
    list.appendChild(card);
  });

  var after = q('.appt-b-actions') || q('.appt-b-rail');
  if (after && list.children.length) { after.parentNode.insertBefore(list, after.nextSibling); }
  var cancel = q('.appt-m-cancel');
  if (cancel && list.parentNode) { list.parentNode.insertBefore(cancel, list.nextSibling); }
});
</script>

@php
  // Status progress bar — terminal states (cancelled/refunded) replace the bar with a card.
  $isTerminal = \App\Support\AppointmentStatus::isTerminal($appointment->status);
  $pipelineSteps = \App\Support\AppointmentStatus::pipeline();
  // TODO: per-tenant extensions for 'shipped' and 'closed' once Workflow settings ship.
  $currentIndex = array_search($appointment->status, $pipelineSteps);
  // legacy "done" statuses (shipped, closed) aren't in
  // the pipeline; they were drawn as Pending, and a click then misfired.
  if ($currentIndex === false) {
      $doneAt = array_search('completed', $pipelineSteps);
      $currentIndex = (\App\Support\AppointmentStatus::isDone($appointment->status) && $doneAt !== false) ? $doneAt : 0;
  }
@endphp

{{-- LAYOUT-B-PIPELINE-RELOCATED v1: original full-width status pipeline removed.
     The rail (above) renders the same markup with the same JS hooks. --}}

<div class="appt-b-shell">

  {{-- LAYOUT-B-RAIL v1 — left rail: time/date, status, actions, customer --}}
  <aside class="appt-b-rail">
    {{-- Customer card --}}
    <div class="ia-card ia-card--tight appt-b-cust-card ap-cust">
      <div class="appt-section-label">Customer</div>
      <div style="font-weight:500;margin-bottom:4px">
        {{ $appointment->customerName() }}
        {{-- business context where the job is done --}}
        @if($appointment->customer && $appointment->customer->isBusiness())
          <span class="biz-pill">Business</span>
        @endif
      </div>
      @if($appointment->customer && $appointment->customer->isBusiness())
        @php $bizPrimary = $appointment->customer->primaryContact; @endphp
        @if($bizPrimary)
          <div style="font-size:13px;opacity:.75;margin-bottom:2px">
            {{ $bizPrimary->name }}@if($bizPrimary->role) · {{ $bizPrimary->role }}@endif
            @if($bizPrimary->phone) · {{ $bizPrimary->phone }}@endif
          </div>
        @endif
        <div style="font-size:12.5px;opacity:.6;margin-bottom:6px">
          {{ $appointment->customer->termsLabel() }}
          @if($appointment->customer->tax_exempt)
            · Tax exempt
              @if($appointment->customer->tax_exempt_certificate) (cert {{ $appointment->customer->tax_exempt_certificate }})@endif
          @endif
          @if($appointment->customer->po_required) · <span style="color:var(--ia-warn)">PO required</span>@endif
        </div>
      @endif
      <div style="font-size:13px;opacity:.6;margin-bottom:2px">
        {{ $appointment->customer_email }}
      </div>
      @if($appointment->customer_phone)
        <div style="font-size:13px;opacity:.6;margin-bottom:10px">
          {{ $appointment->customer_phone }}
        </div>
      @else
        <div style="margin-bottom:10px"></div>
      @endif
      {{-- MARKER-APPT-STUDIO: one-tap contact, as on the phone view --}}
      @php
        $apPhone = preg_replace('/[^0-9+]/', '', (string) $appointment->customer_phone);
        $apEmail = (string) $appointment->customer_email;
        $apVisits = $appointment->customer_id
          ? \App\Models\Tenant\TenantAppointment::where('tenant_id', tenant()->id)->where('customer_id', $appointment->customer_id)->where('id', '!=', $appointment->id)->count()
          : 0;
      @endphp
      <div class="ap-contact">
        <a href="{{ $apPhone ? 'tel:' . $apPhone : '#' }}" class="ia-btn ia-btn--secondary ia-btn--sm {{ $apPhone ? '' : 'is-off' }}">Call</a>
        {{-- MARKER-MESSAGE-COMPOSER: Text and Email go through the inbox when the shop has it --}}
        @if($apMsg = \App\Support\MessageTarget::forAppointment($appointment))
          <button type="button" class="ia-btn ia-btn--secondary ia-btn--sm {{ ($apMsg['phone'] ?? null) && ($apMsg['sms'] ?? false) ? '' : 'is-off' }}" data-ia-message="{{ \App\Support\MessageTarget::attr($apMsg, 'sms') }}">Text</button>
          <button type="button" class="ia-btn ia-btn--secondary ia-btn--sm {{ ($apMsg['email'] ?? null) ? '' : 'is-off' }}" data-ia-message="{{ \App\Support\MessageTarget::attr($apMsg, 'email') }}">Email</button>
        @else
        <a href="{{ $apPhone ? 'sms:' . $apPhone : '#' }}" class="ia-btn ia-btn--secondary ia-btn--sm {{ $apPhone ? '' : 'is-off' }}">Text</a>
        <a href="{{ $apEmail ? 'mailto:' . $apEmail : '#' }}" class="ia-btn ia-btn--secondary ia-btn--sm {{ $apEmail ? '' : 'is-off' }}">Email</a>
        @endif
      </div>
      @if($appointment->customer_id)
        <div class="ap-visits">{{ $apVisits > 0 ? $apVisits . ' ' . Str::plural('visit', $apVisits) . ' before this' : 'First visit' }}</div>
      @endif
      @if($appointment->customer_id)
        <a href="{{ route('tenant.customers.show', $appointment->customer_id) }}"
           class="ia-btn ia-btn--secondary ia-btn--sm" style="width:100%;justify-content:center">
          View customer profile →
        </a>
        @if($appointment->responses->isNotEmpty())
          <button type="button"
                  class="ia-btn ia-btn--secondary ia-btn--sm appt-b-cust-details-btn"
                  style="width:100%;justify-content:center;margin-top:6px">
            View booking notes →
          </button>
        @endif
      @endif
    </div>

    @include('tenant.appointments._refund-modal')
    {{-- Payment ledger · LAYOUT-B-PROMOTE-ORDER 80 (order applies to the wrapping ia-card div below) --}}
    @php
      $payments      = $appointment->payments;
      $balanceDue    = max(0, (int)$appointment->total_cents - (int)$appointment->paid_cents);
      $overage       = max(0, (int)$appointment->paid_cents - (int)$appointment->total_cents);
      $openSale      = $appointment->openRegisterSale();
      $hasOpenSale   = $openSale !== null;
    @endphp
    <div class="ia-card ia-card--tight ap-pay-card">
      <div class="appt-section-label">Payment</div>
      <div class="sidebar-stat">
        <span class="sidebar-stat-label">Status</span>
        <span>
          <span class="ia-badge ia-badge--{{ $appointment->payment_status }}">
            {{ ucwords(str_replace('_', ' ', $appointment->payment_status)) }}
          </span>
        </span>
      </div>
      <div class="sidebar-stat">
        <span class="sidebar-stat-label">Subtotal</span>
        <span class="sidebar-stat-value">{{ format_money($appointment->subtotal_cents) }}</span>
      </div>
      @if((int) ($appointment->discount_cents ?? 0) > 0)
      <div class="sidebar-stat">
        <span class="sidebar-stat-label">
          Discount @if($appointment->discount_code)<span style="opacity:.7">· {{ $appointment->discount_code }}</span>@endif
        </span>
        <span class="sidebar-stat-value">&minus;{{ format_money($appointment->discount_cents) }}</span>
      </div>
      @endif
      @if($appointment->tax_cents > 0)
      <div class="sidebar-stat">
        <span class="sidebar-stat-label">Tax</span>
        <span class="sidebar-stat-value">{{ format_money($appointment->tax_cents) }}</span>
      </div>
      @endif
      <div class="sidebar-stat">
        <span class="sidebar-stat-label" style="font-weight:500">Total</span>
        <span class="sidebar-stat-value" style="font-size:16px">{{ format_money($appointment->total_cents) }}</span>
      </div>

      {{-- the discount changes the balance the customer
           is asked for, so it lives beside the money, not in a menu. --}}
      @if((int) $appointment->paid_cents === 0)
        <div style="margin-top:10px;display:flex;gap:8px">
          <button type="button" class="ia-btn ia-btn--ghost ia-btn--sm" onclick="ApptDiscount.open()">
            {{ (int) ($appointment->discount_cents ?? 0) > 0 ? 'Change discount' : 'Add discount' }}
          </button>
          @if((int) ($appointment->discount_cents ?? 0) > 0)
            <form method="POST" action="{{ route('tenant.appointments.discount.remove', $appointment->id) }}">
              @csrf
              @method('DELETE')
              <button type="submit" class="ia-btn ia-btn--ghost ia-btn--sm">Remove</button>
            </form>
          @endif
        </div>
      @elseif((int) ($appointment->discount_cents ?? 0) > 0)
        <div style="margin-top:8px;font-size:11.5px;color:var(--ia-text-dim);line-height:1.5">
          Payment has started, so the discount is locked. Refund first to change it.
        </div>
      @endif

      @if($payments->isNotEmpty())
        <div style="margin-top:14px;padding-top:12px;border-top:0.5px solid var(--ia-border)">
          <div class="ap-sublbl" style="margin-bottom:8px">Payments</div>
          @foreach($payments as $p)
            <div style="display:flex;justify-content:space-between;align-items:flex-start;font-size:12px;padding:6px 0;border-bottom:0.5px solid var(--ia-border)">
              <div style="flex:1;min-width:0">
                <div style="font-weight:500;color:var(--ia-text)">
                  {{ $p->kind === 'refund' || $p->kind === 'overage_refund' ? 'Refund' : ucfirst($p->kind) }}
                  · {{ $p->methodLabel() }}
                </div>
                <div style="font-size:10px;color:var(--ia-text-dim);margin-top:2px">
                  {{ $p->recorded_at ? tlocal($p->recorded_at, 'M j · g:i A') : '' }}
                  @if($p->source === 'register_sale' && $p->register_sale_id)
                    · sale {{ optional($p->registerSale)->sale_number ?? '#' }}
                  @endif
                </div>
              </div>
              <div style="font-weight:500;color:{{ $p->amount_cents < 0 ? '#F09595' : '#A8D670' }}">
                {{ $p->amount_cents < 0 ? '−' : '+' }}{{ format_money(abs($p->amount_cents)) }}
              </div>
            </div>
          @endforeach
        </div>
      @endif

      <div class="sidebar-stat" style="margin-top:8px">
        <span class="sidebar-stat-label">Paid so far</span>
        <span class="sidebar-stat-value" style="color:var(--ia-link)">{{ format_money($appointment->paid_cents) }}
          @if((int) $appointment->paid_cents > 0)<button type="button" class="ia-btn ia-btn--ghost ia-btn--sm" style="margin-left:8px;padding:2px 10px" onclick="woRefundOpen()">Refund</button>@endif
        </span>
      </div>

      @if(\App\Support\AppointmentStatus::isTerminal($appointment->status))
        {{-- a cancelled job owes nothing; say what's held instead of a balance --}}
        <div class="sidebar-stat">
          <span class="sidebar-stat-label" style="font-weight:500">Balance</span>
          <span class="sidebar-stat-value">None, job {{ strtolower($statusLabels[$appointment->status] ?? 'closed') }}</span>
        </div>
        @if((int) $appointment->paid_cents > 0)
          <p class="ap-fine">{{ format_money($appointment->paid_cents) }} was paid on this job. Use Refund if the shop isn't keeping it.</p>
        @endif
      @elseif($balanceDue > 0)
        <div class="sidebar-stat">
          <span class="sidebar-stat-label" style="font-weight:500">Balance owed</span>
          <span class="sidebar-stat-value" style="font-size:15px;font-weight:500">{{ format_money($balanceDue) }}</span>
        </div>
      @elseif($overage > 0)
        <div class="sidebar-stat">
          <span class="sidebar-stat-label" style="font-weight:500;color:var(--ia-warn)">Customer is owed</span>
          <span class="sidebar-stat-value" style="font-size:15px;font-weight:500;color:var(--ia-warn)">{{ format_money($overage) }}</span>
        </div>
      @else
        <div class="sidebar-stat">
          <span class="sidebar-stat-label" style="font-weight:500">Balance owed</span>
          <span class="sidebar-stat-value" style="font-size:15px;font-weight:500;color:var(--ia-link)">$0.00</span>
        </div>
      @endif

      @if($hasOpenSale)
        <a href="{{ route('tenant.register.index', []) }}?resume={{ $openSale->id }}&{{ http_build_query(['return_to' => parse_url(route('tenant.appointments.show', $appointment->id), PHP_URL_PATH), 'return_label' => 'Back to ' . $appointment->ra_number]) }}"
           class="ia-btn ia-btn--primary ia-btn--sm" style="width:100%;margin-top:14px;text-align:center;display:block">
          Take payment in register
        </a>
      @elseif($balanceDue > 0 && !\App\Support\AppointmentStatus::isTerminal($appointment->status))
        <button type="button" id="record-deposit-toggle" class="ia-btn ia-btn--secondary ia-btn--sm" style="width:100%;margin-top:14px">
          + Record deposit
        </button>
        <div id="record-deposit-form" style="display:none;margin-top:10px;padding:12px;background:var(--ia-surface-2);border-radius:var(--ia-r-md);border:0.5px solid var(--ia-border)">
          <label style="font-size:11px;color:var(--ia-text-dim);display:block;margin-bottom:4px">Amount</label>
          <input type="number" id="record-deposit-amount" min="0.01" step="0.01" placeholder="0.00" style="width:100%;padding:6px 10px;background:var(--ia-bg);border:0.5px solid var(--ia-border);color:var(--ia-text);border-radius:6px;font-size:13px;margin-bottom:8px">
          <div style="display:flex;gap:6px">
            <button type="button" id="record-deposit-cancel" class="ia-btn ia-btn--ghost ia-btn--sm" style="flex:1">Cancel</button>
            <button type="button" id="record-deposit-go" class="ia-btn ia-btn--primary ia-btn--sm" style="flex:1">Send to register</button>
          </div>
          <p style="font-size:10px;color:var(--ia-text-dim);margin:8px 0 0">Creates a draft sale in the register where you take the actual payment.</p>
        </div>
      @endif
    </div>

    {{-- MARKER-APPT-STUDIO: schedule group --}}
    <div class="ap-group ap-sched">
      <div class="ap-rh"><b>Schedule</b><button type="button" class="rf-linkbtn" data-am-proxy=".appt-b-reschedule-btn">Reschedule</button></div>
    {{-- Time/date hero band --}}
    @php
      try {
        $apptStartC = $appointment->appointment_time
          ? \Carbon\Carbon::parse($appointment->appointment_date->toDateString() . ' ' . $appointment->appointment_time)
          : null;
        $durationMin = (int) ($appointment->total_duration_minutes ?? 0);
        $apptEndC   = ($apptStartC && $durationMin > 0) ? $apptStartC->copy()->addMinutes($durationMin) : null;
      } catch (\Throwable $e) {
        $apptStartC = null; $apptEndC = null; $durationMin = 0;
      }
    @endphp
    @if($apptStartC)
      <div class="appt-b-when">
        <div class="appt-b-when-time">
          {{ $apptStartC->format('g:i A') }}@if($apptEndC) – {{ $apptEndC->format('g:i A') }}@endif
        </div>
        <div class="appt-b-when-date">
          {{ $appointment->appointment_date->format('l, M j, Y') }}
        </div>
        @if($durationMin > 0)
          <div class="appt-b-when-dur">{{ $durationMin }} min</div>
        @endif
        @if($currentResource ?? null)
          <div class="appt-b-when-resource">
            <span class="swatch" style="background: {{ ($availableResources->firstWhere('id', $appointment->resource_id))->color_hex ?? '#888' }}"></span>
            <span class="who">{{ ($availableResources->firstWhere('id', $appointment->resource_id))->name ?? 'Unassigned' }}</span>
          </div>
        @else
          @php $rr = $availableResources->firstWhere('id', $appointment->resource_id); @endphp
          @if($rr)
            <div class="appt-b-when-resource">
              <span class="swatch" style="background: {{ $rr->color_hex ?? '#888' }}"></span>
              <span class="who">{{ $rr->name }}</span>
            </div>
          @endif
        @endif
      </div>
    @else
      <div class="appt-b-when">
        <div class="appt-b-when-time" style="font-size:15px;font-weight:500">
          {{ $appointment->appointment_date->format('l, M j, Y') }}
        </div>
        <div class="appt-b-when-dur">No time set</div>
      </div>
    @endif
    @unless($apptIsTimeSlots){{-- a booked time is the promise --}}
    <div style="margin-top:10px">@include('tenant.appointments._promised_editor')</div>
    @endunless
    @include('tenant.appointments._delivery_propose_modal')
    @include('tenant.appointments._route_trip')

    </div>
    {{-- Resource — change which staff member or station owns this appointment.
         Soft-warns on conflicts with an override path. Auto-notes on change. --}}
    {{-- LAYOUT-B-PROMOTE-ORDER 20 --}}
    <div class="ia-card ia-card--tight" data-appt-resource-card data-appt-id="{{ $appointment->id }}">
      <div style="font-size:11px;text-transform:uppercase;letter-spacing:.07em;font-weight:500;opacity:.4;margin-bottom:12px">
        Resource
      </div>

      @php
        $currentResourceId = $appointment->resource_id;
        $currentResource   = $availableResources->firstWhere('id', $currentResourceId);
      @endphp

      <div class="sidebar-stat" style="border-bottom:none;padding-bottom:4px">
        <span class="sidebar-stat-label">Currently assigned</span>
        <span class="sidebar-stat-value" style="display:flex;align-items:center;gap:6px">
          @if($currentResource)
            <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:{{ $currentResource->color_hex ?: '#888' }}"></span>
            {{ $currentResource->name }}
          @else
            <span style="opacity:.5">Unassigned</span>
          @endif
        </span>
      </div>

      <label class="ia-form-label" style="margin-top:12px">Change to</label>
      <select class="ia-input" data-appt-resource-select style="margin-bottom:8px">
        @foreach($availableResources as $r)
          <option value="{{ $r->id }}" @selected($r->id === $currentResourceId)>
            {{ $r->name }}@if($r->subtitle) · {{ $r->subtitle }}@endif
          </option>
        @endforeach
      </select>
      <button type="button"
              class="ia-btn ia-btn--ghost"
              data-appt-resource-save
              style="width:100%">Save resource</button>
      <p style="font-size:11px;opacity:.4;margin-top:8px;line-height:1.4">
        If the new resource is busy at this time, you'll get a warning before the change is saved.
      </p>
    </div>

    {{-- Capacity slots · LAYOUT-B-RAIL v1 (collapsible override) --}}
    {{-- drop-off capacity only; meaningless for a booked time --}}
    @unless($apptIsTimeSlots)
    <div class="ia-card ia-card--tight">
      <div style="font-size:11px;text-transform:uppercase;letter-spacing:.07em;font-weight:500;opacity:.4;margin-bottom:10px">
        Capacity slots
      </div>
      <div class="sidebar-stat" style="margin-bottom:8px">
        <span class="sidebar-stat-label">Auto-calculated</span>
        <span class="sidebar-stat-value">{{ $appointment->slot_weight_auto ?? 1 }}</span>
      </div>
      @if($appointment->slot_weight_overridden)
      <div class="sidebar-stat" style="margin-bottom:4px">
        <span class="sidebar-stat-label" style="color:var(--ia-warn)">Overridden</span>
        <span class="sidebar-stat-value" style="color:var(--ia-warn)">{{ $appointment->slot_weight }}</span>
      </div>
      @endif
      <details class="appt-b-cap-override" style="margin-top:8px">
        <summary style="cursor:pointer;font-size:12px;color:var(--ia-link);padding:4px 0;list-style:none">
          Override slot weight ▾
        </summary>
        <div data-appt-slot-weight-card style="margin-top:10px">
          <input type="hidden" data-appt-slot-weight-current value="{{ (int) ($appointment->slot_weight ?? 1) }}">
          <select class="ia-input" data-appt-slot-weight-select style="margin-bottom:8px">
            @foreach([1,2,3,4] as $w)
              <option value="{{ $w }}" @selected($appointment->slot_weight == $w)>
                {{ $w }} slot{{ $w > 1 ? 's' : '' }}
                @if($w == 1) — normal job
                @elseif($w == 2) — bigger job
                @elseif($w == 3) — large job
                @elseif($w == 4) — full day job
                @endif
              </option>
            @endforeach
          </select>
          <button type="button"
                  class="ia-btn ia-btn--ghost"
                  data-appt-slot-weight-save
                  data-appt-id="{{ $appointment->id }}"
                  style="width:100%">Save slot weight</button>
          <p style="font-size:11px;opacity:.4;margin-top:8px;line-height:1.4">
            Override how many capacity slots this appointment occupies.
          </p>
        </div>
      </details>
    </div>
    @endunless

    {{-- Action stack --}}
    @unless($isTerminal)
    <div class="ap-rh ap-more-h"><b>More</b></div>
    <div class="appt-b-actions">
      {{-- gated on the tag enable toggle --}}
      @if(! $apptIsTimeSlots && data_get(tenant()->settings, 'work_order_tag.enabled', true))
      <button type="button" class="ia-btn ia-btn--secondary" onclick="openTagModal()">&#9113; Print tag</button>
      @endif
      <div class="appt-b-actions-divider"></div>
      {{-- removed stray "Reschedule shipping tomorrow" cruft --}}
      <button type="button" class="ia-btn ia-btn--secondary appt-b-reschedule-btn">↻ Reschedule</button>
      <div class="appt-b-actions-divider"></div>
      <button type="button" class="ia-btn ia-btn--danger appt-b-cancel-btn">Cancel appointment</button>
      <div class="appt-b-actions-divider"></div>
      @include('tenant.appointments._send-confirmation')
    </div>
    @endunless


  </aside>

  {{-- Main column starts here (existing content unchanged) --}}
  <div class="appt-b-main" style="display:flex;flex-direction:column;gap:20px">
    {{-- MARKER-APPT-STUDIO: the status track leads the page --}}
    <div class="ap-track-wrap" style="order:1">
    {{-- Status pipeline (markup is fed into vertical CSS by .appt-b-rail wrapper) --}}
    @if($isTerminal)
      {{-- Terminal state — show compact card --}}
      <div class="ia-card appt-terminal-card" style="padding:12px 14px">
        <div class="appt-terminal-icon appt-terminal-icon--{{ $appointment->status }}">
          @if($appointment->status === 'cancelled')
            <svg width="14" height="14" viewBox="0 0 10 10" fill="none"><path d="M2.5 2.5l5 5M7.5 2.5l-5 5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
          @else
            <svg width="14" height="14" viewBox="0 0 10 10" fill="none"><path d="M2 5h6M5 2v6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
          @endif
        </div>
        <div>
          <div class="appt-terminal-title" style="font-size:13px">{{ $statusLabels[$appointment->status] }}</div>
        </div>
        <button type="button" class="ia-btn ia-btn--secondary ia-btn--sm appt-reopen-btn" data-status="pending" style="margin-left:auto">
          Reopen
        </button>
      </div>
    @else
      <div class="ia-card appt-progress-card">
        <div class="appt-progress-bar" data-current-index="{{ $currentIndex }}" data-update-url="{{ $updateUrl }}">
          @foreach($pipelineSteps as $idx => $step)
            @php
              $stepLabel = $statusLabels[$step];
              $isDone    = $idx < $currentIndex;
              $isCurrent = $idx === $currentIndex;
            @endphp
            <button type="button"
                    class="appt-progress-step {{ $isDone ? 'is-done' : '' }} {{ $isCurrent ? 'is-current' : '' }}"
                    data-status="{{ $step }}"
                    data-step-index="{{ $idx }}"
                    data-label="{{ $stepLabel }}">
              <span class="appt-progress-dot">
                @if($isDone)
                  <svg width="12" height="12" viewBox="0 0 10 10" fill="none"><path d="M2 5l2 2 4-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                @elseif($isCurrent)
                  <span class="appt-progress-dot-inner"></span>
                @endif
              </span>
              <span class="appt-progress-label">{{ $stepLabel }}</span>
            </button>
          @endforeach
        </div>
      </div>
    @endif
    @include('tenant.appointments._studio_facts')

    </div>

    {{-- Line items · LAYOUT-B-PROMOTE-ORDER 10 --}}
    <div class="ia-card" style="order:10">
      <div class="appt-section-label" style="display:flex;align-items:center;justify-content:space-between">
        <span>Services</span>
        @if($bannerSale)
          <button type="button" class="ia-btn ia-btn--ghost ia-btn--sm void-sale-btn" style="font-size:11px;padding:4px 10px" data-context="services">
            <span style="opacity:.6">🔒</span> Edit (voids draft)
          </button>
        @endif
      </div>

      <table class="appt-line-items" id="line-items-table">
        <thead>
          <tr>
            <th>Item</th>
            <th class="ia-num">Duration</th>
            <th class="ia-num">Price</th>
            <th style="width:32px"></th>
          </tr>
        </thead>
        <tbody id="line-items-body">
          @foreach($appointment->items as $item)
            <tr class="line-row" data-kind="service" data-item-id="{{ $item->id }}">
              <td style="font-weight:500">{{ $item->item_name_snapshot }}</td>
              <td class="ia-num">
                <input type="number" min="0" class="line-edit ia-input ia-input--sm"
                  data-field="duration_minutes"
                  value="{{ $item->duration_minutes_override ?? $item->duration_minutes_snapshot ?? 0 }}"
                  style="width:70px;text-align:right"> <span style="opacity:.5">min</span>
              </td>
              <td class="ia-num">
                <input type="number" min="0" step="0.01" class="line-edit ia-input ia-input--sm"
                  data-field="price_dollars"
                  value="{{ number_format(($item->price_cents_override ?? $item->price_cents) / 100, 2, '.', '') }}"
                  style="width:80px;text-align:right">
              </td>
              <td>
                <button type="button" class="ia-btn ia-btn--ghost ia-btn--sm line-remove" title="Remove">&#x2715;</button>
              </td>
            </tr>
          @endforeach
          @foreach($appointment->addons as $addon)
            <tr class="line-row" data-kind="addon" data-item-id="{{ $addon->id }}">
              <td style="opacity:.7">+ {{ $addon->addon_name_snapshot }}</td>
              <td class="ia-num">
                <input type="number" min="0" class="line-edit ia-input ia-input--sm"
                  data-field="duration_minutes"
                  value="{{ $addon->duration_minutes_override ?? $addon->duration_minutes_snapshot ?? 0 }}"
                  style="width:70px;text-align:right"> <span style="opacity:.5">min</span>
              </td>
              <td class="ia-num">
                <input type="number" min="0" step="0.01" class="line-edit ia-input ia-input--sm"
                  data-field="price_dollars"
                  value="{{ number_format(($addon->price_cents_override ?? $addon->price_cents) / 100, 2, '.', '') }}"
                  style="width:80px;text-align:right">
              </td>
              <td>
                <button type="button" class="ia-btn ia-btn--ghost ia-btn--sm line-remove" title="Remove">&#x2715;</button>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>

      @if($appointment->items->isEmpty() && $appointment->addons->isEmpty())
        <p style="font-size:13px;opacity:.4;margin:8px 0 12px">No items yet — add one below.</p>
      @endif

      <div style="display:flex;gap:8px;margin-top:12px;padding-top:12px;border-top:0.5px solid var(--ia-border);align-items:center">
        <select id="add-line-select" class="ia-input ia-input--sm" style="flex:1">
          <option value="">+ Add service or add-on…</option>
          <optgroup label="Services">
            @foreach($availableServices as $svc)
              <option value="service:{{ $svc->id }}">{{ $svc->name }} · {{ format_money($svc->price_cents) }}</option>
            @endforeach
          </optgroup>
          <optgroup label="Add-ons">
            @foreach($availableAddons as $ad)
              <option value="addon:{{ $ad->id }}">+ {{ $ad->name }} · {{ format_money($ad->price_cents) }}</option>
            @endforeach
          </optgroup>
        </select>
        <button type="button" id="add-line-btn" class="ia-btn ia-btn--secondary ia-btn--sm">Add</button>
      </div>

      <div class="appt-total-row" style="margin-top:14px">
        <span>Subtotal</span>
        <span>{{ format_money($appointment->subtotal_cents) }}</span>
      </div>
    </div>

    {{-- ===================================================================
         Products & Add-ons (physical inventory and custom items consumed
         during the appointment)
         =================================================================== --}}
    @php
      $isCommittedStatus = \App\Support\AppointmentStatus::isDone($appointment->status);
    @endphp
    {{-- LAYOUT-B-PROMOTE-ORDER 40 --}}
    <div class="ia-card" id="parts-card" style="order:40">
      <div class="appt-section-label" style="display:flex;align-items:center;justify-content:space-between;gap:10px">
        <span>Products & Add-ons</span>
        <div style="display:flex;align-items:center;gap:8px">
          @if($isCommittedStatus)
            <span style="font-size:10px;text-transform:uppercase;letter-spacing:.06em;color:var(--ia-text-dim);font-weight:600;padding:2px 8px;border-radius:99px;background:var(--ia-surface-2)">Committed</span>
          @endif
          @if($bannerSale)
            <button type="button" class="ia-btn ia-btn--ghost ia-btn--sm void-sale-btn" style="font-size:11px;padding:4px 10px" data-context="parts">
              <span style="opacity:.6">🔒</span> Edit (voids draft)
            </button>
          @endif
        </div>
      </div>

      <table class="appt-line-items" id="parts-table">
        <thead>
          <tr>
            <th>Item</th>
            <th class="ia-num" style="width:90px">Qty</th>
            <th class="ia-num" style="width:90px">Price</th>
            <th class="ia-num" style="width:90px">Total</th>
            <th style="width:32px"></th>
          </tr>
        </thead>
        <tbody id="parts-body">
          @foreach($appointment->parts as $part)
            @php
              $invItem = $part->inventoryItem;
              $stockNow = $invItem ? (int) ($invItem->computed_stock_count ?? 0) : null;
              $stockProjected = ($stockNow !== null && !$part->isCommitted())
                ? $stockNow - (int) $part->quantity
                : null;
            @endphp
            <tr class="part-row" data-part-id="{{ $part->id }}" data-committed="{{ $part->isCommitted() ? '1' : '0' }}">
              <td>
                <div style="font-weight:500;display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                  <span>{{ $part->item_name_snapshot }}</span>
                  @if(!$part->inventory_item_id)
                    <span style="font-size:10px;text-transform:uppercase;letter-spacing:.06em;color:var(--ia-text-dim);font-weight:600;padding:1px 7px;border-radius:99px;background:var(--ia-surface-2);border:0.5px solid var(--ia-border)">Custom</span>
                  @endif
                </div>
                @if($part->item_sku_snapshot)
                  <div style="font-size:11px;opacity:.45;font-family:var(--ia-font-mono);margin-top:2px">{{ $part->item_sku_snapshot }}</div>
                @endif
                @if($stockNow !== null)
                  <div style="font-size:11px;opacity:.55;margin-top:3px">
                    @if($part->isCommitted())
                      Stock decremented · current: {{ $stockNow }}
                    @else
                      Stock: {{ $stockNow }} → {{ $stockProjected }} on completion
                    @endif
                  </div>
                @endif
              </td>
              <td class="ia-num">
                <input type="number" min="1" max="999"
                  class="part-qty-edit ia-input ia-input--sm"
                  value="{{ $part->quantity }}"
                  data-part-id="{{ $part->id }}"
                  {{ ($part->isCommitted() && $part->inventory_item_id) ? 'disabled' : '' }}
                  style="width:60px;text-align:right">
              </td>
              <td class="ia-num">{{ format_money($part->effectiveUnitPriceCents()) }}</td>
              <td class="ia-num" data-line-total>{{ format_money($part->lineTotalCents()) }}</td>
              <td>
                <button type="button" class="ia-btn ia-btn--ghost ia-btn--sm part-remove" data-part-id="{{ $part->id }}" title="Remove">&#x2715;</button>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>

      @if($appointment->parts->isEmpty())
        <p style="font-size:13px;opacity:.4;margin:8px 0 12px">No products added yet.</p>
      @endif

      <div style="display:flex;gap:8px;margin-top:12px;padding-top:12px;border-top:0.5px solid var(--ia-border);align-items:center;position:relative">
        <input type="text" id="part-picker-input" class="ia-input ia-input--sm" placeholder="+ Add product from inventory or custom item…" style="flex:1" autocomplete="off">
        <div id="part-picker-results" style="display:none;position:absolute;top:100%;left:0;right:64px;margin-top:4px;background:var(--ia-surface);border:0.5px solid var(--ia-border);border-radius:var(--ia-r-md);max-height:280px;overflow-y:auto;z-index:20"></div>
      </div>

      {{-- Custom item inline form (shown when user clicks "+ Custom item" in the picker) --}}
      <div id="custom-item-form" style="display:none;margin-top:10px;padding:12px;border:0.5px solid var(--ia-border);border-radius:var(--ia-r-md);background:var(--ia-surface-2)">
        <div style="font-size:12px;font-weight:500;margin-bottom:10px;display:flex;align-items:center;justify-content:space-between">
          <span>Custom item</span>
          <button type="button" id="custom-item-cancel" class="ia-btn ia-btn--ghost ia-btn--sm" style="padding:2px 8px;font-size:11px">Cancel</button>
        </div>
        <div style="display:grid;grid-template-columns:1.6fr 0.7fr 0.5fr auto;gap:8px;align-items:end">
          <div>
            <label class="ia-form-label" style="font-size:11px;margin-bottom:4px">Name</label>
            <input type="text" id="custom-item-name" class="ia-input ia-input--sm" maxlength="255" placeholder="e.g. Scratched paint touch-up" style="width:100%">
          </div>
          <div>
            <label class="ia-form-label" style="font-size:11px;margin-bottom:4px">Price</label>
            <input type="number" id="custom-item-price" class="ia-input ia-input--sm" min="0" step="0.01" placeholder="0.00" style="width:100%;text-align:right">
          </div>
          <div>
            <label class="ia-form-label" style="font-size:11px;margin-bottom:4px">Qty</label>
            <input type="number" id="custom-item-qty" class="ia-input ia-input--sm" min="1" max="999" value="1" style="width:100%;text-align:right">
          </div>
          <div>
            <button type="button" id="custom-item-add" class="ia-btn ia-btn--primary ia-btn--sm">Add</button>
          </div>
        </div>
        <label style="display:flex;align-items:center;gap:6px;margin-top:10px;font-size:11px;cursor:pointer;opacity:.75">
          <input type="checkbox" id="custom-item-taxable" checked> Taxable
        </label>
      </div>
    </div>
    {{-- ================================================================== --}}

    {{-- Work order (staff-filled equipment details) --}}
    {{-- LAYOUT-B-PROMOTE-ORDER 50 --}}
    {{-- ════════════════════════════════════════════════════════════
         Special Orders integration (added by patch 88, Stage 5)
         Parts on order via SO. Distinct from in-stock parts above.
         Includes soft completion-block warning when appointment is
         in_progress and SOs aren't yet pulled.
         ════════════════════════════════════════════════════════════ --}}
    {{-- only for shops with retail on, as the Special Orders menu is --}}
    @if(isset($specialOrdersForAppt) && tenant()->retail_enabled)
      @php
        $openAppointmentSos = $specialOrdersForAppt->whereIn('status', ['needed', 'ordered', 'arrived']);
        $unArrivedSos = $specialOrdersForAppt->whereIn('status', ['needed', 'ordered']);
        $showBlockWarning = $appointment->status === 'in_progress' && $unArrivedSos->isNotEmpty();
      @endphp

      <div class="ia-card" id="so-parts-card" style="order:45;{{ $showBlockWarning ? 'border-left:3px solid var(--ia-warn);' : '' }}">
        <div class="appt-section-label" style="display:flex;align-items:center;justify-content:space-between;gap:10px">
          <span>Special orders</span>
          <button type="button" class="ia-btn ia-btn--ghost ia-btn--sm"
                  onclick='SoDrawer.open({customer_id: @json($appointment->customer_id), customer_label: @json($appointment->customerName()), appointment_id: @json($appointment->id), alloc_mode: "customer_appt", origin: "appointment"})'>
            + SO for this appointment
          </button>
        </div>

        @if($showBlockWarning)
          <div style="background:color-mix(in srgb, var(--ia-warn) 8%, transparent);border-radius:6px;padding:10px 12px;margin-bottom:12px;font-size:12.5px">
            <strong style="color:var(--ia-warn)">⚠ {{ $unArrivedSos->count() }} part{{ $unArrivedSos->count() === 1 ? '' : 's' }} not yet arrived.</strong>
            <span style="color:var(--ia-text-muted)">
              Completing this appointment will leave the customer waiting on parts. Consider waiting until parts arrive, or proceed if customer is OK with split pickup.
            </span>
          </div>
        @endif

        @if($specialOrdersForAppt->isEmpty())
          <p style="font-size:13px;color:var(--ia-text-muted);padding:6px 0;margin:0">No special orders on this appointment.</p>
        @else
          <table class="appt-line-items">
            <thead>
              <tr>
                <th>Part</th>
                <th class="ia-num" style="width:60px">Qty</th>
                <th style="width:120px">Status</th>
                <th style="width:90px">ETA</th>
                <th>Vendor</th>
                <th style="width:80px">SO #</th>
                <th style="width:70px"></th>
              </tr>
            </thead>
            <tbody>
              @foreach($specialOrdersForAppt as $so)
                @php
                  $isOverdue = $so->status === 'ordered' && $so->expected_arrival_date && $so->expected_arrival_date->isPast();
                  $rowOpacity = in_array($so->status, ['pulled', 'cancelled']) ? '0.55' : '1';
                @endphp
                <tr style="cursor:pointer;opacity:{{ $rowOpacity }}" onclick="window.location.href='{{ route('tenant.special-orders.show', ['id' => $so->id]) }}'">
                  <td>
                    <strong>{{ $so->item_name_snapshot }}</strong>
                  </td>
                  <td class="ia-num">{{ $so->quantity }}</td>
                  <td>
                    <span class="so-status so-status--{{ $isOverdue ? 'overdue' : $so->status }}">{{ $isOverdue ? 'Overdue' : $so->statusLabel() }}</span>
                  </td>
                  <td style="color:var(--ia-text-muted);font-size:12px">
                    @if($so->expected_arrival_date){{ $so->expected_arrival_date->format('M j') }}@else — @endif
                  </td>
                  <td style="color:var(--ia-text-muted);font-size:12px">{{ $so->vendor?->name ?? 'TBD' }}</td>
                  <td style="font-size:11px;color:var(--ia-text-muted)">{{ $so->so_number }}</td>
                  {{-- a special order attached here had
                       no way off the work order: the only action was opening
                       it. A still-"needed" order can be retracted from the
                       row; placed ones cannot, since goods may be inbound. --}}
                  <td onclick="event.stopPropagation()" style="cursor:default;text-align:right">
                    @if($so->status === 'needed')
                      <button type="button" class="ia-btn ia-btn--ghost ia-btn--sm"
                              data-appt-so-cancel="{{ $so->id }}" data-so-number="{{ $so->so_number }}">Cancel</button>
                    @elseif(in_array($so->status, ['ordered', 'arrived']))
                      <span style="font-size:11px;color:var(--ia-text-muted)">placed</span>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        @endif
      </div>

      @include('tenant.special-orders._drawer', ['vendors' => $soVendors ?? collect()])

      {{-- inside the section on purpose: a script
           placed after @endsection is silently discarded by Blade. --}}
      <script>
      (function () {
        var url  = @json(route('tenant.special-orders.cancel', ['id' => '__ID__']));
        var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;

        document.addEventListener('click', async function (e) {
          var btn = e.target.closest('[data-appt-so-cancel]');
          if (!btn) return;
          e.preventDefault();
          e.stopPropagation();

          var num = btn.getAttribute('data-so-number') || 'this special order';
          if (!(await iaConfirm('Cancel ' + num + '? The part is no longer needed for this work order.'))) return;

          btn.disabled = true;
          fetch(url.replace('__ID__', btn.getAttribute('data-appt-so-cancel')), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ reason: 'Cancelled from the work order.' }),
          })
            .then(function (r) { return r.json(); })
            .then(function (j) {
              if (j && j.ok) {
                if (window.IntakeToast) IntakeToast.success(num + ' cancelled');
                window.location.reload();
              } else {
                btn.disabled = false;
                if (window.IntakeToast) IntakeToast.error((j && j.error) || 'Could not cancel.');
              }
            })
            .catch(function () {
              btn.disabled = false;
              if (window.IntakeToast) IntakeToast.error('Network error.');
            });
        });
      })();
      </script>

      @push('styles')
      <style>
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
      .so-status--overdue  { background: color-mix(in srgb, var(--ia-bad) 15%, transparent); color: var(--ia-bad); }
      </style>
      @endpush
    @endif

    {{-- work order card has its own condition: it used to wrap the special
         orders block too, which hid special orders from shops with no work-order fields. --}}
    {{-- MARKER-UNIFIED-ADMIN: Work order details. Opened with the arrow, not an
         Edit button: the note for this job and the shop's work order fields,
         editable in place, saved with the button. Always here on a work order
         (the note needs no fields); time-slot shops see it once they have fields. --}}
    @php
      $woFields    = $appointment->workOrderFields ?? collect();
      $responsesByFieldId = $appointment->workOrderResponses->keyBy('field_id');
      $woIdField   = $woFields->firstWhere('is_identifier', true);
      $woIdValue   = $woIdField ? ($responsesByFieldId[$woIdField->id]->response_value ?? null) : null;
      $woFilled    = $woFields->filter(fn ($f) => ! empty($responsesByFieldId[$f->id]->response_value ?? null))->count();
      $woNote      = trim((string) $appointment->staff_notes);
      $woHint      = collect([
          $woIdValue,
          $woFields->isNotEmpty() ? ($woFilled ? $woFilled . ' of ' . $woFields->count() . ' filled' : 'nothing filled in yet') : null,
          $woNote !== '' ? '1 note' : null,
      ])->filter()->implode(' · ');
      $woOpen      = $woFilled > 0 || $woNote !== '';
    @endphp
    @if(! $apptIsTimeSlots || $woFields->isNotEmpty())
    <div class="ia-card ap-det{{ $woOpen ? ' is-open' : '' }}" id="work-order-card" style="order:50">
      <button type="button" class="ap-det-h" id="wo-det-toggle" aria-expanded="{{ $woOpen ? 'true' : 'false' }}" aria-controls="wo-det-body">
        <svg viewBox="0 0 12 12" width="14" height="14" aria-hidden="true"><path d="M2.5 4.5 6 8 9.5 4.5" stroke="currentColor" fill="none" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        <span>{{ $apptIsTimeSlots ? 'Details' : 'Work order details' }}</span>
        <span class="ap-det-hint" id="wo-det-hint">{{ $woHint }}</span>
      </button>
      <div class="ap-det-b" id="wo-det-body" @if(! $woOpen) hidden @endif>
        <form id="wo-edit-form" method="POST" action="{{ $updateUrl }}" data-update-url="{{ $updateUrl }}" novalidate>
          @csrf @method('PATCH')
          <input type="hidden" name="op" value="save_work_order">
          <div class="ap-det-f">
            <div class="full">
              <label class="ia-form-label" for="wo-item-note">Note for this {{ $apptIsTimeSlots ? 'appointment' : 'work order' }}</label>
              <textarea name="item_note" id="wo-item-note" class="ia-input" rows="3" maxlength="1000" placeholder="What to know before starting. Staff only; it prints on the tag.">{{ $appointment->staff_notes }}</textarea>
            </div>
            @foreach($woFields as $field)
              @php $currentValue = $responsesByFieldId[$field->id]->response_value ?? ''; @endphp
              <div class="{{ $field->field_type === 'textarea' ? 'full' : '' }}">
                <label class="ia-form-label">
                  {{ $field->label }}
                  @if($field->is_identifier)
                    <span class="ap-det-id" title="Jobs can be found by this">ID</span>
                  @endif
                  @if($field->is_required)
                    <span class="ia-required">*</span>
                  @endif
                </label>
                @if($field->field_type === 'textarea')
                  <textarea name="values[{{ $field->id }}]" class="ia-input" rows="3" @if($field->is_required) required @endif>{{ $currentValue }}</textarea>
                @elseif($field->field_type === 'number')
                  <input type="number" name="values[{{ $field->id }}]" value="{{ $currentValue }}" class="ia-input" @if($field->is_required) required @endif>
                @elseif($field->field_type === 'select')
                  <select name="values[{{ $field->id }}]" class="ia-input" @if($field->is_required) required @endif>
                    <option value="">—</option>
                    @foreach(($field->options ?? []) as $opt)
                      <option value="{{ $opt }}" @selected($currentValue === $opt)>{{ $opt }}</option>
                    @endforeach
                  </select>
                @else
                  <input type="text" name="values[{{ $field->id }}]" value="{{ $currentValue }}" class="ia-input{{ $field->is_identifier ? ' ia-mono' : '' }}" @if($field->is_required) required @endif>
                @endif
                @if($field->help_text)
                  <div class="ap-det-help">{{ $field->help_text }}</div>
                @endif
              </div>
            @endforeach
          </div>
          <div class="ap-det-acts">
            <button type="submit" class="ia-btn ia-btn--primary ia-btn--sm" id="wo-det-save">Save details</button>
            <button type="button" class="ia-btn ia-btn--secondary ia-btn--sm" id="wo-edit-cancel">Cancel</button>
            <span class="ap-det-msg" id="wo-det-msg" role="status" aria-live="polite"></span>
          </div>
        </form>
      </div>
    </div>
    @endif

    {{-- LAYOUT-B-CUSTDETAIL-MOVED v1: Booking notes (intake responses) now render in the modal at end of page --}}

    {{-- Charges --}}
    {{-- LAYOUT-B-PROMOTE-ORDER 70 --}}
    <div class="ia-card" style="order:70">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
        <div class="appt-section-label" style="margin-bottom:0">Additional charges</div>
        <button type="button" class="ia-btn ia-btn--ghost ia-btn--sm" id="add-charge-toggle">
          + Add charge
        </button>
      </div>

      <form method="POST" action="{{ $updateUrl }}" class="add-charge-form" id="add-charge-form">
        @csrf @method('PATCH')
        <input type="hidden" name="op" value="add_charge">
        <div class="ia-input-grid-2" style="margin-bottom:10px">
          <div class="ia-form-group" style="margin-bottom:0">
            <label class="ia-form-label">Description <span class="ia-required">*</span></label>
            <input type="text" name="description" class="ia-input" placeholder="e.g. Replacement part" required>
          </div>
          <div class="ia-form-group" style="margin-bottom:0">
            <label class="ia-form-label">Amount ($) <span class="ia-required">*</span></label>
            <input type="number" name="amount_display" class="ia-input" placeholder="25.00"
              step="0.01" min="0.01" id="charge-amount-display">
            <input type="hidden" name="amount_cents" id="charge-amount-cents">
          </div>
        </div>
        <div style="display:flex;gap:8px">
          <button type="submit" class="ia-btn ia-btn--primary ia-btn--sm">Save charge</button>
          <button type="button" class="ia-btn ia-btn--ghost ia-btn--sm" id="add-charge-cancel">Cancel</button>
        </div>
      </form>

      @if($appointment->charges->isEmpty())
        <p style="font-size:13px;opacity:.4">No additional charges.</p>
      @else
        @foreach($appointment->charges as $charge)
          <div class="appt-charge-row">
            <div>
              <div style="font-size:13px">{{ $charge->description }}</div>
              <div style="font-size:11px;opacity:.4">
                {{ \Carbon\Carbon::parse($charge->created_at)->format('M j') }} ·
                {{ $charge->is_paid ? 'Paid' : 'Unpaid' }}
              </div>
            </div>
            <div style="font-weight:500">{{ format_money($charge->amount_cents) }}</div>
          </div>
        @endforeach

        <div class="appt-total-row">
          <span>Charges total</span>
          <span>{{ format_money($appointment->charges->sum('amount_cents')) }}</span>
        </div>
      @endif
    </div>

    {{-- Notes --}}
    {{-- LAYOUT-B-PROMOTE-ORDER 90 --}}
    <div class="ia-card" style="order:90">
      <div class="appt-section-label">Notes</div>

      <div class="ia-note-add">
        <textarea id="note-input" rows="3" maxlength="500"
          data-maxlength="500" data-counter="note-chars" data-mentions
          placeholder="Add a note… type @ to notify a teammate" style="width:100%;border-radius:var(--ia-r-md);border:0.5px solid var(--ia-border);background:var(--ia-input-bg);color:var(--ia-text);padding:8px 10px;font-size:13px;resize:none;font-family:var(--ia-font)"></textarea>
        <div class="ia-note-add-footer">
          <label style="display:flex;align-items:center;gap:6px;font-size:12px;color:var(--ia-text-dim);cursor:pointer;margin-right:auto">
            <input type="checkbox" id="note-customer-visible" style="accent-color:var(--ia-switch-on)"> Customer can see
          </label>
          <span class="ia-char-count" id="note-chars">500</span>
          <button type="button" class="ia-btn ia-btn--primary ia-btn--sm" id="note-submit"
            data-url="{{ $updateUrl }}">
            Add note
          </button>
        </div>
        <p id="note-error" style="font-size:12px;color:var(--ia-bad);margin-top:4px;display:none"></p>
        <p class="nv-hint">Notes marked "Customer can see" show on the customer's work order page in their account. Flip the switch on any note to change it later.</p>
      </div>
      @include('tenant.appointments._note-visibility-js')

      <div class="ia-notes" id="notes-list">
        @php $mentionPeople = \App\Support\NoteMentions::people($currentTenant ?? tenant()); @endphp
        @forelse($appointment->notes->sortByDesc('created_at') as $note)
          <div class="ia-note" id="note-{{ $note->id }}" data-note-id="{{ $note->id }}">
            <div class="ia-note-head">
              <span class="ia-note-author">
                {{ $note->user?->name ?? ($note->note_type === 'system' ? 'System' : 'Staff') }}
              </span>
              @include('tenant.appointments._note-visibility', ['note' => $note])
              <span class="ia-note-time">
                {{ tlocal($note->created_at, 'M j, g:i a') }}
              </span>
              @if($note->note_type !== 'system')
                <button type="button" class="ia-note-delete"
                  data-note-id="{{ $note->id }}"
                  title="Delete">&#x2715;</button>
              @endif
            </div>
            <div class="ia-note-body">{!! \App\Support\NoteMentions::html($note->note_content, $mentionPeople) !!}</div>
          </div>
        @empty
          <p class="ia-notes-empty" style="font-size:13px;opacity:.4">No notes yet.</p>
        @endforelse
      </div>
    </div>

    {{-- LAYOUT-B-PROMOTE v1 — moved-block unwrapped; cards are direct children of .appt-b-main and ordered via CSS order:N --}}

    {{-- Customer card · LAYOUT-B-PROMOTE-ORDER 9999 (hidden) --}}
    <div class="ia-card ia-card--tight" style="display:none;order:9999" aria-hidden="true">
      <div class="appt-section-label">Customer</div>
      <div style="font-weight:500;margin-bottom:4px">
        {{ $appointment->customerName() }}
        {{-- business context where the job is done --}}
        @if($appointment->customer && $appointment->customer->isBusiness())
          <span class="biz-pill">Business</span>
        @endif
      </div>
      @if($appointment->customer && $appointment->customer->isBusiness())
        @php $bizPrimary = $appointment->customer->primaryContact; @endphp
        @if($bizPrimary)
          <div style="font-size:13px;opacity:.75;margin-bottom:2px">
            {{ $bizPrimary->name }}@if($bizPrimary->role) · {{ $bizPrimary->role }}@endif
            @if($bizPrimary->phone) · {{ $bizPrimary->phone }}@endif
          </div>
        @endif
        <div style="font-size:12.5px;opacity:.6;margin-bottom:6px">
          {{ $appointment->customer->termsLabel() }}
          @if($appointment->customer->tax_exempt)
            · Tax exempt
              @if($appointment->customer->tax_exempt_certificate) (cert {{ $appointment->customer->tax_exempt_certificate }})@endif
          @endif
          @if($appointment->customer->po_required) · <span style="color:var(--ia-warn)">PO required</span>@endif
        </div>
      @endif
      <div style="font-size:13px;opacity:.6;margin-bottom:2px">
        {{ $appointment->customer_email }}
      </div>
      @if($appointment->customer_phone)
        <div style="font-size:13px;opacity:.6;margin-bottom:10px">
          {{ $appointment->customer_phone }}
        </div>
      @else
        <div style="margin-bottom:10px"></div>
      @endif
      @if($appointment->customer_id)
        <a href="{{ route('tenant.customers.show', $appointment->customer_id) }}"
           class="ia-btn ia-btn--secondary ia-btn--sm" style="width:100%;justify-content:center">
          View customer profile →
        </a>
      @endif
    </div>

    {{-- LAYOUT-B-RAIL-MOVE v1: Resource card moved to rail --}}

    {{-- LAYOUT-B-RAIL-MOVE v1: Capacity card moved to rail --}}

    {{-- Cancel appointment — DOM kept, hidden in B layout; rail Cancel proxies to this --}}
    @unless(\App\Support\AppointmentStatus::isTerminal($appointment->status))
      <button type="button" class="ia-btn ia-btn--danger ia-btn--sm appt-cancel-btn appt-cancel-btn-original" style="width:100%;order:9999">
        Cancel appointment
      </button>
    @endunless

  </div>{{-- /.appt-b-main --}}

</div>{{-- /.appt-b-shell --}}
<p class="sd-legend ap-legend">Click a step in the track to move the job there. Parts are taken out of stock when the job is marked completed, not when they're added. Notes marked "Customer can see" show on the customer's work order page in their account; everything else is staff-only. Payments are taken in the register and land on this {{ $apptIsTimeSlots ? 'appointment' : 'work order' }}'s ledger.</p>
</div>{{-- /.ap --}}
{{-- Cancel lives in the action row now. --}}

{{-- RESCHEDULE-MODAL v1 --}}
@php
  // Build the eligible resources list. For now, all active resources on this tenant
  // are eligible. (A future improvement is per-service eligibility via
  // service_resource_eligibility, matching the create flow's logic.)
  $reschedFirstService = $appointment->items->first();
  $reschedFirstServiceId = $reschedFirstService?->service_item_id;
  $reschedCurrentResource = $availableResources->firstWhere('id', $appointment->resource_id);

  try {
    $reschedFromTimeC = $appointment->appointment_time
      ? \Carbon\Carbon::parse($appointment->appointment_date->toDateString() . ' ' . $appointment->appointment_time)
      : null;
    $reschedFromDur = (int) ($appointment->total_duration_minutes ?? 0);
    $reschedFromEndC = ($reschedFromTimeC && $reschedFromDur > 0)
      ? $reschedFromTimeC->copy()->addMinutes($reschedFromDur)
      : null;
  } catch (\Throwable $e) {
    $reschedFromTimeC = null; $reschedFromEndC = null;
  }
@endphp
@unless($isTerminal)
<div class="resch-modal" id="resch-modal" hidden role="dialog" aria-modal="true" aria-labelledby="resch-modal-title">
  <div class="resch-modal-backdrop" data-resch-close></div>
  <div class="resch-modal-card">
    <div class="resch-modal-head">
      <h2 class="resch-modal-title" id="resch-modal-title">Reschedule appointment</h2>
      <button type="button" class="resch-modal-close" data-resch-close aria-label="Close">×</button>
    </div>

    <div class="resch-modal-body">

      {{-- "From" current state --}}
      <div class="resch-from">
        <div class="resch-from-label">Current</div>
        <div class="resch-from-when">
          @if($reschedFromTimeC)
            {{ $reschedFromTimeC->format('D, M j · g:i A') }}@if($reschedFromEndC) – {{ $reschedFromEndC->format('g:i A') }}@endif
          @else
            No time set
          @endif
        </div>
        <div class="resch-from-resource">
          @if($reschedCurrentResource)
            <span class="resch-swatch" style="background: {{ $reschedCurrentResource->color_hex ?: '#888' }}"></span>
            {{ $reschedCurrentResource->name }}
          @else
            Unassigned
          @endif
        </div>
      </div>

      {{-- Resource picker --}}
      <div class="resch-field">
        <label class="resch-label" for="resch-resource">Resource</label>
        <select class="resch-input" id="resch-resource" data-resch-resource>
          @foreach($availableResources as $r)
            <option value="{{ $r->id }}" data-color="{{ $r->color_hex ?: '#888' }}" @selected($r->id === $appointment->resource_id)>
              {{ $r->name }}@if($r->subtitle) · {{ $r->subtitle }}@endif
            </option>
          @endforeach
        </select>
      </div>

      {{-- Times picker — week strip --}}
      <div class="resch-field">
        <div class="resch-times-head">
          <label class="resch-label" style="margin:0">Available times</label>
          <div class="resch-week-nav">
            <button type="button" class="resch-week-btn" id="resch-prev-week" aria-label="Previous week">‹</button>
            <span class="resch-week-label" id="resch-week-label">—</span>
            <button type="button" class="resch-week-btn" id="resch-next-week" aria-label="Next week">›</button>
          </div>
        </div>
        <div class="resch-times-list" id="resch-times-list">
          <div class="resch-times-empty">Pick a resource and click Show times.</div>
        </div>
        <button type="button" class="ia-btn ia-btn--secondary ia-btn--sm" id="resch-show-times"
                style="width:100%;margin-top:8px">
          Show available times
        </button>
      </div>

      {{-- "To" preview (appears after selection) --}}
      <div class="resch-to" id="resch-to" hidden>
        <div class="resch-to-label">New</div>
        <div class="resch-to-when" id="resch-to-when">—</div>
        <div class="resch-to-resource" id="resch-to-resource">—</div>
      </div>

    </div>

    <div class="resch-modal-foot">
      <button type="button" class="ia-btn ia-btn--ghost" data-resch-close>Cancel</button>
      <button type="button" class="ia-btn ia-btn--primary" id="resch-submit" disabled
              data-appt-id="{{ $appointment->id }}"
              data-update-url="{{ $updateUrl }}"
              data-first-service-id="{{ $reschedFirstServiceId ?? '' }}">
        Reschedule
      </button>
    </div>
  </div>
</div>
@endunless

{{-- LAYOUT-B-CUSTDETAIL-MODAL v1 --}}
@if($appointment->responses->isNotEmpty())
<div class="appt-b-cust-modal" id="appt-b-cust-modal" hidden role="dialog" aria-modal="true" aria-labelledby="appt-b-cust-modal-title">
  <div class="appt-b-cust-modal-backdrop" data-cust-modal-close></div>
  <div class="appt-b-cust-modal-card">
    <div class="appt-b-cust-modal-head">
      <h2 class="appt-b-cust-modal-title" id="appt-b-cust-modal-title">Booking notes</h2>
      <button type="button" class="appt-b-cust-modal-close" data-cust-modal-close aria-label="Close">×</button>
    </div>
    <div class="appt-b-cust-modal-body">
      @foreach($appointment->responses as $r)
        <div class="appt-response">
          <div class="appt-response-label">{{ $r->field_label_snapshot }}</div>
          <div class="appt-response-value">{{ $r->response_value ?: '—' }}</div>
        </div>
      @endforeach
    </div>
  </div>
</div>
@endif

@include('tenant.appointments._tag_modal')

<style>
  .biz-pill{display:inline-block;font-size:9.5px;font-weight:800;letter-spacing:.07em;text-transform:uppercase;border-radius:100px;padding:2px 7px;margin-left:6px;border:0.5px solid var(--ia-border);color:var(--ia-text-muted);vertical-align:1px}
</style>


{{-- in-app dialog, no browser prompts --}}
@if((int) $appointment->paid_cents === 0)
<div id="appt-disc-backdrop" style="position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:220;display:none;align-items:center;justify-content:center;padding:20px"
     onclick="if(event.target===this)ApptDiscount.close()">
  <div role="dialog" aria-modal="true" aria-labelledby="appt-disc-title"
       style="background:var(--ia-surface);border:.5px solid var(--ia-border);border-radius:16px;max-width:420px;width:100%;padding:22px 24px">
    <h3 id="appt-disc-title" style="margin:0 0 6px;font-size:16px;font-weight:660;color:var(--ia-text)">Discount this appointment</h3>
    <p style="margin:0 0 16px;font-size:13px;line-height:1.55;color:var(--ia-text-dim)">
      Applies to the whole appointment, before tax. The balance the customer pays drops to match.
    </p>

    <form method="POST" action="{{ route('tenant.appointments.discount.apply', $appointment->id) }}">
      @csrf
      <div style="margin-bottom:12px">
        <label style="display:block;font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--ia-text-dim);margin-bottom:5px">Discount code</label>
        <input type="text" name="code" placeholder="SPRING20" autocapitalize="characters"
               style="width:100%;box-sizing:border-box;background:var(--ia-surface-2);border:.5px solid var(--ia-border);border-radius:8px;color:var(--ia-text);padding:9px 12px;font-size:13px;font-family:inherit">
      </div>
      <button type="submit" name="mode" value="code" class="ia-btn ia-btn--primary" style="width:100%">Apply code</button>
    </form>

    <div style="display:flex;align-items:center;gap:10px;margin:16px 0;color:var(--ia-text-dim);font-size:11px">
      <div style="flex:1;height:1px;background:var(--ia-border)"></div>OR<div style="flex:1;height:1px;background:var(--ia-border)"></div>
    </div>

    <form method="POST" action="{{ route('tenant.appointments.discount.apply', $appointment->id) }}">
      @csrf
      <div style="display:flex;gap:8px;margin-bottom:12px">
        <div style="flex:1">
          <label style="display:block;font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--ia-text-dim);margin-bottom:5px">Amount off</label>
          <input type="text" name="amount" placeholder="0.00" inputmode="decimal"
                 style="width:100%;box-sizing:border-box;background:var(--ia-surface-2);border:.5px solid var(--ia-border);border-radius:8px;color:var(--ia-text);padding:9px 12px;font-size:13px;font-family:inherit">
        </div>
        <div style="flex:1">
          <label style="display:block;font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--ia-text-dim);margin-bottom:5px">Or percent</label>
          <input type="text" name="percent" placeholder="10" inputmode="decimal"
                 style="width:100%;box-sizing:border-box;background:var(--ia-surface-2);border:.5px solid var(--ia-border);border-radius:8px;color:var(--ia-text);padding:9px 12px;font-size:13px;font-family:inherit">
        </div>
      </div>
      <div style="display:flex;gap:8px;justify-content:flex-end">
        <button type="button" class="ia-btn ia-btn--ghost" onclick="ApptDiscount.close()">Cancel</button>
        <button type="submit" name="mode" value="amount" class="ia-btn ia-btn--ghost">Apply amount</button>
        <button type="submit" name="mode" value="percent" class="ia-btn ia-btn--primary">Apply percent</button>
      </div>
    </form>
  </div>
</div>

<script>
window.ApptDiscount = {
  open: function () {
    var b = document.getElementById('appt-disc-backdrop');
    if (b) { b.style.display = 'flex'; document.body.style.overflow = 'hidden'; }
  },
  close: function () {
    var b = document.getElementById('appt-disc-backdrop');
    if (b) { b.style.display = 'none'; document.body.style.overflow = ''; }
  },
};
document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape') { window.ApptDiscount.close(); }
});
</script>
@endif

@endsection

@push('scripts')
<script>
(function () {
  var updateUrl = '{{ $updateUrl }}';
  var csrf      = window.IntakeAdmin.csrfToken;

  var toggle  = document.getElementById('add-charge-toggle');
  var form    = document.getElementById('add-charge-form');
  var cancel  = document.getElementById('add-charge-cancel');
  var amtDisp = document.getElementById('charge-amount-display');
  var amtCents= document.getElementById('charge-amount-cents');

  if (toggle) toggle.addEventListener('click', function () {
    form.classList.add('open');
    toggle.style.display = 'none';
  });
  if (cancel) cancel.addEventListener('click', function () {
    form.classList.remove('open');
    toggle.style.display = '';
  });
  if (amtDisp) amtDisp.addEventListener('input', function () {
    amtCents.value = Math.round(parseFloat(amtDisp.value || 0) * 100);
  });

  var noteInput  = document.getElementById('note-input');
  var noteSubmit = document.getElementById('note-submit');
  var noteError  = document.getElementById('note-error');
  var notesList  = document.getElementById('notes-list');
  var noteChars  = document.getElementById('note-chars');

  if (noteInput && noteChars) {
    noteInput.addEventListener('input', function () {
      var rem = 500 - noteInput.value.length;
      noteChars.textContent = rem;
      noteChars.classList.toggle('warn', rem <= 30);
    });
  }

  if (noteSubmit) {
    noteSubmit.addEventListener('click', function () {
      var note = noteInput.value.trim();
      if (!note) { showErr('Please enter a note.'); return; }
      noteSubmit.disabled = true;
      noteSubmit.textContent = 'Saving…';

      var fd = new FormData();
      fd.append('_token', csrf);
      fd.append('_method', 'PATCH');
      fd.append('op', 'add_note');
      fd.append('note', note);
      var visBox = document.getElementById('note-customer-visible');
      fd.append('is_customer_visible', visBox && visBox.checked ? '1' : '0');

      fetch(updateUrl, { method: 'POST', body: fd,
        headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json(); })
        .then(function (resp) {
          noteSubmit.disabled = false;
          noteSubmit.textContent = 'Add note';
          if (!resp.ok) { showErr(resp.message || 'Error.'); return; }

          var empty = notesList.querySelector('.ia-notes-empty');
          if (empty) empty.remove();

          var el = document.createElement('div');
          el.className = 'ia-note';
          el.setAttribute('data-note-id', resp.id);
          el.id = 'note-' + resp.id;
          el.innerHTML =
            '<div class="ia-note-head">' +
              '<span class="ia-note-author">' + esc(resp.author) + '</span>' +
              '<button type="button" class="nv-toggle' + (resp.is_customer_visible ? ' is-on' : '') + '" role="switch" aria-checked="' + (resp.is_customer_visible ? 'true' : 'false') + '" data-note-vis="' + resp.id + '" data-on="' + (resp.is_customer_visible ? '1' : '0') + '" title="Show this note to the customer on their work order page"><i class="nv-sw" aria-hidden="true"></i><span>Customer can see</span></button>' +
              '<span class="ia-note-time">' + esc(resp.created_at) + '</span>' +
              '<button type="button" class="ia-note-delete" data-note-id="' + resp.id + '" title="Delete">&#x2715;</button>' +
            '</div>' +
            '<div class="ia-note-body">' + (resp.html != null ? resp.html : esc(resp.note)) + '</div>';
          notesList.insertBefore(el, notesList.firstChild);
          bindDeleteOnEl(el.querySelector('.ia-note-delete'));

          noteInput.value = '';
          var vb = document.getElementById('note-customer-visible'); if (vb) { vb.checked = false; }
          if (noteChars) { noteChars.textContent = '500'; noteChars.classList.remove('warn'); }
          hideErr();
        })
        .catch(function () {
          noteSubmit.disabled = false;
          noteSubmit.textContent = 'Add note';
          showErr('Network error. Try again.');
        });
    });
  }

  document.querySelectorAll('.ia-note-delete').forEach(bindDeleteOnEl);

  function bindDeleteOnEl(btn) {
    if (!btn) return;
    btn.addEventListener('click', async function () {
      if (!(await iaConfirm('Delete this note?'))) return;
      var noteId = btn.getAttribute('data-note-id');
      var fd = new FormData();
      fd.append('_token', csrf);
      fd.append('_method', 'PATCH');
      fd.append('op', 'delete_note');
      fd.append('note_id', noteId);
      fetch(updateUrl, { method: 'POST', body: fd,
        headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json(); })
        .then(function (resp) {
          if (resp.ok) {
            var li = document.querySelector('[data-note-id="' + noteId + '"]');
            if (li) li.remove();
            if (!notesList.querySelector('.ia-note')) {
              var p = document.createElement('p');
              p.className = 'ia-notes-empty';
              p.style.cssText = 'font-size:13px;opacity:.4';
              p.textContent = 'No notes yet.';
              notesList.appendChild(p);
            }
          }
        });
    });
  }

  function showErr(msg) {
    if (noteError) { noteError.textContent = msg; noteError.style.display = ''; }
  }
  function hideErr() {
    if (noteError) noteError.style.display = 'none';
  }
  function esc(str) {
    return String(str)
      .replace(/&/g,'&amp;').replace(/</g,'&lt;')
      .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }


  // ================================================================
  // Line-item editor — services and add-ons
  // ================================================================
  function postOp(payload) {
    var fd = new FormData();
    fd.append('_token', csrf);
    fd.append('_method', 'PATCH');
    Object.keys(payload).forEach(function (k) { fd.append(k, payload[k]); });
    return fetch(updateUrl, { method: 'POST', body: fd,
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, body: j }; }); });
  }

  // Add a new service or addon
  var addBtn = document.getElementById('add-line-btn');
  var addSel = document.getElementById('add-line-select');
  if (addBtn && addSel) {
    addBtn.addEventListener('click', function () {
      var val = addSel.value;
      if (!val) return;
      var parts = val.split(':');
      var kind = parts[0]; // 'service' or 'addon'
      var id   = parts[1];
      addBtn.disabled = true;
      addBtn.textContent = '…';
      var op = kind === 'addon' ? 'add_addon' : 'add_service';
      var payload = { op: op };
      payload[kind === 'addon' ? 'addon_id' : 'service_item_id'] = id;
      postOp(payload).then(function (res) {
        addBtn.disabled = false;
        addBtn.textContent = 'Add';
        if (res.ok && res.body && res.body.ok) {
          window.IntakeToast.success(kind === 'addon' ? 'Add-on added' : 'Service added');
          setTimeout(function () { window.location.reload(); }, 500);
        } else {
          window.IntakeToast.error((res.body && res.body.message) || 'Could not add.');
        }
      });
    });
  }

  // Remove a service or addon
  document.querySelectorAll('.line-remove').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var row  = btn.closest('.line-row');
      var kind = row.getAttribute('data-kind');
      var id   = row.getAttribute('data-item-id');

      window.IntakeConfirm.show({
        title:       'Remove this ' + (kind === 'addon' ? 'add-on' : 'service') + '?',
        message:     'The line will be removed and totals recalculated.',
        confirmText: 'Remove',
        danger:      true
      }).then(function (ok) {
        if (!ok) return;
        var op = kind === 'addon' ? 'remove_addon' : 'remove_service';
        var payload = { op: op };
        payload[kind === 'addon' ? 'addon_id' : 'item_id'] = id;
        postOp(payload).then(function (res) {
          if (res.ok && res.body && res.body.ok) {
            window.IntakeToast.success('Removed');
            setTimeout(function () { window.location.reload(); }, 500);
          } else {
            window.IntakeToast.error((res.body && res.body.message) || 'Could not remove.');
          }
        });
      });
    });
  });

  // Update price/duration override on blur
  document.querySelectorAll('.line-edit').forEach(function (input) {
    input.addEventListener('blur', function () {
      var row  = input.closest('.line-row');
      var kind = row.getAttribute('data-kind');
      var id   = row.getAttribute('data-item-id');
      var field = input.getAttribute('data-field');

      // Read both fields' current values so we send a complete update.
      var durInput = row.querySelector('.line-edit[data-field="duration_minutes"]');
      var priInput = row.querySelector('.line-edit[data-field="price_dollars"]');
      var duration = durInput ? parseInt(durInput.value, 10) : null;
      var dollars  = priInput ? parseFloat(priInput.value) : null;
      var cents    = (dollars === null || isNaN(dollars)) ? null : Math.round(dollars * 100);

      postOp({
        op: 'update_line_item',
        kind: kind,
        item_id: id,
        price_cents: cents === null ? '' : cents,
        duration_minutes: (duration === null || isNaN(duration)) ? '' : duration,
      }).then(function (res) {
        if (res.ok && res.body && res.body.ok) {
          window.IntakeToast.success('Updated');
        } else {
          window.IntakeToast.error((res.body && res.body.message) || 'Could not save.');
        }
      });
    });
  });

  // Status updates — used by progress bar steps, reopen button, and cancel button.
  function updateStatus(targetStatus, targetLabel, opts) {
    opts = opts || {};
    var fd = new FormData();
    fd.append('_token', csrf);
    fd.append('_method', 'PATCH');
    fd.append('op', 'status');
    fd.append('status', targetStatus);

    return fetch(updateUrl, { method: 'POST', body: fd,
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, body: j }; }); })
      .then(function (res) {
        if (res.ok && res.body && res.body.ok) {
          window.IntakeToast.success(targetLabel || 'Saved');
          // completed + P&D: offer to text delivery windows
          if (res.body.propose_delivery && window.IntakeDeliveryPropose
              && IntakeDeliveryPropose.show(res.body.propose_delivery, { updateUrl: updateUrl, csrf: csrf })) {
            return true; // modal handles the reload
          }
          setTimeout(function () {
            if (opts.redirectToCalendar) {
              window.location.href = '{{ route("tenant.calendar.index") }}';
            } else {
              window.location.reload();
            }
          }, 600);
          return true;
        }
        var msg = (res.body && res.body.message) || 'Could not update status.';
        window.IntakeToast.error(msg);
        return false;
      })
      .catch(function () {
        window.IntakeToast.error('Network error. Try again.');
        return false;
      });
  }

  // Progress bar — click a step to move there.
  // Forward moves go silently. Backward moves trigger a confirm modal.
  var bar = document.querySelector('.appt-progress-bar');
  if (bar) {
    var currentIndex = parseInt(bar.getAttribute('data-current-index'), 10);
    // Set the green-fill width via CSS variable.
    bar.style.setProperty('--progress', currentIndex / 3);

    bar.querySelectorAll('.appt-progress-step').forEach(function (step) {
      step.addEventListener('click', function () {
        var stepIndex = parseInt(step.getAttribute('data-step-index'), 10);
        var status    = step.getAttribute('data-status');
        var label     = step.getAttribute('data-label');
        if (stepIndex === currentIndex) return;  // clicking current is a no-op

        var go = function () {
          step.classList.add('is-saving');
          updateStatus(status, label);
        };

        if (stepIndex < currentIndex) {
          window.IntakeConfirm.show({
            title:       'Move back to ' + label + '?',
            message:     'This appointment is currently further along. Going back may surprise the customer.',
            confirmText: 'Move back',
            cancelText:  'Keep where it is'
          }).then(function (ok) { if (ok) go(); });
        } else {
          go();
        }
      });
    });
  }

  // Reopen button on terminal cards (cancelled / refunded)
  var reopenBtn = document.querySelector('.appt-reopen-btn');
  if (reopenBtn) {
    reopenBtn.addEventListener('click', function () {
      window.IntakeConfirm.show({
        title:       'Reopen this appointment?',
        message:     'This will return it to Pending status.',
        confirmText: 'Reopen',
        cancelText:  'Keep closed'
      }).then(function (ok) {
        if (ok) updateStatus('pending', 'Reopened');
      });
    });
  }

  // Cancel button (sidebar)
  var cancelBtn = document.querySelector('.appt-cancel-btn');
  if (cancelBtn) {
    cancelBtn.addEventListener('click', function () {
      window.IntakeConfirm.show({
        title:       'Cancel this appointment?',
        message:     "The appointment will be removed from the calendar and the customer's slot released. This stays in your records but won't show on the active schedule.",
        confirmText: 'Cancel appointment',
        cancelText:  'Keep it',
        danger:      true
      }).then(function (ok) {
        if (ok) updateStatus('cancelled', 'Cancelled', { redirectToCalendar: true });
      });
    });
  }

  // MARKER-UNIFIED-ADMIN: Work order details — opened with the arrow, saved in place.
  // (The form used to post straight to the server and leave the browser on its reply.)
  (function () {
    var card = document.getElementById('work-order-card');
    var form = document.getElementById('wo-edit-form');
    if (!card || !form) return;
    var head = document.getElementById('wo-det-toggle');
    var body = document.getElementById('wo-det-body');
    var msg  = document.getElementById('wo-det-msg');
    var save = document.getElementById('wo-det-save');
    var hint = document.getElementById('wo-det-hint');
    var fields = form.querySelectorAll('[name^="values["]');
    function snapshot() {
      var o = {};
      form.querySelectorAll('textarea, input:not([type=hidden]), select').forEach(function (el) { o[el.name] = el.value; });
      return o;
    }
    var saved = snapshot();
    function setOpen(on) {
      card.classList.toggle('is-open', on);
      body.hidden = !on;
      head.setAttribute('aria-expanded', on ? 'true' : 'false');
    }
    function say(text, bad) { msg.textContent = text; msg.classList.toggle('bad', !!bad); }
    function refreshHint() {
      var bits = [], filled = 0, id = form.querySelector('.ia-mono[name^="values["]');
      if (id && id.value.trim()) bits.push(id.value.trim());
      fields.forEach(function (el) { if (el.value.trim()) filled++; });
      if (fields.length) bits.push(filled ? filled + ' of ' + fields.length + ' filled' : 'nothing filled in yet');
      var note = form.querySelector('[name="item_note"]');
      if (note && note.value.trim()) bits.push('1 note');
      hint.textContent = bits.join(' · ');
    }
    head.addEventListener('click', function () { setOpen(body.hidden); });
    form.addEventListener('input', function () { say(''); });
    document.getElementById('wo-edit-cancel').addEventListener('click', function () {
      Object.keys(saved).forEach(function (k) { var el = form.elements[k]; if (el) el.value = saved[k]; });
      say('');
      setOpen(false);
    });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!form.reportValidity()) return;
      save.disabled = true; say('Saving…');
      var fd = new FormData(form);
      fetch(form.dataset.updateUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: fd })
        .then(function (r) { return r.json().catch(function () { return { ok: false }; }).then(function (d) { return { ok: r.ok && d.ok, d: d }; }); })
        .then(function (res) {
          save.disabled = false;
          if (!res.ok) { say((res.d && res.d.message) || 'That didn\'t save. Try again.', true); return; }
          saved = snapshot(); refreshHint(); say('Saved');
        })
        .catch(function () { save.disabled = false; say('That didn\'t save. Check your connection and try again.', true); });
    });
  })();

  /* ===================================================================
     Products & Add-ons — picker, add, remove, quantity edit, custom item
     =================================================================== */
  var partPickerInput   = document.getElementById('part-picker-input');
  var partPickerResults = document.getElementById('part-picker-results');
  var partsBody         = document.getElementById('parts-body');

  function searchInventory(q) {
    var url = '{{ route("tenant.appointments.inventory-search", ["subdomain" => $currentTenant->subdomain]) }}?q=' + encodeURIComponent(q);
    return fetch(url, { headers: { 'Accept': 'application/json' } })
      .then(function(r) { return r.json(); });
  }

  // The custom-item pin row is always shown at the top of the picker so
  // users have an obvious escape hatch when no inventory match exists.
  var customItemPinHtml =
      '<div class="part-pick-row part-pick-custom" style="padding:9px 12px;cursor:pointer;border-bottom:0.5px solid var(--ia-border);background:var(--ia-surface-2)">'
    + '<div style="font-weight:500;font-size:13px;color:var(--ia-link)">+ Custom item</div>'
    + '<div style="font-size:11px;opacity:.55;margin-top:2px">One-off item not in inventory</div>'
    + '</div>';

  function renderPickerResults(items) {
    var html = customItemPinHtml;
    if (!items.length) {
      html += '<div style="padding:10px;font-size:12px;opacity:.5">No matching products in inventory.</div>';
    } else {
      html += items.map(function(it) {
        var stockClass = it.stock <= 0 && !it.allow_oversell ? 'opacity:.4' : '';
        var stockNote  = it.stock <= 0 && !it.allow_oversell
          ? '<span style="color:var(--ia-bad)">Out of stock</span>'
          : 'In stock: ' + it.stock;
        return '<div class="part-pick-row" data-id="' + it.id + '" style="padding:9px 12px;cursor:pointer;border-bottom:0.5px solid var(--ia-border);' + stockClass + '">'
             + '<div style="display:flex;justify-content:space-between;align-items:baseline;gap:12px">'
             + '<div style="font-weight:500;font-size:13px">' + escapeHtml(it.name) + '</div>'
             + '<div style="font-size:12px;opacity:.7">' + it.price_display + '</div>'
             + '</div>'
             + '<div style="font-size:11px;opacity:.5;margin-top:2px;display:flex;justify-content:space-between">'
             + '<span>' + (it.sku ? escapeHtml(it.sku) : '') + '</span>'
             + '<span>' + stockNote + '</span>'
             + '</div>'
             + '</div>';
      }).join('');
    }
    partPickerResults.innerHTML = html;
    partPickerResults.style.display = 'block';
  }

  function escapeHtml(s) {
    if (s == null) return '';
    return String(s)
      .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
      .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
  }

  if (partPickerInput) {
    var debounceTimer = null;
    partPickerInput.addEventListener('input', function() {
      var q = partPickerInput.value.trim();
      clearTimeout(debounceTimer);
      if (q.length < 1) {
        // Still show the pin so "+ Custom item" is reachable from an empty box.
        renderPickerResults([]);
        return;
      }
      debounceTimer = setTimeout(function() {
        searchInventory(q).then(function(d) {
          if (d.ok) renderPickerResults(d.items);
        });
      }, 180);
    });

    partPickerInput.addEventListener('focus', function() {
      // Always show on focus — the pin is reachable here even with no matches.
      var q = partPickerInput.value.trim();
      if (!q) {
        searchInventory('').then(function(d) {
          renderPickerResults(d.ok ? d.items : []);
        });
      }
    });

    document.addEventListener('click', function(e) {
      if (!partPickerInput.contains(e.target) && !partPickerResults.contains(e.target)) {
        partPickerResults.style.display = 'none';
      }
    });

    // Click a result → either open custom-item form or add the inventory part.
    partPickerResults.addEventListener('click', function(e) {
      var row = e.target.closest('.part-pick-row');
      if (!row) return;
      partPickerResults.style.display = 'none';
      if (row.classList.contains('part-pick-custom')) {
        openCustomItemForm();
        return;
      }
      var id = row.getAttribute('data-id');
      addPart(id);
    });
  }

  function addPart(inventoryItemId) {
    fetch(updateUrl, {
      method: 'PATCH',
      headers: { 'Content-Type':'application/json', 'X-CSRF-TOKEN': csrf, 'Accept':'application/json' },
      body: JSON.stringify({
        op: 'add_part',
        inventory_item_id: inventoryItemId,
        quantity: 1,
      }),
    }).then(function(r) {
      return r.json().then(function(d) { return { ok: r.ok, body: d }; });
    }).then(function(res) {
      if (!res.ok || !res.body.ok) {
        iaSay(res.body && res.body.message || 'Could not add item.');
        return;
      }
      // Reload — easiest way to get fresh totals + stock displays everywhere.
      window.location.reload();
    });
  }

  // Custom item form
  var customForm    = document.getElementById('custom-item-form');
  var customCancel  = document.getElementById('custom-item-cancel');
  var customAdd     = document.getElementById('custom-item-add');
  var customName    = document.getElementById('custom-item-name');
  var customPrice   = document.getElementById('custom-item-price');
  var customQty     = document.getElementById('custom-item-qty');
  var customTaxable = document.getElementById('custom-item-taxable');

  function openCustomItemForm() {
    if (!customForm) return;
    customForm.style.display = 'block';
    customName.value = '';
    customPrice.value = '';
    customQty.value = '1';
    if (customTaxable) customTaxable.checked = true;
    customName.focus();
  }
  function closeCustomItemForm() {
    if (!customForm) return;
    customForm.style.display = 'none';
  }

  if (customCancel) customCancel.addEventListener('click', closeCustomItemForm);

  if (customAdd) {
    customAdd.addEventListener('click', function() {
      var name  = (customName.value || '').trim();
      var price = parseFloat(customPrice.value || '0');
      var qty   = parseInt(customQty.value, 10) || 1;
      if (!name) { customName.focus(); return; }
      if (isNaN(price) || price < 0) { customPrice.focus(); return; }
      if (qty < 1) qty = 1;

      customAdd.disabled = true;
      customAdd.textContent = 'Adding…';
      fetch(updateUrl, {
        method: 'PATCH',
        headers: { 'Content-Type':'application/json', 'X-CSRF-TOKEN': csrf, 'Accept':'application/json' },
        body: JSON.stringify({
          op: 'add_custom_item',
          name: name,
          unit_price_cents: Math.round(price * 100),
          quantity: qty,
          is_taxable: customTaxable && customTaxable.checked ? 1 : 0,
        }),
      }).then(function(r) {
        return r.json().then(function(d) { return { ok: r.ok, body: d }; });
      }).then(function(res) {
        if (!res.ok || !res.body.ok) {
          iaSay(res.body && res.body.message || 'Could not add custom item.');
          customAdd.disabled = false;
          customAdd.textContent = 'Add';
          return;
        }
        window.location.reload();
      }).catch(function() {
        iaSay('Network error.');
        customAdd.disabled = false;
        customAdd.textContent = 'Add';
      });
    });

    // Enter in the name or price field submits.
    [customName, customPrice, customQty].forEach(function(inp) {
      if (!inp) return;
      inp.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') { e.preventDefault(); customAdd.click(); }
      });
    });
  }

  // Remove
  if (partsBody) {
    partsBody.addEventListener('click', async function(e) {
      var btn = e.target.closest('.part-remove');
      if (!btn) return;
      var partId = btn.getAttribute('data-part-id');
      if (!(await iaConfirm('Remove this item?'))) return;
      fetch(updateUrl, {
        method: 'PATCH',
        headers: { 'Content-Type':'application/json', 'X-CSRF-TOKEN': csrf, 'Accept':'application/json' },
        body: JSON.stringify({ op: 'remove_part', part_id: partId }),
      }).then(function(r) {
        return r.json().then(function(d) { return { ok: r.ok, body: d }; });
      }).then(function(res) {
        if (!res.ok || !res.body.ok) {
          iaSay(res.body && res.body.message || 'Could not remove item.');
          return;
        }
        window.location.reload();
      });
    });

    // Quantity edit (debounced blur)
    partsBody.addEventListener('change', function(e) {
      var inp = e.target.closest('.part-qty-edit');
      if (!inp) return;
      var partId = inp.getAttribute('data-part-id');
      var qty    = parseInt(inp.value, 10);
      if (!qty || qty < 1) {
        inp.value = 1;
        qty = 1;
      }
      fetch(updateUrl, {
        method: 'PATCH',
        headers: { 'Content-Type':'application/json', 'X-CSRF-TOKEN': csrf, 'Accept':'application/json' },
        body: JSON.stringify({ op: 'update_part_quantity', part_id: partId, quantity: qty }),
      }).then(function(r) {
        return r.json().then(function(d) { return { ok: r.ok, body: d }; });
      }).then(function(res) {
        if (!res.ok || !res.body.ok) {
          iaSay(res.body && res.body.message || 'Could not update quantity.');
          window.location.reload();
          return;
        }
        // Update the line total cell inline for snappier feel.
        var row  = inp.closest('.part-row');
        var cell = row && row.querySelector('[data-line-total]');
        if (cell) cell.textContent = res.body.line_total_display;
      });
    });
  }

  /* ===================================================================
     Record deposit — opens form, sends to register, redirects.
     =================================================================== */
  var depositToggle = document.getElementById('record-deposit-toggle');
  var depositForm   = document.getElementById('record-deposit-form');
  var depositCancel = document.getElementById('record-deposit-cancel');
  var depositGo     = document.getElementById('record-deposit-go');
  var depositAmt    = document.getElementById('record-deposit-amount');

  if (depositToggle) {
    depositToggle.addEventListener('click', function () {
      depositToggle.style.display = 'none';
      depositForm.style.display = 'block';
      if (depositAmt) depositAmt.focus();
    });
  }
  if (depositCancel) {
    depositCancel.addEventListener('click', function () {
      depositForm.style.display = 'none';
      depositToggle.style.display = '';
      depositAmt.value = '';
    });
  }
  if (depositGo) {
    depositGo.addEventListener('click', function () {
      var dollars = parseFloat(depositAmt.value || '0');
      if (isNaN(dollars) || dollars <= 0) {
        depositAmt.focus();
        return;
      }
      depositGo.disabled = true;
      depositGo.textContent = 'Sending…';
      fetch(updateUrl, {
        method: 'PATCH',
        headers: { 'Content-Type':'application/json', 'X-CSRF-TOKEN': csrf, 'Accept':'application/json' },
        body: JSON.stringify({
          op: 'record_deposit',
          amount_cents: Math.round(dollars * 100),
        }),
      }).then(function (r) {
        return r.json().then(function (d) { return { ok: r.ok, body: d }; });
      }).then(function (res) {
        if (!res.ok || !res.body.ok) {
          iaSay(res.body && res.body.message || 'Could not create deposit sale.');
          depositGo.disabled = false;
          depositGo.textContent = 'Send to register';
          return;
        }
        // Redirect to the register draft
        window.location.href = res.body.redirect_url;
      }).catch(function () {
        iaSay('Network error.');
        depositGo.disabled = false;
        depositGo.textContent = 'Send to register';
      });
    });

    if (depositAmt) {
      depositAmt.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); depositGo.click(); }
      });
    }
  }

  /* ===================================================================
     Void register sale — staff clicked "Edit (voids draft)" on a locked
     section. Confirms, voids the open draft sale, reloads the page so
     the now-unlocked editing UI renders cleanly.
     =================================================================== */
  document.querySelectorAll('.void-sale-btn').forEach(function (btn) {
    btn.addEventListener('click', async function () {
      if (!(await iaConfirm('Void the draft register sale to edit this appointment?\n\nThe sale will be cancelled. After your edits, completing the appointment again creates a fresh draft.'))) {
        return;
      }
      btn.disabled = true;
      btn.textContent = 'Voiding…';
      fetch(updateUrl, {
        method: 'PATCH',
        headers: { 'Content-Type':'application/json', 'X-CSRF-TOKEN': csrf, 'Accept':'application/json' },
        body: JSON.stringify({ op: 'void_register_sale' }),
      }).then(function (r) {
        return r.json().then(function (d) { return { ok: r.ok, body: d }; });
      }).then(function (res) {
        if (!res.ok || !res.body.ok) {
          iaSay(res.body && res.body.message || 'Could not void sale.');
          btn.disabled = false;
          btn.textContent = '🔒 Edit (voids draft)';
          return;
        }
        window.location.reload();
      }).catch(function () {
        iaSay('Network error.');
        btn.disabled = false;
        btn.textContent = '🔒 Edit (voids draft)';
      });
    });
  });

}());
</script>

  <script src="{{ asset('js/tenant/appointment-resource.js') }}?v={{ filemtime(public_path('js/tenant/appointment-resource.js')) }}" defer></script>

  <script src="{{ asset('js/tenant/appointment-slot-weight.js') }}?v={{ filemtime(public_path('js/tenant/appointment-slot-weight.js')) }}" defer></script>

<script>
// LAYOUT-B-WIRING v1
// Rail "Cancel" button proxies to the original cancel handler.
// Rail "Reschedule" shows a coming-soon toast.
document.addEventListener('DOMContentLoaded', function () {
  var railCancel = document.querySelector('.appt-b-cancel-btn');
  if (railCancel) {
    railCancel.addEventListener('click', function () {
      var orig = document.querySelector('.appt-cancel-btn-original');
      if (orig) orig.click();
    });
  }

  var railResch = document.querySelector('.appt-b-reschedule-btn');
  if (railResch) {
    railResch.addEventListener('click', function () {
      if (window.IntakeToast) {
        window.IntakeToast.info('Reschedule from this page ships tomorrow. For now, drag the appointment block on the calendar to move it.');
      }
    });
  }
});
</script>

<script>
// LAYOUT-B-CUST-MODAL-JS v1
document.addEventListener('DOMContentLoaded', function () {
  var modal     = document.getElementById('appt-b-cust-modal');
  var openBtn   = document.querySelector('.appt-b-cust-details-btn');
  if (!modal || !openBtn) return;

  function open()  { modal.hidden = false;  document.body.style.overflow = 'hidden'; }
  function close() { modal.hidden = true;   document.body.style.overflow = ''; }

  openBtn.addEventListener('click', open);
  modal.querySelectorAll('[data-cust-modal-close]').forEach(function (el) {
    el.addEventListener('click', close);
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !modal.hidden) close();
  });
});
</script>

<script>
// RESCHEDULE-MODAL-JS v1
(function () {
  var modal = document.getElementById('resch-modal');
  if (!modal) return;  // terminal-state appointments don't render the modal

  var openBtn  = document.querySelector('.appt-b-reschedule-btn');
  if (!openBtn) return;

  // Strip the old "ships tomorrow" toast handler by cloning the button.
  // (clone+replace removes all event listeners.)
  var newOpenBtn = openBtn.cloneNode(true);
  openBtn.parentNode.replaceChild(newOpenBtn, openBtn);
  openBtn = newOpenBtn;

  var resourceSel = document.getElementById('resch-resource');
  var showBtn     = document.getElementById('resch-show-times');
  var prevWeekBtn = document.getElementById('resch-prev-week');
  var nextWeekBtn = document.getElementById('resch-next-week');
  var weekLabel   = document.getElementById('resch-week-label');
  var listEl      = document.getElementById('resch-times-list');
  var toBlock     = document.getElementById('resch-to');
  var toWhenEl    = document.getElementById('resch-to-when');
  var toResEl     = document.getElementById('resch-to-resource');
  var submitBtn   = document.getElementById('resch-submit');

  var weekTimesUrl = "{{ route('tenant.appointments.week-times') }}";

  var state = {
    weekStartDate: null,
    selectedSlot:  null,   // {date, time, time_label, date_label}
    slots:         [],
  };

  function todayStr() {
    var d = new Date();
    return d.getFullYear() + '-' + String(d.getMonth()+1).padStart(2,'0') + '-' + String(d.getDate()).padStart(2,'0');
  }

  function open() {
    modal.hidden = false;
    document.body.style.overflow = 'hidden';
    state.selectedSlot = null;
    state.weekStartDate = todayStr();
    weekLabel.textContent = formatWeekLabel(state.weekStartDate);
    listEl.innerHTML = '<div class="resch-times-empty">Click Show available times to see open slots.</div>';
    toBlock.hidden = true;
    submitBtn.disabled = true;
  }

  function close() {
    modal.hidden = true;
    document.body.style.overflow = '';
  }

  function fetchTimes() {
    var firstSvc = submitBtn.getAttribute('data-first-service-id');
    if (!firstSvc) {
      listEl.innerHTML = '<div class="resch-times-empty error">This appointment has no service item; cannot look up available times.</div>';
      return;
    }
    var resourceId = resourceSel.value;
    if (!resourceId) {
      listEl.innerHTML = '<div class="resch-times-empty error">Pick a resource first.</div>';
      return;
    }
    listEl.innerHTML = '<div class="resch-times-empty">Loading…</div>';
    weekLabel.textContent = formatWeekLabel(state.weekStartDate);
    prevWeekBtn.disabled = (state.weekStartDate <= todayStr());

    var url = weekTimesUrl
      + '?service_id='  + encodeURIComponent(firstSvc)
      + '&resource_id=' + encodeURIComponent(resourceId)
      + '&start_date='  + encodeURIComponent(state.weekStartDate);

    fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        state.slots = data.slots || [];
        renderTimes();
      })
      .catch(function () {
        listEl.innerHTML = '<div class="resch-times-empty error">Could not load available times.</div>';
      });
  }

  function renderTimes() {
    if (!state.slots.length) {
      listEl.innerHTML = '<div class="resch-times-empty">No available times this week. Try Next week →</div>';
      return;
    }
    var html = '';
    state.slots.forEach(function (slot, idx) {
      var isSel = state.selectedSlot
        && state.selectedSlot.date === slot.date
        && state.selectedSlot.time === slot.time;
      html += '<div class="resch-time-row' + (isSel ? ' selected' : '') + '" data-idx="' + idx + '">'
        +   '<span class="resch-time-date">' + escapeHtml(slot.date_label) + '</span>'
        +   '<span class="resch-time-time">' + escapeHtml(slot.time_label) + '</span>'
        + '</div>';
    });
    listEl.innerHTML = html;
    listEl.querySelectorAll('.resch-time-row').forEach(function (row) {
      row.addEventListener('click', function () {
        var slot = state.slots[parseInt(row.getAttribute('data-idx'), 10)];
        state.selectedSlot = slot;
        renderTimes();
        updateToPreview();
      });
    });
  }

  function updateToPreview() {
    if (!state.selectedSlot) {
      toBlock.hidden = true;
      submitBtn.disabled = true;
      return;
    }
    var resOpt = resourceSel.options[resourceSel.selectedIndex];
    var resColor = resOpt ? resOpt.getAttribute('data-color') : '#888';
    var resName  = resOpt ? resOpt.textContent.trim() : '';
    toWhenEl.textContent = state.selectedSlot.date_label + ' · ' + state.selectedSlot.time_label;
    toResEl.innerHTML = '<span class="resch-swatch" style="background:' + escapeHtml(resColor) + '"></span>' + escapeHtml(resName);
    toBlock.hidden = false;
    submitBtn.disabled = false;
  }

  function formatWeekLabel(startDate) {
    if (!startDate) return '—';
    var s = new Date(startDate + 'T00:00:00');
    var e = new Date(s); e.setDate(e.getDate() + 6);
    var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    return months[s.getMonth()] + ' ' + s.getDate() + ' – ' + months[e.getMonth()] + ' ' + e.getDate();
  }

  function shiftWeek(days) {
    if (!state.weekStartDate) state.weekStartDate = todayStr();
    var d = new Date(state.weekStartDate + 'T00:00:00');
    d.setDate(d.getDate() + days);
    var ymd = d.getFullYear() + '-' + String(d.getMonth()+1).padStart(2,'0') + '-' + String(d.getDate()).padStart(2,'0');
    if (ymd < todayStr()) ymd = todayStr();
    state.weekStartDate = ymd;
    fetchTimes();
  }

  function escapeHtml(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c];
    });
  }

  function submit() {
    if (!state.selectedSlot) return;
    submitBtn.disabled = true;
    submitBtn.textContent = 'Rescheduling…';

    var url = submitBtn.getAttribute('data-update-url');
    var token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    fetch(url, {
      method: 'PATCH',
      headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': token,
      },
      credentials: 'same-origin',
      body: JSON.stringify({
        op: 'reschedule',
        appointment_date: state.selectedSlot.date,
        appointment_time: state.selectedSlot.time,
        resource_id:      resourceSel.value,
      }),
    }).then(function (r) {
      return r.json().then(function (data) { return { status: r.status, data: data }; });
    }).then(function (resp) {
      if (resp.status === 200 && resp.data.ok) {
        if (window.IntakeToast) window.IntakeToast.success('Appointment rescheduled.');
        // Reload to reflect the new state across rail + main + system note.
        setTimeout(function () { window.location.reload(); }, 600);
      } else if (resp.status === 409) {
        // Slot taken — refresh times.
        if (window.IntakeToast) window.IntakeToast.error(resp.data.message || 'That time was just taken.');
        state.selectedSlot = null;
        toBlock.hidden = true;
        submitBtn.disabled = true;
        submitBtn.textContent = 'Reschedule';
        fetchTimes();
      } else {
        if (window.IntakeToast) window.IntakeToast.error(resp.data.message || 'Reschedule failed.');
        submitBtn.disabled = false;
        submitBtn.textContent = 'Reschedule';
      }
    }).catch(function () {
      if (window.IntakeToast) window.IntakeToast.error('Network error. Try again.');
      submitBtn.disabled = false;
      submitBtn.textContent = 'Reschedule';
    });
  }

  // Wire up.
  openBtn.addEventListener('click', open);
  modal.querySelectorAll('[data-resch-close]').forEach(function (el) {
    el.addEventListener('click', close);
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !modal.hidden) close();
  });
  resourceSel.addEventListener('change', function () {
    state.selectedSlot = null;
    toBlock.hidden = true;
    submitBtn.disabled = true;
    if (state.slots.length) fetchTimes();
  });
  showBtn.addEventListener('click', fetchTimes);
  prevWeekBtn.addEventListener('click', function () { shiftWeek(-7); });
  nextWeekBtn.addEventListener('click', function () { shiftWeek(7); });
  submitBtn.addEventListener('click', submit);
})();
</script>
@endpush
