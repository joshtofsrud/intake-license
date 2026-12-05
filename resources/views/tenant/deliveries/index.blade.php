{{-- asset labels read tenant()->asset_label_* --}}
@extends('layouts.tenant.app')
@section('title', 'Schedule · Deliveries')

{{-- Day + Week views, drawer, create/edit. --}}

@push('styles')
<style>
  /* ============================================================
     Delivery-specific tokens & components.
     Reuses base ia-* tokens for theme parity.
     ============================================================ */
  :root {
    --del-pickup:   #60A5FA;
    --del-dropoff:  #FB923C;
  }

  /* Toolbar */
  .del-toolbar {
    display: flex; align-items: center; justify-content: space-between;
    margin-bottom: 18px; gap: 16px; flex-wrap: wrap;
  }
  .del-day-nav { display: flex; align-items: center; gap: 8px; }
  .del-day-nav .date-label { font-size: 16px; font-weight: 600; min-width: 220px; }
  .del-icon-btn {
    width: 30px; height: 30px;
    background: var(--ia-surface);
    border: 0.5px solid var(--ia-border);
    color: var(--ia-text-2, rgba(255,255,255,.78));
    border-radius: 4px;
    display: inline-flex; align-items: center; justify-content: center;
    text-decoration: none; cursor: pointer;
  }
  .del-icon-btn:hover { color: var(--ia-text); border-color: var(--ia-border-strong, rgba(255,255,255,.14)); }
  .del-today-btn {
    height: 30px; padding: 0 14px;
    background: var(--ia-surface);
    border: 0.5px solid var(--ia-border);
    color: var(--ia-text-2, rgba(255,255,255,.78));
    border-radius: 4px;
    font-size: 12.5px;
    display: inline-flex; align-items: center;
    text-decoration: none;
  }
  .del-today-btn:hover { color: var(--ia-text); }
  .del-dw-toggle {
    display: inline-flex; padding: 3px;
    background: var(--ia-surface-2);
    border-radius: 6px;
    border: 0.5px solid var(--ia-border);
  }
  .del-dw-toggle a {
    padding: 5px 14px;
    color: var(--ia-text-muted, rgba(255,255,255,.55));
    border-radius: 4px;
    font-size: 12.5px;
    text-decoration: none;
  }
  .del-dw-toggle a.is-active {
    background: var(--ia-accent, #BEF264);
    color: var(--ia-accent-text, #0a0a0a);
    font-weight: 600;
  }
  .del-toolbar-right { display: flex; align-items: center; gap: 12px; }

  /* DAY · capacity single column */
  .del-day-timeline {
    background: var(--ia-surface);
    border: 0.5px solid var(--ia-border);
    border-radius: 8px;
    overflow: hidden;
  }
  .del-hour-row {
    display: grid;
    grid-template-columns: 70px 1fr;
    border-bottom: 0.5px solid var(--ia-border);
    min-height: 56px;
  }
  .del-hour-row:last-child { border-bottom: 0; }
  .del-hour-label {
    padding: 10px 14px 10px 18px;
    font-size: 11.5px;
    color: var(--ia-text-dim, rgba(255,255,255,.42));
    border-right: 0.5px solid var(--ia-border);
    font-family: 'JetBrains Mono', ui-monospace, monospace;
    text-align: right;
  }
  .del-hour-content {
    padding: 8px 14px;
    display: flex; flex-direction: column; gap: 6px;
  }

  /* DAY · time-slot multi-resource grid */
  .del-resource-grid {
    background: var(--ia-surface);
    border: 0.5px solid var(--ia-border);
    border-radius: 8px;
    overflow: hidden;
  }
  .del-grid-head, .del-grid-row { display: grid; }
  .del-grid-head {
    border-bottom: 0.5px solid var(--ia-border-strong, rgba(255,255,255,.14));
    background: var(--ia-surface-2);
  }
  .del-grid-head > div {
    padding: 12px 14px;
    font-size: 12px;
    color: var(--ia-text);
    border-right: 0.5px solid var(--ia-border);
    font-weight: 600;
  }
  .del-grid-head > div:first-child { color: var(--ia-text-dim, rgba(255,255,255,.42)); font-weight: 400; }
  .del-grid-head > div:last-child { border-right: 0; }
  .del-grid-head .res-meta { display: block; font-size: 10.5px; color: var(--ia-text-dim, rgba(255,255,255,.42)); font-weight: 400; margin-top: 1px; }
  .del-grid-row {
    border-bottom: 0.5px solid var(--ia-border);
    min-height: 60px;
  }
  .del-grid-row > div {
    border-right: 0.5px solid var(--ia-border);
    padding: 6px;
  }
  .del-grid-row > div:first-child {
    padding: 10px 14px 10px 18px;
    font-size: 11.5px;
    color: var(--ia-text-dim, rgba(255,255,255,.42));
    font-family: 'JetBrains Mono', ui-monospace, monospace;
    text-align: right;
    background: var(--ia-surface-2);
  }
  .del-grid-row > div:last-child { border-right: 0; }

  /* Delivery card (used in capacity day) */
  .del-card {
    display: grid;
    grid-template-columns: 4px 1fr auto;
    gap: 14px;
    align-items: center;
    background: var(--ia-surface-2);
    border: 0.5px solid var(--ia-border);
    border-radius: 4px;
    padding: 10px 14px 10px 0;
    overflow: hidden;
    cursor: pointer;
    transition: border-color .12s;
    color: inherit;
    text-decoration: none;
  }
  .del-card:hover { border-color: var(--ia-border-strong, rgba(255,255,255,.14)); }
  .del-card .stripe { width: 4px; min-height: 50px; align-self: stretch; }
  .del-card.is-pickup .stripe  { background: var(--del-pickup); }
  .del-card.is-dropoff .stripe { background: var(--del-dropoff); }
  .del-card .body { display: grid; gap: 3px; min-width: 0; }
  .del-card .head-row {
    display: flex; align-items: center; gap: 8px;
    font-size: 13px; font-weight: 600;
  }
  .del-tag {
    font-size: 10px; text-transform: uppercase; letter-spacing: .08em;
    padding: 2px 6px; border-radius: 3px; font-weight: 700;
  }
  .del-tag.is-pickup  { color: var(--del-pickup);  background: color-mix(in srgb, var(--ia-info) 12%, transparent); }
  .del-tag.is-dropoff { color: var(--del-dropoff); background: color-mix(in srgb, var(--ia-warn) 12%, transparent); }
  .del-card .meta {
    font-size: 11.5px; color: var(--ia-text-muted, rgba(255,255,255,.55));
    display: flex; align-items: center; gap: 10px; flex-wrap: wrap;
  }
  .del-card .time-col {
    text-align: right;
    font-family: 'JetBrains Mono', ui-monospace, monospace;
    font-size: 12px; color: var(--ia-text-2, rgba(255,255,255,.78));
    padding-right: 4px; min-width: 90px;
  }
  .del-card .time-col .window {
    font-size: 10.5px; color: var(--ia-text-dim, rgba(255,255,255,.42));
    display: block; margin-top: 2px;
  }

  /* Compact slot event used in time-slot grid */
  .del-slot {
    display: block;
    padding: 8px 10px;
    border-radius: 4px;
    font-size: 11.5px;
    margin-bottom: 4px;
    cursor: pointer;
    color: var(--ia-text); text-decoration: none;
  }
  .del-slot:hover { filter: brightness(1.15); }
  .del-slot.is-pickup  { background: color-mix(in srgb, var(--ia-info) 10%, transparent); border-left: 3px solid var(--del-pickup); }
  .del-slot.is-dropoff { background: color-mix(in srgb, var(--ia-warn) 10%, transparent); border-left: 3px solid var(--del-dropoff); }
  .del-slot .name { font-weight: 600; font-size: 12px; }
  .del-slot .sub  { font-size: 10.5px; opacity: .75; margin-top: 1px; }

  /* WEEK */
  .del-week {
    background: var(--ia-surface);
    border: 0.5px solid var(--ia-border);
    border-radius: 8px;
    overflow-x: auto; /* scroll instead of crush */
    display: grid;
    grid-template-columns: repeat(7, minmax(160px, 1fr));
  }
  .del-week-col { border-right: 0.5px solid var(--ia-border); min-height: 480px; }
  .del-week-col:last-child { border-right: 0; }
  .del-week-head {
    padding: 10px 12px;
    border-bottom: 0.5px solid var(--ia-border-strong, rgba(255,255,255,.14));
    background: var(--ia-surface-2);
  }
  .del-week-head .dow {
    font-size: 10.5px; text-transform: uppercase; letter-spacing: .08em;
    color: var(--ia-text-dim, rgba(255,255,255,.42)); font-weight: 600;
  }
  .del-week-head .date {
    font-size: 18px; font-weight: 700; margin-top: 2px;
    color: var(--ia-text);
  }
  .del-week-head.is-today .date { color: var(--ia-link); }
  .del-week-head .count {
    font-size: 10.5px; color: var(--ia-text-dim, rgba(255,255,255,.42));
    margin-top: 4px;
    font-family: 'JetBrains Mono', ui-monospace, monospace;
  }
  .del-week-body { padding: 8px; display: flex; flex-direction: column; gap: 5px; }
  .del-week-card {
    background: var(--ia-surface-2);
    border: 0.5px solid var(--ia-border);
    border-left-width: 3px;
    border-radius: 4px;
    padding: 7px 9px;
    font-size: 11.5px;
    cursor: pointer; text-decoration: none; color: inherit; display: block;
  }
  .del-week-card.is-pickup  { border-left-color: var(--del-pickup); }
  .del-week-card.is-dropoff { border-left-color: var(--del-dropoff); }

  /* completed deliveries: muted + green check badge, matching
     the calendar's completed treatment (.ia-cal-appt.status-completed). */
  .del-card.is-completed,
  .del-week-card.is-completed {
    opacity: .55;
    position: relative;
    padding-right: 24px;
  }
  .del-week-card.is-completed .name {
    text-decoration: line-through;
    text-decoration-thickness: 1px;
    text-decoration-color: var(--ia-text-muted, #6A6A62);
  }
  .del-card.is-completed::after,
  .del-week-card.is-completed::after {
    content: '';
    position: absolute;
    top: 6px;
    right: 6px;
    width: 14px;
    height: 14px;
    border-radius: 50%;
    background: var(--ia-accent) url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='10' height='10' viewBox='0 0 10 10' fill='none'><path d='M2 5l2 2 4-4' stroke='white' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/></svg>") no-repeat center / 9px 9px;
  }
  .del-week-card .time {
    font-family: 'JetBrains Mono', ui-monospace, monospace;
    color: var(--ia-text-dim, rgba(255,255,255,.42));
    font-size: 10.5px; display: block; margin-bottom: 2px;
  }
  .del-week-card .name { font-weight: 600; font-size: 11.5px; color: var(--ia-text); }
  .del-week-card .addr {
    font-size: 10.5px; color: var(--ia-text-muted, rgba(255,255,255,.55));
    margin-top: 2px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
  }

  /* Empty state */
  .del-empty {
    padding: 48px 24px;
    text-align: center;
    color: var(--ia-text-muted, rgba(255,255,255,.55));
    font-size: 13px;
  }
  .del-empty .icon { font-size: 32px; opacity: .35; margin-bottom: 12px; }

  /* Drawer */
  .del-drawer-bg {
    display: none; position: fixed; inset: 0;
    background: rgba(0,0,0,.65); z-index: 200; /* above the bottom tab bar */
  }
  .del-drawer-bg.is-open { display: block; }
  .del-drawer {
    display: none; position: fixed; top: 0; right: 0; bottom: 0;
    width: 520px; max-width: 100vw;
    background: var(--ia-surface);
    border-left: 0.5px solid var(--ia-border-strong, rgba(255,255,255,.14));
    z-index: 201; overflow-y: auto;
  }
  .del-drawer.is-open { display: block; }
  .del-drawer-head {
    padding: 20px 24px 16px;
    border-bottom: 0.5px solid var(--ia-border);
    display: flex; align-items: flex-start; justify-content: space-between;
  }
  .del-drawer-title { font-size: 18px; font-weight: 700; }
  .del-drawer-sub { font-size: 12px; color: var(--ia-text-muted, rgba(255,255,255,.55)); margin-top: 2px; }
  .del-drawer-close {
    width: 28px; height: 28px;
    background: transparent; border: 0;
    color: var(--ia-text-muted, rgba(255,255,255,.55));
    border-radius: 4px; font-size: 14px; cursor: pointer;
  }
  .del-drawer-close:hover { background: rgba(255,255,255,.06); color: var(--ia-text); }
  .del-drawer-body { padding: 18px 24px; }
  /* contact tiles (call / text / email), mirrors the customer page */
  .del-contact-tiles { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-bottom: 18px; }
  .del-ctile { display: flex; flex-direction: column; align-items: center; gap: 4px; background: var(--ia-surface); border: 0.5px solid var(--ia-border); border-radius: 10px; padding: 12px 6px; color: var(--ia-text); text-decoration: none; cursor: pointer; -webkit-tap-highlight-color: transparent; }
  .del-ctile svg { color: var(--ia-link); }
  .del-ctile:active { transform: scale(0.97); }
  .del-ctile-label { font-size: 11px; color: var(--ia-text-muted, rgba(255,255,255,.55)); font-weight: 500; }
  .del-ctile.is-disabled { opacity: .35; pointer-events: none; }
  .del-ctile.is-disabled svg { color: var(--ia-text-muted, rgba(255,255,255,.55)); }
  .del-row { margin-bottom: 16px; }
  .del-row.split { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
  .del-label {
    display: block; font-size: 11px;
    color: var(--ia-text-muted, rgba(255,255,255,.55));
    text-transform: uppercase; letter-spacing: .06em;
    margin-bottom: 6px; font-weight: 600;
  }
  .del-input, .del-select, .del-textarea {
    width: 100%;
    background: var(--ia-surface-2);
    border: 0.5px solid var(--ia-border);
    color: var(--ia-text);
    padding: 9px 12px; border-radius: 4px;
    font-size: 13px; font-family: inherit;
  }
  .del-input:focus, .del-select:focus, .del-textarea:focus {
    outline: none; border-color: var(--ia-accent, #BEF264);
  }
  .del-textarea { resize: vertical; min-height: 60px; }
  /* asset picker */
  .del-assets { display: flex; flex-direction: column; gap: 6px; }
  .del-asset { display: flex; align-items: center; gap: 10px; padding: 9px 11px; background: var(--ia-surface); border: 0.5px solid var(--ia-border); border-radius: 8px; cursor: pointer; font-size: 13px; color: var(--ia-text); }
  .del-asset:hover { border-color: var(--ia-border-strong, rgba(255,255,255,.18)); }
  .del-asset input { accent-color: var(--ia-switch-on); width: 15px; height: 15px; flex: 0 0 auto; margin: 0; }
  .del-asset-name { font-weight: 500; }
  .del-asset-id { color: var(--ia-text-2, rgba(255,255,255,.55)); font-size: 12px; }
  .del-assets-empty { font-size: 12px; color: var(--ia-text-2, rgba(255,255,255,.55)); padding: 4px 2px; }
  /* bike picker */
  .del-assets { display: flex; flex-direction: column; gap: 6px; }
  .del-asset { display: flex; align-items: center; gap: 10px; padding: 9px 11px; background: var(--ia-surface); border: 0.5px solid var(--ia-border); border-radius: 8px; cursor: pointer; font-size: 13px; color: var(--ia-text); }
  .del-asset:hover { border-color: var(--ia-border-strong, rgba(255,255,255,.18)); }
  .del-asset input { accent-color: var(--ia-switch-on); width: 15px; height: 15px; flex: 0 0 auto; margin: 0; }
  .del-asset-name { font-weight: 500; }
  .del-asset-id { color: var(--ia-text-2, rgba(255,255,255,.55)); font-size: 12px; }
  .del-assets-empty { font-size: 12px; color: var(--ia-text-2, rgba(255,255,255,.55)); padding: 4px 2px; }

  /* match customer-search component to drawer input styling */
  .del-drawer .ia-cs,
  .del-drawer .ia-cs-input {
    width: 100%;
    box-sizing: border-box;
  }
  .del-drawer .ia-cs-input {
    background: var(--ia-surface-2);
    border: 0.5px solid var(--ia-border);
    color: var(--ia-text);
    padding: 9px 12px;
    padding-right: 28px;
    border-radius: 4px;
    font-size: 13px;
    font-family: inherit;
  }
  .del-drawer .ia-cs-input:focus {
    outline: none;
    border-color: var(--ia-accent, #BEF264);
  }
  .del-type-toggle { display: flex; gap: 8px; }
  .del-type-tile {
    flex: 1; padding: 14px 12px;
    background: var(--ia-surface-2);
    border: 0.5px solid var(--ia-border);
    border-radius: 4px;
    cursor: pointer; text-align: center;
    transition: all .12s;
  }
  .del-type-tile.is-selected.is-pickup  { border-color: var(--del-pickup);  background: color-mix(in srgb, var(--ia-info) 6%, transparent); }
  .del-type-tile.is-selected.is-dropoff { border-color: var(--del-dropoff); background: color-mix(in srgb, var(--ia-warn) 6%, transparent); }
  .del-type-tile .icon { font-size: 18px; margin-bottom: 4px; }
  .del-type-tile .label { font-size: 12px; font-weight: 600; }
  .del-type-tile .sub { font-size: 10.5px; color: var(--ia-text-muted, rgba(255,255,255,.55)); margin-top: 2px; }
  .del-help { font-size: 11px; color: var(--ia-text-dim, rgba(255,255,255,.42)); margin-top: 4px; }
  .del-error {
    font-size: 11.5px; color: var(--ia-bad);
    background: color-mix(in srgb, var(--ia-bad) 6%, transparent);
    border-left: 2px solid var(--ia-bad);
    padding: 6px 9px;
    margin-top: 6px;
  }
  .del-notify {
    background: color-mix(in srgb, var(--ia-tint) 4%, transparent);
    border: 0.5px solid color-mix(in srgb, var(--ia-tint) 15%, transparent);
    padding: 12px 14px;
    border-radius: 4px;
    display: flex; align-items: flex-start; gap: 10px;
    font-size: 12px;
  }
  .del-notify strong { color: var(--ia-link); }
  .del-drawer-foot {
    padding: 16px 24px;
    border-top: 0.5px solid var(--ia-border);
    display: flex; flex-direction: column; gap: 10px;
    position: sticky; bottom: 0;
    background: var(--ia-surface);
  }
  /* top row: cancel left, action buttons right */
  .del-drawer-foot-row { display: flex; justify-content: space-between; align-items: center; gap: 10px; }
  .del-drawer-foot-right { display: flex; gap: 10px; }
  .del-btn--full { width: 100%; justify-content: center; }
  .del-btn {
    height: 32px; padding: 0 14px;
    border: 0; border-radius: 4px;
    font-size: 12.5px; cursor: pointer;
    display: inline-flex; align-items: center; gap: 6px;
    font-family: inherit;
    white-space: nowrap; /* prevent label wrapping */
    text-decoration: none;
  }
  .del-btn--primary { background: var(--ia-accent, #BEF264); color: var(--ia-accent-text, #0a0a0a); font-weight: 600; }
  .del-btn--primary:hover { filter: brightness(1.08); }
  .del-btn--ghost {
    background: var(--ia-surface);
    color: var(--ia-text-2, rgba(255,255,255,.78));
    border: 0.5px solid var(--ia-border);
  }
  .del-btn--ghost:hover { border-color: var(--ia-border-strong, rgba(255,255,255,.14)); color: var(--ia-text); }
  .del-btn--danger {
    background: transparent; color: var(--ia-bad);
    border: 0.5px solid color-mix(in srgb, var(--ia-bad) 30%, transparent);
  }
  .del-btn--danger:hover { background: color-mix(in srgb, var(--ia-bad) 8%, transparent); }

  /* ===================== =====================
     Deliveries WEEK -> phone route-list (matrix stays on >=768px). */
  @media (max-width: 767px) {
    .del-week { display: block; }

    .del-week-col {
      border-right: 0;
      min-height: 0;
      border-bottom: 0.5px solid var(--ia-border);
      margin-bottom: 2px;
      padding-bottom: 6px;
    }
    .del-week-col:last-child { border-bottom: 0; margin-bottom: 0; }

    /* sticky day header: Dow . date . stop count, inline */
    .del-week-head {
      position: sticky; top: var(--ia-top-h, 0px); z-index: 3;
      display: flex; align-items: baseline; gap: 8px;
      padding: 13px 16px 9px;
      background: var(--ia-bg, #0b0b0b);
      border-bottom: 0.5px solid var(--ia-border);
    }
    .del-week-head .dow {
      font-size: 11px; font-weight: 700; letter-spacing: .6px;
      text-transform: uppercase;
      color: var(--ia-text-dim, rgba(255,255,255,.42));
    }
    .del-week-head .date { font-size: 15px; font-weight: 700; color: var(--ia-text); }
    .del-week-head .count {
      margin-left: auto; font-size: 11.5px; font-weight: 500;
      color: var(--ia-text-muted, rgba(255,255,255,.55));
    }
    .del-week-head.is-today .dow,
    .del-week-head.is-today .date { color: var(--ia-link); }

    .del-week-body { padding: 8px 16px 4px; gap: 8px; }

    /* card -> route row: [time] [name / addr] [type badge] */
    .del-week-card {
      display: grid;
      grid-template-columns: auto 1fr auto;
      grid-template-areas:
        "time name tag"
        "time addr tag";
      align-items: center;
      column-gap: 12px; row-gap: 1px;
      padding: 11px 13px;
      border-radius: 9px;
      border-left-width: 3px;
    }
    .del-week-card .time {
      grid-area: time; align-self: center; display: block;
      margin-bottom: 0; line-height: 1.15;
      font-size: 12px; font-weight: 700; color: var(--ia-text);
    }
    .del-week-card .name {
      grid-area: name; font-size: 14px;
      white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    .del-week-card .addr { grid-area: addr; font-size: 12px; margin-top: 0; }

    /* type badge — text derived from .is-pickup / .is-dropoff, no markup change */
    .del-week-card::after {
      grid-area: tag; align-self: center; justify-self: end;
      content: "Pickup";
      font-size: 9px; font-weight: 800; letter-spacing: .5px; text-transform: uppercase;
      padding: 3px 8px; border-radius: 5px;
      color: var(--del-pickup); background: color-mix(in srgb, var(--ia-info) 14%, transparent);
    }
    .del-week-card.is-dropoff::after {
      content: "Dropoff";
      color: var(--del-dropoff); background: color-mix(in srgb, var(--ia-warn) 14%, transparent);
    }

    /* empty-day placeholder: left-aligned, compact */
    .del-week-body > div { text-align: left !important; padding: 6px 2px 8px !important; }
  }
  /* =================== end patch-352 block =================== */

  /* ===================== =====================
     Deliveries toolbar -> no phone overflow (day + week share it). */
  @media (max-width: 767px) {
    /* action cluster: wrap instead of running off-screen */
    .del-toolbar-right { width: 100%; flex-wrap: wrap; gap: 8px; }
    .del-toolbar-right .del-dw-toggle { flex: 0 0 auto; }
    .del-toolbar-right .del-btn { flex: 1 1 auto; justify-content: center; }

    /* date range drops to its own line; arrows + This week stay paired */
    .del-day-nav { width: 100%; flex-wrap: wrap; row-gap: 4px; }
    .del-day-nav .date-label {
      min-width: 0;
      flex: 1 1 100%;
      order: 5;
      font-size: 14px;
    }
  }
  /* =================== end patch-353 block =================== */

  /* ===================== =====================
     Deliveries toolbar matches the calendar: Day/Week toggle + date nav on one
     row (compact toggle, nav fills); Pickup/Dropoff full-width below on phones.
     Supersedes the patch-353 .del-day-nav / .date-label rules (markup moved). */
  .del-toolbar-nav { display: flex; align-items: center; gap: 12px; }
  @media (max-width: 767px) {
    .del-toolbar-nav { width: 100%; gap: 8px; }
    .del-dw-toggle { flex: 0 0 auto; }
    .del-day-nav { width: auto; flex: 1 1 auto; min-width: 0; flex-wrap: nowrap; }
    .del-today-btn { flex: 1 1 auto; justify-content: center; }
    .del-toolbar-right { width: 100%; flex-wrap: wrap; gap: 8px; }
    .del-toolbar-right .del-btn { flex: 1 1 auto; justify-content: center; }
  }

  /* pickup/dropoff drawer phone layout. Footer was
     overflowing (up to 4 action buttons in a no-wrap row) and sat under the
     bottom tab bar (drawer z-index now clears the nav). */
  @media (max-width: 600px) {
    .del-drawer-head { padding: 16px 16px 14px; }
    .del-drawer-body { padding: 16px; }
    .del-drawer-foot { padding: 14px 16px calc(14px + env(safe-area-inset-bottom, 0px)); }
    .del-row.split { grid-template-columns: 1fr; }
    .del-drawer-foot-row { flex-wrap: wrap; gap: 8px; }
    #del-foot-left { width: 100%; }
    #del-foot-left > .del-btn { width: 100%; }
    .del-drawer-foot-right { flex: 1 1 100%; flex-wrap: wrap; gap: 8px; }
    .del-drawer-foot-right > .del-btn { flex: 1 1 calc(50% - 4px); justify-content: center; }
  }

  /* ===================== =====================
     Completed stops on the phone route-list: green check in the type-tag slot,
     overriding patch-352's Pickup/Dropoff badge for both types. */
  @media (max-width: 767px) {
    .del-week-card.is-completed { padding-right: 13px; }
    .del-week-card.is-completed::after {
      grid-area: tag;
      align-self: center;
      justify-self: end;
      position: static;
      top: auto;
      right: auto;
      content: '';
      width: 18px;
      height: 18px;
      padding: 0;
      border-radius: 50%;
      background: var(--ia-accent) url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='10' height='10' viewBox='0 0 10 10' fill='none'><path d='M2 5l2 2 4-4' stroke='white' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/></svg>") no-repeat center / 11px 11px;
    }
  }
  /* =================== end patch-398 block =================== */
</style>
<style>
  /* MARKER-ROUTE-WINDOWS-REWORK: windows on the week and day views */
  .pd-win{display:block;width:100%;box-sizing:border-box;padding:9px 10px;border-radius:10px;background:var(--ia-surface-2);border:.5px solid var(--ia-border);cursor:pointer;text-align:left;font:inherit;color:var(--ia-text)}
  .pd-win:hover{border-color:var(--ia-border-strong,var(--ia-text-muted))}
  .pd-win:focus-visible{outline:2px solid var(--ia-accent);outline-offset:1px}
  .pd-win-h{display:flex;justify-content:space-between;align-items:baseline;gap:6px}
  .pd-win-h b{font-size:12px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
  .pd-win-h span{font:500 10.5px var(--ia-font-mono,ui-monospace,monospace);color:var(--ia-text-muted);white-space:nowrap}
  .pd-win.full .pd-win-h span{color:var(--ia-text)}
  .pd-win .del-week-card{margin-top:5px}
  .pd-win.extra{border-style:dashed;border-color:var(--ia-accent)}
  .pd-dots{display:flex;gap:3px;margin:6px 0 1px}
  .pd-dots i{flex:1;max-width:26px;height:4px;border-radius:99px;background:color-mix(in srgb,var(--ia-text) 14%,transparent)}
  .pd-dots i.on{background:var(--ia-accent)}
  .pd-tag{display:inline-block;font-style:normal;font-size:9.5px;font-weight:600;letter-spacing:.04em;color:var(--ia-link);margin-top:4px}
  .pd-add{width:100%;padding:7px;border-radius:9px;border:.5px dashed var(--ia-border-strong,var(--ia-border));background:none;color:var(--ia-text-muted);font:inherit;font-size:11.5px;cursor:pointer}
  .pd-add:hover{color:var(--ia-text);border-color:var(--ia-text-muted)}
  .pd-other{font-size:10px;letter-spacing:.08em;text-transform:uppercase;color:var(--ia-text-muted);padding:6px 2px 0}
  .pd-closed{display:grid;justify-items:center;gap:3px;padding:26px 6px;border-radius:10px;font-size:11px;color:var(--ia-text-muted);background:repeating-linear-gradient(45deg,transparent 0 8px,color-mix(in srgb,var(--ia-text) 5%,transparent) 8px 16px)}
  .pd-closed b{font-size:12.5px;color:var(--ia-text)}
  .pd-link{border:0;background:none;padding:0;font:inherit;font-size:12px;color:var(--ia-link);cursor:pointer}
  .pd-daybar{display:flex;align-items:baseline;gap:10px;margin:14px 0 10px}
  .pd-daybar b{font-size:15px;font-weight:600}
  .pd-daybar span{font-size:12px;color:var(--ia-text-muted)}
  .pd-day{display:grid;gap:22px;max-width:860px}
  .pd-grp-h{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:10px 2px;border-bottom:.5px solid var(--ia-border-strong,var(--ia-border))}
  .pd-grp-h b{font-size:14px;font-weight:600;margin-right:8px}
  .pd-grp.extra .pd-grp-h{border-bottom-style:dashed;border-bottom-color:var(--ia-accent)}
  .pd-grp-r{display:flex;align-items:center;gap:12px;font:500 11.5px var(--ia-font-mono,ui-monospace,monospace);color:var(--ia-text-muted)}
  .pd-grp-r .pd-dots{width:84px;margin:0}
  .pd-grp-r .pd-link{font-family:inherit}
  .pd-grp-b{padding:10px 0 6px;display:flex;flex-direction:column;gap:6px}
  .pd-slot{padding:9px;border-radius:9px;border:.5px dashed var(--ia-border-strong,var(--ia-border));background:none;color:var(--ia-text-muted);font:inherit;font-size:12px;cursor:pointer;text-align:left}
  .pd-slot:hover{color:var(--ia-text)}
  @media (max-width:640px){.pd-grp-h{flex-wrap:wrap}}
</style>
@endpush

@section('content')
@php
  $tz       = $tenant->timezone ?? config('app.timezone', 'UTC');
  $today    = \Carbon\Carbon::now($tz)->startOfDay();
  $isToday  = $date->copy()->setTimezone($tz)->startOfDay()->equalTo($today);

  // what notification channels will fire on save?
  $notifyEmail = $tenant->notificationEnabled('delivery_scheduled_email');
  $notifySms   = $tenant->notificationEnabled('delivery_scheduled_sms');

  // auto-fit day-view hour range
  // Default to 8am–6pm. If deliveries exist outside that, expand to cover them.
  $openHour  = 8;
  $closeHour = 18;
  if ($view === 'day' && $deliveries->isNotEmpty()) {
    $earliestHour = 23;
    $latestHour   = 0;
    foreach ($deliveries as $d) {
      $local = $d->scheduled_at->copy()->setTimezone($tz);
      $startH = (int) $local->format('G');
      $endH   = (int) $local->copy()->addMinutes($d->window_minutes ?: 30)->format('G');
      if ($startH < $earliestHour) $earliestHour = $startH;
      if ($endH   > $latestHour)   $latestHour   = $endH;
    }
    $openHour  = min($openHour,  $earliestHour);
    $closeHour = max($closeHour, $latestHour + 1);
    // Safety clamp 0–24
    $openHour  = max(0, min(23, $openHour));
    $closeHour = max($openHour + 1, min(24, $closeHour));
  }

  // Group day-view deliveries by hour (for capacity mode).
  $byHour = [];
  for ($h = $openHour; $h < $closeHour; $h++) $byHour[$h] = [];
  if ($view === 'day' && !$is_timeslot) {
    foreach ($deliveries as $d) {
      $h = (int) $d->scheduled_at->copy()->setTimezone($tz)->format('G');
      if (isset($byHour[$h])) $byHour[$h][] = $d;
    }
  }

  // For week view: prev/next week date strings.
  if ($view === 'week') {
    $weekStart = $date->copy()->setTimezone($tz)->startOfWeek(\Carbon\Carbon::MONDAY);
    $weekEnd   = $weekStart->copy()->addDays(6);
    $prevDate  = $weekStart->copy()->subWeek()->toDateString();
    $nextDate  = $weekStart->copy()->addWeek()->toDateString();
  } else {
    $prevDate = $date->copy()->subDay()->toDateString();
    $nextDate = $date->copy()->addDay()->toDateString();
  }
@endphp

<div class="ia-page-head">
  <div class="ia-page-head-left">
    <h1 class="ia-page-title">Schedule</h1>
    <p class="ia-page-subtitle">
      Deliveries ·
      @if($view === 'week')
        Week of {{ $weekStart->format('M j') }} – {{ $weekEnd->format('M j, Y') }}
      @else
        {{ $date->format('l, F j, Y') }}
      @endif
    </p>
  </div>
</div>

{{-- Schedule tabs right under the header, as on Calendar and Appointments --}}
<x-tenant.schedule-tabs active="deliveries" />

<div class="del-toolbar">
  {{-- toggle + date nav grouped (matches calendar); actions full-width on phones --}}
  <div class="del-toolbar-nav">
    <div class="del-dw-toggle">
      <a href="?view=day&date={{ $date->toDateString() }}" class="{{ $view === 'day' ? 'is-active' : '' }}">Day</a>
      <a href="?view=week&date={{ $date->toDateString() }}" class="{{ $view === 'week' ? 'is-active' : '' }}">Week</a>
    </div>
    <div class="del-day-nav">
      <a class="del-icon-btn" href="?view={{ $view }}&date={{ $prevDate }}" title="Previous">‹</a>
      <a class="del-today-btn" href="?view={{ $view }}">{{ $view === 'week' ? 'This week' : 'Today' }}</a>
      <a class="del-icon-btn" href="?view={{ $view }}&date={{ $nextDate }}" title="Next">›</a>
    </div>
  </div>
  <div class="del-toolbar-right">
    @if($view === 'day')
      <a class="del-btn del-btn--ghost" href="{{ route('tenant.deliveries.slips') }}?date={{ $date->toDateString() }}" target="_blank" rel="noopener">&#9113; Print slips</a>
      @php $pdKey = $date->copy()->setTimezone($tz)->toDateString(); $pdL = $windowLayout[$pdKey] ?? null; @endphp
      @if($pdKey >= $todayKey)
        @if($pdL && $pdL['closed'])
          <button type="button" class="del-btn del-btn--ghost" onclick="rwReopen('{{ $pdL['closed'] }}')">Reopen this day</button>
        @else
          <button type="button" class="del-btn del-btn--ghost" data-rw-add
                  data-rw="{{ json_encode(['date' => $pdKey, 'dow' => \Carbon\Carbon::parse($pdKey)->isoWeekday(), 'from' => 'calendar']) }}">+ Window</button>
          <button type="button" class="del-btn del-btn--ghost" onclick="rwCloseDay('{{ $pdKey }}', {{ json_encode(\Carbon\Carbon::parse($pdKey)->format('l, M j')) }})">Close this day</button>
        @endif
      @endif
    @endif
    <button type="button" class="del-btn del-btn--ghost" onclick="delOpenCreate('pickup')">+ Pickup</button>
    <button type="button" class="del-btn del-btn--primary" onclick="delOpenCreate('dropoff')">+ Dropoff</button>
  </div>
</div>


{{-- ===========================================================
     VIEW: DAY · capacity mode (single column)
     =========================================================== --}}
@if($view === 'day' && !$is_timeslot && ($hasWindows || ($pdL['closed'] ?? null)))
  @php
    $pdHm = fn ($t) => substr((string) $t, 0, 5);
    $pdName = fn ($d) => trim(($d->customer->first_name ?? '') . ' ' . ($d->customer->last_name ?? '')) ?: 'Customer';
  @endphp
  <div class="pd-daybar">
    @if($pdL['closed'])<b>Closed</b><span>No windows run this day.</span>
    @elseif($pdL['cap'])<b>{{ $pdL['booked'] }} of {{ $pdL['cap'] }} stops</b><span>{{ \Carbon\Carbon::parse($pdKey)->format('l') }}</span>
    @else<b>No windows</b><span>Add one with + Window.</span>@endif
  </div>
  <div class="pd-day">
    @foreach($pdL['windows'] as $r)
      @php
        $w = $r['w']; $left = max(0, $w->max_stops - $r['booked']);
        $pdW = ['id' => (string) $w->id, 's' => $pdHm($w->starts_at), 'e' => $pdHm($w->ends_at), 'cap' => $w->max_stops, 'name' => $w->name,
                'oneDate' => $w->isOneDate(), 'date' => $pdKey, 'dow' => \Carbon\Carbon::parse($pdKey)->isoWeekday(),
                'days' => array_map('intval', $w->days ?? []), 'book' => (bool) $w->customers_can_book, 'from' => 'calendar'];
      @endphp
      <section class="pd-grp {{ $w->isOneDate() ? 'extra' : '' }}">
        <header class="pd-grp-h">
          <div><b>{{ $w->name ?: \App\Models\Tenant\TenantRouteWindow::autoLabel($pdHm($w->starts_at), $pdHm($w->ends_at)) }}</b>@if($w->isOneDate())<em class="pd-tag">This date only</em>@endif @if(! $w->customers_can_book)<em class="pd-tag" style="color:var(--ia-text-muted)">Staff only</em>@endif</div>
          <div class="pd-grp-r">
            <span class="pd-dots" aria-hidden="true">@for($k = 0; $k < $w->max_stops; $k++)<i class="{{ $k < $r['booked'] ? 'on' : '' }}"></i>@endfor</span>
            <span>{{ $r['booked'] }} of {{ $w->max_stops }}</span>
            @if($pdKey >= $todayKey)<button type="button" class="pd-link" data-rw-open data-rw="{{ json_encode($pdW) }}">Edit</button>@endif
          </div>
        </header>
        <div class="pd-grp-b">
          @foreach($r['stops'] as $d)
            <a class="del-card is-{{ $d->type }} {{ $d->status === 'completed' ? 'is-completed' : '' }}" href="#" onclick="delOpenEdit({{ json_encode((string) $d->id) }}); return false;">
              <div class="stripe"></div>
              <div class="body">
                <div class="head-row"><span class="del-tag is-{{ $d->type }}">{{ ucfirst($d->type) }}</span>{{ $pdName($d) }}</div>
                <div class="meta">@if($d->address)<span>{{ $d->address }}</span>@endif @if($d->notes)<span style="opacity:.7">"{{ \Illuminate\Support\Str::limit($d->notes, 60) }}"</span>@endif</div>
              </div>
              <div class="time-col">{{ $d->scheduled_at->copy()->setTimezone($tz)->format('g:i A') }}</div>
            </a>
          @endforeach
          @if($left > 0 && $pdKey >= $todayKey)
            <button type="button" class="pd-slot" onclick="delOpenCreate('pickup', '{{ $pdKey }}', '{{ $pdHm($w->starts_at) }}')">{{ $left }} open · add a stop</button>
          @endif
        </div>
      </section>
    @endforeach
    @if(! empty($pdL['other']))
      <section class="pd-grp">
        <header class="pd-grp-h"><div><b>Outside windows</b></div>
          <div class="pd-grp-r"><button type="button" class="ia-tip" aria-label="What this is">i</button><span class="ia-tip-text" hidden>Stops booked at a time no window covers. They don't use any window's stops.</span></div></header>
        <div class="pd-grp-b">
          @foreach($pdL['other'] as $d)
            <a class="del-card is-{{ $d->type }} {{ $d->status === 'completed' ? 'is-completed' : '' }}" href="#" onclick="delOpenEdit({{ json_encode((string) $d->id) }}); return false;">
              <div class="stripe"></div>
              <div class="body">
                <div class="head-row"><span class="del-tag is-{{ $d->type }}">{{ ucfirst($d->type) }}</span>{{ $pdName($d) }}</div>
                <div class="meta">@if($d->address)<span>{{ $d->address }}</span>@endif</div>
              </div>
              <div class="time-col">{{ $d->scheduled_at->copy()->setTimezone($tz)->format('g:i A') }}</div>
            </a>
          @endforeach
        </div>
      </section>
    @endif
  </div>

@elseif($view === 'day' && !$is_timeslot)
  <div class="del-day-timeline">
    @for($h = $openHour; $h < $closeHour; $h++)
      @php
        $label = $h === 0 ? '12 AM' : ($h === 12 ? '12 PM' : ($h < 12 ? $h . ' AM' : ($h - 12) . ' PM'));
      @endphp
      <div class="del-hour-row">
        <div class="del-hour-label">{{ $label }}</div>
        <div class="del-hour-content">
          @foreach($byHour[$h] as $d)
            <a class="del-card is-{{ $d->type }} {{ $d->status === 'completed' ? 'is-completed' : '' }}"
               href="#" onclick="delOpenEdit({{ json_encode((string) $d->id) }}); return false;">
              <div class="stripe"></div>
              <div class="body">
                <div class="head-row">
                  <span class="del-tag is-{{ $d->type }}">{{ ucfirst($d->type) }}</span>
                  {{ trim(($d->customer->first_name ?? '') . ' ' . ($d->customer->last_name ?? '')) ?: 'Customer' }}
                </div>
                <div class="meta">
                  @if($d->address)<span>{{ $d->address }}</span>@endif
                  @if($d->notes)<span style="opacity:.7">"{{ \Illuminate\Support\Str::limit($d->notes, 60) }}"</span>@endif
                </div>
              </div>
              <div class="time-col">
                {{ $d->scheduled_at->copy()->setTimezone($tz)->format('g:i A') }}
                <span class="window">
                  {{ $d->scheduled_at->copy()->setTimezone($tz)->format('g:i') }}
                  –
                  {{ $d->scheduled_at->copy()->setTimezone($tz)->addMinutes($d->window_minutes)->format('g:i A') }}
                </span>
              </div>
            </a>
          @endforeach
        </div>
      </div>
    @endfor
  </div>

{{-- ===========================================================
     VIEW: DAY · time-slot mode (resource columns)
     =========================================================== --}}
@elseif($view === 'day' && $is_timeslot)
  @if($resources->isEmpty())
    <div class="del-empty" style="background:var(--ia-surface); border:0.5px dashed var(--ia-border); border-radius:8px;">
      <div class="icon">🚚</div>
      <div style="font-size:14px; color:var(--ia-text); font-weight:600; margin-bottom: 6px;">No delivery resources yet</div>
      <div style="max-width: 420px; margin: 0 auto;">
        Add at least one delivery resource (a vehicle, driver lane, or in-shop drop slot) to start scheduling.
      </div>
      <a href="{{ route('tenant.deliveries.resources.index') }}"
         style="display: inline-flex; margin-top: 14px; gap: 6px; padding: 9px 14px; background: color-mix(in srgb, var(--ia-tint) 8%, transparent); color: var(--ia-link); border: 0.5px solid color-mix(in srgb, var(--ia-tint) 20%, transparent); border-radius: 6px; font-size: 12.5px; font-weight: 600; text-decoration: none;">
        Set up delivery resources &rarr;
      </a>
    </div>
  @else
    @php
      $cols = '70px ' . str_repeat('1fr ', $resources->count());
      // Group deliveries by (resource_id, hour)
      $byResHour = [];
      foreach ($resources as $res) {
        $byResHour[$res->id] = [];
        for ($h = $openHour; $h < $closeHour; $h++) $byResHour[$res->id][$h] = [];
      }
      $byResHour['unassigned'] = [];
      for ($h = $openHour; $h < $closeHour; $h++) $byResHour['unassigned'][$h] = [];
      foreach ($deliveries as $d) {
        $h = (int) $d->scheduled_at->copy()->setTimezone($tz)->format('G');
        $rid = $d->delivery_resource_id ?: 'unassigned';
        if (isset($byResHour[$rid][$h])) $byResHour[$rid][$h][] = $d;
      }
    @endphp
    <div class="del-resource-grid">
      <div class="del-grid-head" style="grid-template-columns: {{ $cols }};">
        <div></div>
        @foreach($resources as $res)
          <div>
            <span style="display:inline-block; width:8px; height:8px; border-radius:50%; background: {{ $res->color_hex }}; margin-right:6px; vertical-align:middle;"></span>
            {{ $res->name }}
            @if($res->subtitle)<span class="res-meta">{{ $res->subtitle }}</span>@endif
          </div>
        @endforeach
      </div>
      @for($h = $openHour; $h < $closeHour; $h++)
        @php
          $label = $h === 0 ? '12 AM' : ($h === 12 ? '12 PM' : ($h < 12 ? $h . ' AM' : ($h - 12) . ' PM'));
        @endphp
        <div class="del-grid-row" style="grid-template-columns: {{ $cols }};">
          <div>{{ $label }}</div>
          @foreach($resources as $res)
            <div>
              @foreach($byResHour[$res->id][$h] as $d)
                <a class="del-slot is-{{ $d->type }}"
                   href="#" onclick="delOpenEdit({{ json_encode((string) $d->id) }}); return false;">
                  <div class="name">
                    {{ $d->scheduled_at->copy()->setTimezone($tz)->format('g:i') }}
                    · {{ ucfirst($d->type) }}
                  </div>
                  <div class="sub">{{ trim(($d->customer->first_name ?? '') . ' ' . ($d->customer->last_name ?? '')) ?: 'Customer' }}</div>
                </a>
              @endforeach
            </div>
          @endforeach
        </div>
      @endfor
    </div>
    @if(!empty($byResHour['unassigned']) && collect($byResHour['unassigned'])->flatten()->count())
      <div style="margin-top: 14px; padding: 12px 14px; background: var(--ia-surface); border: 0.5px dashed var(--ia-border); border-radius: 6px; font-size: 12px; color: var(--ia-text-muted, rgba(255,255,255,.55));">
        <strong>{{ collect($byResHour['unassigned'])->flatten()->count() }} unassigned</strong> delivery(s) today &mdash; click them in the column above to assign.
      </div>
    @endif
  @endif

{{-- ===========================================================
     VIEW: WEEK (both modes — 7-column chronological)
     =========================================================== --}}
@else
  <div class="del-week">
    @php $i = 0; @endphp
    @foreach($days as $dayKey => $dayDeliveries)
      @php
        // the key is a shop-local date: read it in the shop's zone (parsed as UTC, US shops lit tomorrow as today)
        $dayDate = \Carbon\Carbon::parse($dayKey, $tz);
        $isThatToday = $dayDate->isSameDay($today);
        $i++;
      @endphp
      @php
        $wkL = $windowLayout[$dayKey] ?? ['closed' => null, 'windows' => [], 'other' => $dayDeliveries->all(), 'booked' => 0, 'cap' => 0];
        $wkFuture = $dayKey >= $todayKey;
        $wkHm = fn ($t) => substr((string) $t, 0, 5);
        $wkName = fn ($d) => trim(($d->customer->first_name ?? '') . ' ' . ($d->customer->last_name ?? '')) ?: 'Customer';
      @endphp
      <div class="del-week-col">
        <div class="del-week-head {{ $isThatToday ? 'is-today' : '' }}">
          <div class="dow">{{ $dayDate->format('D') }}</div>
          <div class="date">{{ $dayDate->format('j') }}</div>
          <div class="count">
            @if($wkL['closed']) Closed
            @elseif($wkL['cap']) {{ $wkL['booked'] }} of {{ $wkL['cap'] }} stops
            @else {{ $dayDeliveries->count() }} {{ \Illuminate\Support\Str::plural('stop', $dayDeliveries->count()) }}
            @endif
          </div>
        </div>
        <div class="del-week-body">
          @if($wkL['closed'])
            <div class="pd-closed"><b>Closed</b><span>this date only</span>@if($wkFuture)<button type="button" class="pd-link" onclick="rwReopen('{{ $wkL['closed'] }}')">Reopen</button>@endif</div>
          @endif
          @foreach($wkL['windows'] as $r)
            @php
              $w = $r['w'];
              $wkW = ['id' => (string) $w->id, 's' => $wkHm($w->starts_at), 'e' => $wkHm($w->ends_at), 'cap' => $w->max_stops, 'name' => $w->name,
                      'oneDate' => $w->isOneDate(), 'date' => $dayKey, 'dow' => $dayDate->isoWeekday(),
                      'days' => array_map('intval', $w->days ?? []), 'book' => (bool) $w->customers_can_book, 'from' => 'calendar'];
            @endphp
            <div class="pd-win {{ $r['booked'] >= $w->max_stops ? 'full' : '' }} {{ $w->isOneDate() ? 'extra' : '' }}"
                 @if($wkFuture) data-rw-open data-rw="{{ json_encode($wkW) }}" tabindex="0" role="button" aria-label="Edit window" @endif>
              <div class="pd-win-h"><b>{{ $w->name ?: \App\Models\Tenant\TenantRouteWindow::autoLabel($wkHm($w->starts_at), $wkHm($w->ends_at)) }}</b><span>{{ $r['booked'] }} of {{ $w->max_stops }}</span></div>
              <span class="pd-dots" aria-hidden="true">@for($k = 0; $k < $w->max_stops; $k++)<i class="{{ $k < $r['booked'] ? 'on' : '' }}"></i>@endfor</span>
              @if($w->isOneDate())<em class="pd-tag">This date only</em>@endif
              @if(! $w->customers_can_book)<em class="pd-tag" style="color:var(--ia-text-muted)">Staff only</em>@endif
              @foreach($r['stops'] as $d)
                <a class="del-week-card is-{{ $d->type }} {{ $d->status === 'completed' ? 'is-completed' : '' }}" data-rw-stop
                   href="#" onclick="delOpenEdit({{ json_encode((string) $d->id) }}); return false;">
                  <span class="time">{{ $d->scheduled_at->copy()->setTimezone($tz)->format('g:i A') }}@if($is_timeslot && $d->deliveryResource) · {{ $d->deliveryResource->name }}@endif</span>
                  <span class="name">{{ $wkName($d) }}</span>
                  @if($d->address)<span class="addr">{{ $d->address }}</span>@endif
                </a>
              @endforeach
            </div>
          @endforeach
          @if(! empty($wkL['other']) && ! empty($wkL['windows']))<div class="pd-other">Outside windows</div>@endif
          @foreach($wkL['other'] as $d)
            <a class="del-week-card is-{{ $d->type }} {{ $d->status === 'completed' ? 'is-completed' : '' }}"
               href="#" onclick="delOpenEdit({{ json_encode((string) $d->id) }}); return false;">
              <span class="time">{{ $d->scheduled_at->copy()->setTimezone($tz)->format('g:i A') }}@if($is_timeslot && $d->deliveryResource) · {{ $d->deliveryResource->name }}@endif</span>
              <span class="name">{{ $wkName($d) }}</span>
              @if($d->address)<span class="addr">{{ $d->address }}</span>@endif
            </a>
          @endforeach
          @if(empty($wkL['windows']) && empty($wkL['other']) && ! $wkL['closed'])
            <div style="padding:14px 6px; font-size:11px; text-align:center; color: var(--ia-text-dim, rgba(255,255,255,.42));">&mdash;</div>
          @endif
          @if($wkFuture && ! $wkL['closed'])
            <button type="button" class="pd-add" data-rw-add data-rw="{{ json_encode(['date' => $dayKey, 'dow' => $dayDate->isoWeekday(), 'from' => 'calendar']) }}">+ Window</button>
          @endif
        </div>
      </div>
    @endforeach
  </div>
@endif

{{-- ===========================================================
     DRAWER (create + edit)
     =========================================================== --}}
<div class="del-drawer-bg" id="del-drawer-bg" onclick="delCloseDrawer()"></div>
<div class="del-drawer" id="del-drawer">
  <form method="POST" id="del-form" action="{{ route('tenant.deliveries.store') }}">
    @csrf
    <input type="hidden" name="_method" value="POST" id="del-form-method">
    <input type="hidden" name="type" value="pickup" id="del-form-type">

    <div class="del-drawer-head">
      <div>
        <div class="del-drawer-title" id="del-drawer-title">New pickup</div>
        <div class="del-drawer-sub" id="del-drawer-sub">Schedule a private pickup or dropoff.</div>
      </div>
      <button type="button" class="del-drawer-close" onclick="delCloseDrawer()">✕</button>
    </div>

    <div class="del-drawer-body">

      {{-- contact the delivery customer (call / text / email) --}}
      <div class="del-contact-tiles" id="del-contact-tiles" style="display:none">
        <a href="#" class="del-ctile is-disabled" id="del-ctile-call">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
          <span class="del-ctile-label">Call</span>
        </a>
        <a href="#" class="del-ctile is-disabled" id="del-ctile-text">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
          <span class="del-ctile-label">Text</span>
        </a>
        <a href="#" class="del-ctile is-disabled" id="del-ctile-email">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
          <span class="del-ctile-label">Email</span>
        </a>
      </div>

      {{-- Type --}}
      <div class="del-row">
        <label class="del-label">Type</label>
        <div class="del-type-toggle">
          <div class="del-type-tile is-pickup is-selected" id="del-tile-pickup" onclick="delSelectType('pickup')">
            <div class="icon" style="color: var(--del-pickup);">→</div>
            <div class="label">Pickup</div>
            <div class="sub">{{ ucfirst(tenant()->asset_label_singular ?: 'item') }} to shop</div>
          </div>
          <div class="del-type-tile is-dropoff" id="del-tile-dropoff" onclick="delSelectType('dropoff')">
            <div class="icon" style="color: var(--del-dropoff);">←</div>
            <div class="label">Dropoff</div>
            <div class="sub">Shop to customer</div>
          </div>
        </div>
      </div>

      {{-- Customer — using shared customer-search component --}}
      <div class="del-row">
        <label class="del-label">Customer</label>
        <x-tenant.customer-search name="customer_id" required />
        @error('customer_id')<div class="del-error">{{ $message }}</div>@enderror
      </div>

      {{-- Bikes on this run --}}
      <div class="del-row" id="del-assets-row" style="display:none;">
        <label class="del-label">{{ ucfirst(tenant()->asset_label_plural ?: 'items') }} on this run</label>
        <div id="del-assets" class="del-assets"></div>
        <div id="del-assets-empty" class="del-assets-empty" style="display:none;">No saved {{ tenant()->asset_label_plural ?: 'items' }} for this customer.</div>
      </div>

      {{-- Date + start time --}}
      <div class="del-row split">
        <div>
          <label class="del-label">Date</label>
          <input type="date" name="date_part" class="del-input" id="del-date" required>
        </div>
        <div>
          <label class="del-label">Start time</label>
          <input type="time" name="time_part" class="del-input" id="del-time" required>
        </div>
      </div>

      {{-- Hidden combined scheduled_at, set by JS on submit --}}
      <input type="hidden" name="scheduled_at" id="del-scheduled-at">

      {{-- Window --}}
      <div class="del-row">
        <label class="del-label">Window</label>
        {{-- :id is required for getElementById('del-window') --}}
        <x-tenant.searchable-select name="window_minutes" :searchable="false"
          :id="'del-window'"
          :options="['15' => '15 min window', '30' => '30 min window', '60' => '60 min window', '120' => '2 hour window']"
          selected="30" any="30 min window" noun="windows" />
      </div>

      {{-- Address — manual entry, no autofill --}}
      <div class="del-row">
        <label class="del-label">Address</label>
        <input type="text" name="address" class="del-input" id="del-address" placeholder="123 Main St, Spokane, WA 99201">
      </div>

      {{-- Delivery resource (time-slot only) --}}
      @if($is_timeslot && $resources->isNotEmpty())
        <div class="del-row">
          <label class="del-label">Delivery resource</label>
          @php
            $sselRes = [];
            foreach ($resources as $res) {
                $sselRes[$res->id] = $res->name . ($res->subtitle ? ' — ' . $res->subtitle : '');
            }
          @endphp
          <x-tenant.searchable-select name="delivery_resource_id" :options="$sselRes"
            selected="" any="Unassigned" noun="resources"
            :searchable="count($sselRes) >= 12" />
          @error('delivery_resource_id')<div class="del-error">{{ $message }}</div>@enderror
        </div>
      @endif

      {{-- Notes --}}
      <div class="del-row">
        <label class="del-label">Notes</label>
        <textarea name="notes" class="del-textarea" id="del-notes" placeholder="Gate code, dog warning, where to leave the {{ tenant()->asset_label_singular ?: 'item' }}…"></textarea>
      </div>

      {{-- Notify banner --}}
      @php
        $channelLabels = [];
        if ($notifyEmail) $channelLabels[] = 'email';
        if ($notifySms)   $channelLabels[] = 'SMS';
      @endphp
      @if(count($channelLabels) > 0)
        <div class="del-notify">
          <div>
            <strong>Notify by {{ implode(' + ', $channelLabels) }}?</strong>
            <div style="color: var(--ia-text-2, rgba(255,255,255,.78)); margin-top: 2px;">
              Click <em>Save</em> to schedule silently, or <em>Save &amp; notify</em> to send the customer details now.
              <a href="{{ route('tenant.settings.index') }}#notifications" style="color: var(--ia-link);">Change channels in settings</a>.
            </div>
          </div>
        </div>
      @else
        <div class="del-notify" style="background: color-mix(in srgb, var(--ia-bad) 4%, transparent); border-color: color-mix(in srgb, var(--ia-bad) 15%, transparent);">
          <div>
            <strong style="color: var(--ia-bad);">Notifications are off</strong>
            <div style="color: var(--ia-text-2, rgba(255,255,255,.78)); margin-top: 2px;">
              <em>Save &amp; notify</em> won't send anything because both channels are off.
              <a href="{{ route('tenant.settings.index') }}#notifications" style="color: var(--ia-link);">Enable in settings</a>.
            </div>
          </div>
        </div>
      @endif

    </div>

    {{-- two-row footer for cleaner spacing --}}
    <div class="del-drawer-foot">
      <div class="del-drawer-foot-row">
        <div id="del-foot-left">
          <button type="button" class="del-btn del-btn--danger" id="del-cancel-btn" style="display:none;" onclick="delCancel()">Cancel</button>
        </div>
        <div class="del-drawer-foot-right">
          <button type="button" class="del-btn del-btn--ghost" id="del-print-btn" style="display:none;" onclick="delPrintSlip()">&#9113; Print</button>
          <button type="button" class="del-btn del-btn--ghost" onclick="delCloseDrawer()">Close</button>
          {{-- hidden notify flag, set by the two save buttons --}}
          <input type="hidden" name="notify" id="del-notify-flag" value="0">
          <button type="submit" class="del-btn del-btn--ghost"   id="del-save-btn"        onclick="return delPrepSubmit(false)">Save</button>
          <button type="submit" class="del-btn del-btn--primary" id="del-save-notify-btn" onclick="return delPrepSubmit(true)">Save &amp; notify</button>
        </div>
      </div>
      <button type="button" class="del-btn del-btn--ghost del-btn--full" id="del-complete-btn" style="display:none;" onclick="delComplete()">Complete</button>
    </div>

  </form>
</div>

@include('tenant.route-windows._panel', ['rwRoutes' => 'deliveries.windows'])

{{-- Deliveries seed for client-side edit lookups --}}
@php
  $deliveriesForJs = [];
  $iterDeliveries = $view === 'day' ? $deliveries : collect($days)->flatten();
  foreach ($iterDeliveries as $d) {
    $deliveriesForJs[(string) $d->id] = [
      'id'                   => (string) $d->id,
      'type'                 => $d->type,
      'status'               => $d->status,
      'scheduled_at_iso'     => $d->scheduled_at->copy()->setTimezone($tz)->format('Y-m-d\TH:i'),
      'window_minutes'       => $d->window_minutes,
      'address'              => $d->address,
      'customer_id'          => $d->customer_id,
      // needed by drawer edit-mode preselect
      'customer_name'        => trim(($d->customer->first_name ?? '') . ' ' . ($d->customer->last_name ?? '')) ?: ($d->customer->email ?? 'Customer'),
      // contact tiles in the delivery drawer
      'customer_phone'       => $d->customer?->phone ?? '',
      'customer_email'       => $d->customer?->email ?? '',
      // MARKER-MESSAGE-COMPOSER: Text and Email go through the inbox when the shop has it
      'msg'                  => \App\Support\MessageTarget::forCustomer($d->customer),
      'delivery_resource_id' => $d->delivery_resource_id,
      'notes'                => $d->notes,
      'assets_ids'           => collect($d->assets ?? [])->pluck('id')->values()->all(),
    ];
  }
@endphp

<script>
  window.delDeliveries = @json($deliveriesForJs);
  window.delEditing = null;
  // base URLs only; client appends /{id}/[action]
  window.delRoutes = {
    store:    @json(route('tenant.deliveries.store')),
    base:     @json(route('tenant.deliveries.index')),
    customerAssets: @json(route('tenant.deliveries.customer-assets')),
  };

  // ?open={id}: a "Move" link from a refused window change opens that stop
  window.addEventListener('load', function () {
    var id = @json($openStop ?? '');
    if (id && window.delDeliveries[id]) delOpenEdit(id);
  });

  // date/time are optional: "add a stop" in a window passes that window's day and start
  function delOpenCreate(type, presetDate, presetTime) {
    { var _pb = document.getElementById('del-print-btn'); if (_pb) _pb.style.display = 'none'; }
    window.delEditing = null;
    document.getElementById('del-drawer-bg').classList.add('is-open');
    document.getElementById('del-drawer').classList.add('is-open');
    document.getElementById('del-drawer-title').textContent = 'New ' + type;
    document.getElementById('del-drawer-sub').textContent = 'Schedule a private pickup or dropoff.';
    document.getElementById('del-form').action = window.delRoutes.store;
    document.getElementById('del-form-method').value = 'POST';
    delSelectType(type);
    // Default date = today, time = next round hour
    var now = new Date();
    // use LOCAL date components, not UTC
    var y = now.getFullYear();
    var m = String(now.getMonth() + 1).padStart(2, '0');
    var dd = String(now.getDate()).padStart(2, '0');
    document.getElementById('del-date').value = y + '-' + m + '-' + dd;
    var hh = String(now.getHours() + 1).padStart(2, '0');
    document.getElementById('del-time').value = hh + ':00';
    document.getElementById('del-window').value = '30';
    if (presetDate) document.getElementById('del-date').value = presetDate;
    if (presetTime) document.getElementById('del-time').value = presetTime;
    // customer-search component reset
    delResetCustomer();
    delSetContactTiles('', ''); // no customer yet on create
    document.getElementById('del-address').value = '';
    var rEl = document.getElementById('del-resource');
    if (rEl) rEl.value = '';
    document.getElementById('del-notes').value = '';
    delLoadAssets(''); // clear bikes on create
    document.getElementById('del-complete-btn').style.display = 'none';
    document.getElementById('del-cancel-btn').style.display = 'none';
    // set both button labels for create mode
    // shorter labels
    document.getElementById('del-save-btn').textContent = 'Save';
    document.getElementById('del-save-notify-btn').textContent = 'Save & notify';
  }

  // print this delivery's receipt via a hidden iframe.
  window.delPrintSlip = function () {
    var id = window.delEditing;
    if (!id) return;
    var url = window.location.origin + '/admin/deliveries/' + id + '/slip?embed=1';
    var f = document.createElement('iframe');
    f.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;';
    f.src = url;
    f.onload = function () {
      try { f.contentWindow.focus(); f.contentWindow.print(); }
      catch (e) { window.open(url.replace('?embed=1',''), '_blank'); }
      setTimeout(function () { f.remove(); }, 2000);
    };
    document.body.appendChild(f);
  };

  function delOpenEdit(id) {
    var d = window.delDeliveries[id];
    if (!d) return;
    window.delEditing = id;
    { var _pb = document.getElementById('del-print-btn'); if (_pb) _pb.style.display = ''; }
    document.getElementById('del-drawer-bg').classList.add('is-open');
    document.getElementById('del-drawer').classList.add('is-open');
    document.getElementById('del-drawer-title').textContent = 'Edit ' + d.type;
    document.getElementById('del-drawer-sub').textContent = d.status === 'completed' ? 'Completed ' + (d.completed_at || '') : 'Scheduled';
    document.getElementById('del-form').action = window.delRoutes.base + '/' + id;
    // every getElementById is guarded so that a missing
    // element (conditional render, component without :id, DOM change) cannot
    // throw and abort the function before the customer field is populated.
    var fmEl = document.getElementById('del-form-method'); if (fmEl) fmEl.value = 'PATCH';
    var ttEl = document.getElementById('del-drawer-title'); if (ttEl) ttEl.textContent = 'Edit ' + d.type;
    var sbEl = document.getElementById('del-drawer-sub');   if (sbEl) sbEl.textContent = d.status === 'completed' ? 'Completed ' + (d.completed_at || '') : 'Scheduled';
    delSelectType(d.type);
    var iso = d.scheduled_at_iso || '';
    var parts = iso.split('T');
    var dtEl = document.getElementById('del-date');   if (dtEl) dtEl.value = parts[0] || '';
    var tmEl = document.getElementById('del-time');   if (tmEl) tmEl.value = parts[1] || '';
    var wEl  = document.getElementById('del-window'); if (wEl)  wEl.value  = String(d.window_minutes || 30);
    // populate search box with customer name
    delSetCustomer(d.customer_id, d.customer_name || '');
    delSetContactTiles(d.customer_phone || '', d.customer_email || '', d.msg || null);
    var adEl = document.getElementById('del-address'); if (adEl) adEl.value = d.address || '';
    var rEl  = document.getElementById('del-resource'); if (rEl) rEl.value = d.delivery_resource_id || '';
    var ntEl = document.getElementById('del-notes');   if (ntEl) ntEl.value = d.notes || '';
    delLoadAssets(d.customer_id, { selected: d.assets_ids || [] });
    var cpEl = document.getElementById('del-complete-btn'); if (cpEl) cpEl.style.display = (d.status === 'scheduled') ? '' : 'none';
    var cnEl = document.getElementById('del-cancel-btn');   if (cnEl) cnEl.style.display = (d.status === 'scheduled') ? '' : 'none';
    // set both button labels for edit mode
    // shorter labels
    var svEl = document.getElementById('del-save-btn');        if (svEl) svEl.textContent = 'Update';
    var snEl = document.getElementById('del-save-notify-btn'); if (snEl) snEl.textContent = 'Update & notify';
  }

  // set the call/text/email tiles from the customer's phone/email
  function delSetContactTiles(phone, email, msg) {
    var row = document.getElementById('del-contact-tiles');
    if (!row) return;
    var p = (phone || '').replace(/[^0-9+]/g, '');
    // guarded; same pattern as the rest of the drawer.
    var call = document.getElementById('del-ctile-call');
    var text = document.getElementById('del-ctile-text');
    var mail = document.getElementById('del-ctile-email');
    if (call && text) {
      if (p) { call.href = 'tel:' + p; call.classList.remove('is-disabled'); text.href = 'sms:' + p; text.classList.remove('is-disabled'); }
      else   { call.href = '#'; call.classList.add('is-disabled'); text.href = '#'; text.classList.add('is-disabled'); }
    }
    if (mail) {
      if (email) { mail.href = 'mailto:' + email; mail.classList.remove('is-disabled'); }
      else       { mail.href = '#'; mail.classList.add('is-disabled'); }
    }
    // MARKER-MESSAGE-COMPOSER: with the inbox, Text and Email open Intake's composer instead of the device's app
    [[text, 'sms'], [mail, 'email']].forEach(function (pair) {
      var el = pair[0]; if (!el) return;
      if (msg && window.iaMessageOn) {
        var d = Object.assign({}, msg, { channel: pair[1] });
        el.setAttribute('data-ia-message', JSON.stringify(d));
      } else {
        el.removeAttribute('data-ia-message');
      }
    });
    row.style.display = (p || email) ? '' : 'none';
  }

  function delCloseDrawer() {
    document.getElementById('del-drawer-bg').classList.remove('is-open');
    document.getElementById('del-drawer').classList.remove('is-open');
  }
  function delSelectType(t) {
    document.getElementById('del-tile-pickup').classList.toggle('is-selected', t === 'pickup');
    document.getElementById('del-tile-dropoff').classList.toggle('is-selected', t === 'dropoff');
    document.getElementById('del-form-type').value = t;
  }
  // customer-search component helpers
  // Reset the search box on create.
  function delResetCustomer() {
    var root = document.querySelector('.del-drawer [data-customer-search]');
    if (!root) return;
    var idField = root.querySelector('[data-cs-id]');
    var inField = root.querySelector('[data-cs-input]');
    var clear   = root.querySelector('[data-cs-clear]');
    if (idField) idField.value = '';
    if (inField) inField.value = '';
    if (clear)   clear.hidden = true;
  }
  // Programmatically set the customer when editing.
  function delSetCustomer(id, name) {
    var root = document.querySelector('.del-drawer [data-customer-search]');
    if (!root) return;
    var idField = root.querySelector('[data-cs-id]');
    var inField = root.querySelector('[data-cs-input]');
    var clear   = root.querySelector('[data-cs-clear]');
    if (idField) idField.value = id || '';
    if (inField) inField.value = name || '';
    if (clear)   clear.hidden = !id;
  }

  // load the picked customer's bikes into the drawer.
  function delLoadAssets(customerId, opts) {
    opts = opts || {};
    var row = document.getElementById('del-assets-row');
    var wrap = document.getElementById('del-assets');
    var empty = document.getElementById('del-assets-empty');
    if (!row || !wrap) return;
    if (!customerId) { row.style.display = 'none'; wrap.innerHTML = ''; return; }
    var url = window.delRoutes.customerAssets + '?customer_id=' + encodeURIComponent(customerId);
    fetch(url, { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : { assets: [], address: null }; })
      .then(function (data) {
        var selected = opts.selected || [];
        var assets = data.assets || [];
        row.style.display = '';
        wrap.innerHTML = '';
        if (!assets.length) { if (empty) empty.style.display = ''; }
        else {
          if (empty) empty.style.display = 'none';
          assets.forEach(function (a) {
            var label = document.createElement('label');
            label.className = 'del-asset';
            var cb = document.createElement('input');
            cb.type = 'checkbox'; cb.name = 'assets[]'; cb.value = a.id;
            if (selected.indexOf(a.id) !== -1) cb.checked = true;
            var nm = document.createElement('span');
            nm.className = 'del-asset-name'; nm.textContent = a.name || '';
            label.appendChild(cb); label.appendChild(nm);
            if (a.identifier) {
              var ids = document.createElement('span');
              ids.className = 'del-asset-id'; ids.textContent = a.identifier;
              label.appendChild(ids);
            }
            wrap.appendChild(label);
          });
        }
        if (opts.fillAddress) {
          var addrEl = document.getElementById('del-address');
          if (addrEl && !addrEl.value && data.address) addrEl.value = data.address;
        }
      })
      .catch(function () { row.style.display = 'none'; });
  }

  document.addEventListener('DOMContentLoaded', function () {
    var idf = document.querySelector('.del-drawer [data-cs-id]');
    if (idf) idf.addEventListener('change', function () { delLoadAssets(this.value, { fillAddress: true }); });
  });
  // accepts notify flag from the clicked button
  function delPrepSubmit(notify) {
    var d = document.getElementById('del-date').value;
    var t = document.getElementById('del-time').value;
    if (!d || !t) {
      iaSay('Date and time are required.');
      return false;
    }
    document.getElementById('del-scheduled-at').value = d + ' ' + t + ':00';
    document.getElementById('del-notify-flag').value = notify ? '1' : '0';
    return true;
  }
  async function delComplete() {
    if (!window.delEditing) return;
    if (!(await iaConfirm('Mark this delivery complete?'))) return;
    var f = document.createElement('form');
    f.method = 'POST';
    f.action = window.delRoutes.base + '/' + window.delEditing + '/complete';
    f.innerHTML = '<input type="hidden" name="_token" value="{{ csrf_token() }}"><input type="hidden" name="_method" value="PATCH">';
    document.body.appendChild(f);
    f.submit();
  }
  async function delCancel() {
    if (!window.delEditing) return;
    if (!(await iaConfirm('Cancel this delivery? The customer will NOT be auto-notified of the cancellation.'))) return;
    var f = document.createElement('form');
    f.method = 'POST';
    f.action = window.delRoutes.base + '/' + window.delEditing + '/cancel';
    f.innerHTML = '<input type="hidden" name="_token" value="{{ csrf_token() }}"><input type="hidden" name="_method" value="PATCH">';
    document.body.appendChild(f);
    f.submit();
  }

  // Auto-open drawer on validation error
  @if($errors->any())
    document.addEventListener('DOMContentLoaded', function () {
      document.getElementById('del-drawer-bg').classList.add('is-open');
      document.getElementById('del-drawer').classList.add('is-open');
    });
  @endif
</script>
@endsection