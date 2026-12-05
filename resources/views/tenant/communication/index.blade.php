@extends('layouts.tenant.app')
{{-- MARKER-TZ-LOCAL: stamps shown in the shop's time zone, not UTC --}}
@php $pageTitle = 'Communication'; @endphp

{{-- Communication Center --}}
@push('styles')
<style>
  .cc-wrap{max-width:1000px}
  .cc-head h1{font-size:23px;font-weight:740;letter-spacing:-.02em;margin:0 0 3px;color:var(--ia-text,#f4f4f5)}
  .cc-head p{color:var(--ia-text-2,#a6a6ac);margin:0 0 16px;font-size:13.5px}
  .cc-sender{display:flex;align-items:center;gap:12px;flex-wrap:wrap;background:var(--ia-surface,#161619);
    border:1px solid var(--ia-border,#2a2a2e);border-radius:11px;padding:10px 14px;margin-bottom:18px;font-size:12.5px}
  .cc-sender .l{font-size:10.5px;letter-spacing:.1em;text-transform:uppercase;color:var(--ia-text-3,#74747a);font-weight:600}
  .cc-sender .v{font-family:ui-monospace,Menlo,monospace;color:var(--ia-text,#f4f4f5)}
  .cc-sender .sep{width:1px;height:16px;background:var(--ia-border,#2a2a2e)}
  .cc-sender a{color:var(--ia-link);text-decoration:none;font-weight:600;margin-left:auto}

  .cc-flash{background:color-mix(in srgb, var(--ia-good) 13%, transparent);border:1px solid color-mix(in srgb, var(--ia-good) 34%, transparent);color:var(--ia-good);
    border-radius:10px;padding:10px 14px;font-size:13px;font-weight:600;margin-bottom:16px}

  .cc-tabs{display:flex;gap:4px;border-bottom:1px solid var(--ia-border,#2a2a2e);margin-bottom:22px}
  .cc-tab{appearance:none;background:none;border:none;cursor:pointer;font:inherit;padding:10px 15px;
    color:var(--ia-text-3,#74747a);font-size:14px;font-weight:600;border-bottom:2px solid transparent;margin-bottom:-1px}
  .cc-tab:hover{color:var(--ia-text-2,#a6a6ac)}
  .cc-tab.on{color:var(--ia-text,#f4f4f5);border-bottom-color:var(--ia-accent,#e0a82e)}
  .cc-view{display:none}.cc-view.on{display:block}

  .cc-tbl{width:100%;border-collapse:separate;border-spacing:0;background:var(--ia-surface,#161619);
    border:1px solid var(--ia-border,#2a2a2e);border-radius:13px;overflow:hidden}
  .cc-tbl th{font-size:10.5px;letter-spacing:.09em;text-transform:uppercase;color:var(--ia-text-3,#74747a);
    font-weight:600;text-align:left;padding:11px 16px;border-bottom:1px solid var(--ia-border,#2a2a2e);background:rgba(255,255,255,.02)}
  .cc-tbl th.c{text-align:center;width:84px}.cc-tbl th.last{width:64px}
  .cc-tbl td{padding:13px 16px;border-bottom:1px solid var(--ia-border,#22222600);border-bottom-color:rgba(255,255,255,.05);vertical-align:middle}
  .cc-tbl td.c{text-align:center}
  .cc-tbl tr:last-child td{border-bottom:none}
  .cc-grp td{background:rgba(255,255,255,.015);border-bottom:1px solid var(--ia-border,#2a2a2e);
    padding:7px 16px;font-family:ui-monospace,Menlo,monospace;font-size:10px;letter-spacing:.15em;
    text-transform:uppercase;color:var(--ia-text-3,#74747a)}
  .cc-mname{font-weight:640;color:var(--ia-text,#f4f4f5)}
  .cc-mdesc{color:var(--ia-text-3,#74747a);font-size:12px;margin-top:1px}
  .cc-fires{color:var(--ia-text-2,#a6a6ac);font-size:12.5px}
  .cc-dash{color:var(--ia-text-3,#54545c)}
  .cc-always{font-size:11px;font-weight:700;color:var(--ia-good)}

  .cc-sw{appearance:none;border:none;cursor:pointer;width:38px;height:22px;border-radius:99px;
    background:var(--ia-surface-2);position:relative;transition:background .15s;vertical-align:middle}
  .cc-sw::after{content:"";position:absolute;top:3px;left:3px;width:16px;height:16px;border-radius:50%;
    background:#d9d9de;transition:left .15s}
  .cc-sw.on{background:var(--ia-accent,#e0a82e)}.cc-sw.on::after{left:19px;background:var(--ia-accent-text,#0a0a0a)}
  .cc-sw.blk{background:var(--ia-surface-2);cursor:not-allowed}.cc-sw.blk::after{background:var(--ia-border-strong)}
  .cc-blkwrap{display:inline-flex;flex-direction:column;align-items:center;gap:3px}
  .cc-blknote{font-size:9.5px;color:var(--ia-warn);text-decoration:underline;text-underline-offset:2px}
  .cc-edit{appearance:none;-webkit-appearance:none;background:none;border:none;cursor:pointer;padding:0;font-family:inherit;font-size:12px;font-weight:600;color:var(--ia-link);text-decoration:none;white-space:nowrap} /* cc-edit button reset */

  .cc-savebar{display:flex;align-items:center;gap:14px;margin-top:16px}
  .cc-dirty{font-size:12.5px;color:var(--ia-text-3,#74747a)}
  .cc-dirty.on{color:var(--ia-warn)}
  .cc-save{background:var(--ia-accent,#e0a82e);color:var(--ia-accent-text,#0a0a0a);border:none;border-radius:9px;
    font-weight:700;font-size:13px;padding:10px 18px;cursor:pointer;font:inherit;font-weight:700}
  .cc-hint{display:flex;gap:9px;align-items:flex-start;background:var(--ia-accent-soft,rgba(224,168,46,.13));
    border:1px solid var(--ia-border,#2a2a2e);border-radius:10px;padding:11px 14px;margin-top:18px;
    font-size:12.5px;color:var(--ia-text-2,#a6a6ac)}

  .cc-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:14px}
  .cc-card{background:var(--ia-surface,#161619);border:1px solid var(--ia-border,#2a2a2e);border-radius:13px;padding:17px}
  .cc-card .t{display:flex;align-items:center;justify-content:space-between;margin-bottom:9px}
  .cc-card h3{font-size:14px;margin:0;font-weight:680;color:var(--ia-text,#f4f4f5)}
  .cc-card p{color:var(--ia-text-2,#a6a6ac);font-size:12.5px;margin:0 0 12px}
  .cc-card .meta{font-family:ui-monospace,Menlo,monospace;font-size:10.5px;color:var(--ia-text-3,#74747a);
    border-top:1px solid rgba(255,255,255,.05);padding-top:10px;margin-bottom:11px}
  .cc-cta{display:inline-block;background:var(--ia-accent,#e0a82e);color:var(--ia-accent-text,#0a0a0a);
    font-weight:700;font-size:12.5px;padding:8px 13px;border-radius:8px;text-decoration:none}
  .cc-cta.ghost{background:transparent;color:var(--ia-link);border:1px solid var(--ia-accent,#e0a82e)}

  .b{display:inline-flex;align-items:center;gap:6px;padding:3px 9px;border-radius:7px;font-size:11px;
    font-weight:700;border:1px solid transparent;white-space:nowrap}
  .b .d{width:6px;height:6px;border-radius:50%}
  .b.live{color:var(--ia-good);background:color-mix(in srgb, var(--ia-good) 13%, transparent);border-color:color-mix(in srgb, var(--ia-good) 34%, transparent)}.b.live .d{background:var(--ia-good)}
  .b.warn{color:var(--ia-warn);background:color-mix(in srgb, var(--ia-warn) 13%, transparent);border-color:color-mix(in srgb, var(--ia-warn) 34%, transparent)}.b.warn .d{background:var(--ia-warn)}
  .b.bad{color:var(--ia-bad);background:color-mix(in srgb, var(--ia-bad) 13%, transparent);border-color:color-mix(in srgb, var(--ia-bad) 34%, transparent)}.b.bad .d{background:var(--ia-bad)}
  .b.off{color:var(--ia-text-3,#74747a);background:transparent;border-color:var(--ia-border,#2a2a2e)}

  .cc-log{background:var(--ia-surface,#161619);border:1px solid var(--ia-border,#2a2a2e);border-radius:13px;overflow:hidden}
  .cc-lr{display:grid;grid-template-columns:104px 1fr 170px 96px;gap:14px;align-items:center;padding:11px 16px;
    border-bottom:1px solid rgba(255,255,255,.05);font-size:12.5px}
  .cc-lr:last-child{border-bottom:none}
  .cc-lr .ev{font-weight:600;color:var(--ia-text,#f4f4f5)}
  .cc-lr .ch{font-family:ui-monospace,Menlo,monospace;font-size:9.5px;color:var(--ia-text-3,#74747a);margin-left:8px}
  .cc-lr .to{color:var(--ia-text-2,#a6a6ac);font-family:ui-monospace,Menlo,monospace;font-size:11px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
  .cc-lr .tm{color:var(--ia-text-3,#54545c);font-family:ui-monospace,Menlo,monospace;font-size:11px;text-align:right}
  .cc-empty{padding:40px;text-align:center;color:var(--ia-text-3,#74747a);font-size:13px}

  @media(max-width:760px){.cc-grid{grid-template-columns:1fr}.cc-lr{grid-template-columns:1fr;gap:3px}.cc-lr .tm{text-align:left}}

  /* editor drawer */
  .cc-bd{position:fixed;inset:0;background:rgba(0,0,0,.55);opacity:0;pointer-events:none;transition:opacity .2s;z-index:60}
  .cc-bd.show{opacity:1;pointer-events:auto}
  .cc-drawer{position:fixed;top:0;right:0;height:100vh;width:min(820px,96vw);background:var(--ia-bg,#0b0b0c);
    border-left:1px solid var(--ia-border,#2a2a2e);transform:translateX(100%);transition:transform .24s cubic-bezier(.2,.7,.2,1);
    z-index:70;display:flex;flex-direction:column}
  .cc-drawer.show{transform:translateX(0)}
  .cc-dh{padding:17px 22px;border-bottom:1px solid var(--ia-border,#2a2a2e);display:flex;align-items:center;justify-content:space-between;gap:12px}
  .cc-dh h2{font-size:17px;margin:0;font-weight:700;color:var(--ia-text,#f4f4f5)}
  .cc-dh .ds{color:var(--ia-text-3,#74747a);font-size:12px;margin-top:2px}
  .cc-x{appearance:none;background:none;border:none;color:var(--ia-text-3,#74747a);cursor:pointer;font-size:22px;line-height:1;padding:4px}
  .cc-x:hover{color:var(--ia-text,#f4f4f5)}
  .cc-dbody{padding:22px;overflow-y:auto;flex:1}
  .cc-dgrid{display:grid;grid-template-columns:1fr 1fr;gap:22px}
  @media(max-width:760px){.cc-dgrid{grid-template-columns:1fr}}
  .cc-fld{margin-bottom:16px}
  .cc-fld label{display:block;font-size:12px;font-weight:650;margin-bottom:6px;color:var(--ia-text,#f4f4f5)}
  .cc-help{font-size:11.5px;color:var(--ia-text-3,#74747a);margin:-2px 0 8px}
  .cc-inp{width:100%;background:var(--ia-surface,#161619);border:1px solid var(--ia-border,#2a2a2e);border-radius:9px;
    color:var(--ia-text,#f4f4f5);font:inherit;font-size:13px;padding:10px 12px}
  .cc-inp:disabled{opacity:.5}
  textarea.cc-ta{min-height:150px;resize:vertical;line-height:1.55}
  .cc-vars{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
  .cc-var{font-family:ui-monospace,Menlo,monospace;font-size:11px;background:var(--ia-surface,#1b1b1f);
    border:1px solid var(--ia-border,#2a2a2e);border-radius:6px;padding:3px 8px;color:var(--ia-text-2,#a6a6ac);cursor:pointer}
  .cc-var:hover{border-color:var(--ia-accent,#e0a82e);color:var(--ia-text,#f4f4f5)}
  .cc-locked{background:var(--ia-accent-soft,rgba(224,168,46,.13));border:1px solid var(--ia-border,#2a2a2e);
    border-radius:9px;padding:10px 12px;font-size:11.5px;color:var(--ia-text-2,#a6a6ac)}
  .cc-locked b{color:var(--ia-link)}
  .cc-prevlab{font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:var(--ia-text-3,#74747a);font-weight:600;margin-bottom:9px}
  .cc-email{background:#fff;color:var(--ia-accent-text);border-radius:10px;overflow:hidden;border:1px solid var(--ia-border,#2a2a2e);font-size:12px}
  .cc-ehead{background:var(--ia-surface);padding:13px 16px}
  .cc-ehead .lg{font-weight:800;color:var(--ia-text);font-size:13px;letter-spacing:.02em}
  .cc-ebody{padding:17px 16px}
  .cc-greet{color:var(--ia-text-dim);line-height:1.55;white-space:pre-wrap;margin-bottom:14px}
  .cc-greet.receipt{background:#fff7e6;border-left:3px solid var(--ia-warn);padding:8px 10px}
  .cc-pitems .li{display:flex;justify-content:space-between;padding:5px 0;border-bottom:1px solid #eee;color:var(--ia-text-dim)}
  .cc-pitems .tot{display:flex;justify-content:space-between;padding:9px 0 0;font-weight:700;color:var(--ia-accent-text);margin-top:4px}
  .cc-efoot{padding:11px 16px;background:#f5f5f5;color:var(--ia-text-muted);font-size:10.5px;text-align:center}
  .cc-prevnote{color:var(--ia-text-3,#74747a);font-size:11px;margin-top:9px}
  .cc-dfoot{padding:15px 22px;border-top:1px solid var(--ia-border,#2a2a2e);display:flex;gap:10px;align-items:center}
  .cc-ghost{background:none;border:1px solid var(--ia-border,#2a2a2e);color:var(--ia-text-2,#a6a6ac);border-radius:9px;font:inherit;font-size:13px;padding:10px 16px;cursor:pointer}
  .cc-dfoot .right{margin-left:auto}

  /* receipt options */
  .cc-opts{margin-top:18px;background:var(--ia-surface,#161619);border:1px solid var(--ia-border,#2a2a2e);border-radius:13px;padding:2px 18px}
  .cc-opt{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;padding:15px 0;border-bottom:1px solid rgba(255,255,255,.05)}
  .cc-opt:last-child{border-bottom:none}
  .cc-optt{font-weight:640;font-size:13.5px;color:var(--ia-text,#f4f4f5)}
  .cc-optd{color:var(--ia-text-3,#74747a);font-size:12px;margin-top:2px;max-width:540px}
  .cc-states{display:flex;gap:8px;flex-wrap:wrap;flex-shrink:0;padding-top:2px}
  .cc-chk{display:inline-flex;align-items:center;gap:6px;font-size:12.5px;color:var(--ia-text-2,#a6a6ac);background:var(--ia-surface,#1b1b1f);border:1px solid var(--ia-border,#2a2a2e);border-radius:8px;padding:6px 11px;cursor:pointer}
  .cc-chk input{accent-color:var(--ia-switch-on);margin:0}
  .cc-chk.locked{opacity:.6;cursor:default}
  .cc-states-row{padding:7px 0 5px;gap:6px}
  .cc-states-row .cc-chk{padding:4px 9px;font-size:12px}

  /* send test row */
  .cc-testrow{display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:13px 22px;border-top:1px solid var(--ia-border,#2a2a2e);background:rgba(255,255,255,.015)}
  .cc-testlbl{font-size:12.5px;font-weight:600;color:var(--ia-text-2,#a6a6ac)}
  .cc-testinp{width:auto;flex:1;min-width:170px;max-width:300px;padding:8px 11px}
  #ccTestStatus{font-size:12px;color:var(--ia-text-2,#a6a6ac)}

  /* email logo picker */
  .cc-logoctrls{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:10px}
  .cc-logosel{width:auto;min-width:210px;padding:8px 11px}
  .cc-logourl{width:auto;flex:1;min-width:170px;max-width:300px;padding:8px 11px}
  .cc-logobrowse{font-size:12px;color:var(--ia-link);text-decoration:none;font-weight:600;white-space:nowrap}
  .cc-logoprev{flex-shrink:0;width:170px;height:66px;border-radius:9px;background:var(--ia-surface);display:flex;align-items:center;justify-content:center;border:1px solid var(--ia-border,#2a2a2e);overflow:hidden;padding:8px}
  .cc-logoprev img{max-height:42px;max-width:100%;display:block}
  .cc-logoprev .nm{color:var(--ia-text);font-weight:700;font-size:15px;font-family:-apple-system,sans-serif}

  /* Communication Center mobile: segmented tabs, Messages cards, stacked options */
  @media(max-width:760px){
    /* tabs -> full-width segmented control */
    .cc-tabs{background:var(--ia-surface,#161619);border:1px solid var(--ia-border,#2a2a2e);border-radius:13px;padding:4px;gap:3px;border-bottom:none;margin-bottom:18px}
    .cc-tab{flex:1 1 0;min-width:0;text-align:center;padding:10px 6px;font-size:13.5px;border-radius:9px;border-bottom:none !important;margin-bottom:0}
    .cc-tab.on{background:rgba(255,255,255,.07)}

    /* Messages table -> cards */
    .cc-tbl{background:none;border:none;border-radius:0;overflow:visible}
    .cc-tbl thead{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);border:0}
    .cc-tbl tbody,.cc-tbl tr,.cc-tbl td{display:block}
    .cc-tbl tr.cc-grp{padding:0}
    .cc-tbl tr.cc-grp td{background:none;border:none;padding:16px 2px 7px}
    .cc-tbl tr:not(.cc-grp){position:relative;display:grid;grid-template-columns:1fr 1fr;gap:9px;
      background:var(--ia-surface,#161619);border:1px solid var(--ia-border,#2a2a2e);border-radius:14px;padding:14px 15px;margin-bottom:10px}
    .cc-tbl tr:not(.cc-grp) td{padding:0;border:none}
    .cc-tbl tr:not(.cc-grp) td:nth-child(1){grid-column:1/-1;grid-row:1;padding-right:52px}
    .cc-mname{font-size:15.5px}
    .cc-tbl tr:not(.cc-grp) td.c{display:flex;align-items:center;justify-content:space-between;gap:8px;text-align:left;
      background:rgba(255,255,255,.025);border:1px solid var(--ia-border,#2a2a2e);border-radius:10px;padding:9px 12px;min-height:42px}
    .cc-tbl tr:not(.cc-grp) td:nth-child(2){grid-column:1;grid-row:2}
    .cc-tbl tr:not(.cc-grp) td:nth-child(3){grid-column:2;grid-row:2}
    .cc-tbl tr:not(.cc-grp) td.c::before{font-size:12.5px;font-weight:600;color:var(--ia-text-2,#a6a6ac)}
    .cc-tbl tr:not(.cc-grp) td:nth-child(2)::before{content:"Email"}
    .cc-tbl tr:not(.cc-grp) td:nth-child(3)::before{content:"Text"}
    .cc-tbl tr:not(.cc-grp) td.cc-fires{display:none}
    .cc-tbl tr:not(.cc-grp) td:last-child{position:absolute;top:13px;right:14px;padding:0}
    .cc-blkwrap{flex-direction:row;gap:6px;align-items:center}
    .cc-blknote{font-size:10px}
    .cc-always{font-size:12px}

    /* receipt / logo options stack */
    .cc-opts{padding:2px 15px}
    .cc-opt{flex-direction:column;align-items:stretch;gap:0}
    .cc-optd{max-width:none}
    .cc-opt > .cc-sw{align-self:flex-start;margin-top:12px}
    .cc-states{padding-top:12px}
    .cc-logoprev{width:100%}
    .cc-logosel,.cc-logourl{min-width:0;width:100%;max-width:none;flex:1 1 100%}
  }

  /* Communication mobile: Save bar surfaces only on unsaved changes; nav stays for an exit */
  @media(max-width:760px){
    /* nav hides only while there are unsaved changes or the full-screen editor is open */
    body.cc-dirty .ia-mobile-nav,
    body.cc-editor-open .ia-mobile-nav{display:none}
    /* Save bar appears only when something changed; it takes the nav's spot, and saving reloads back to the nav */
    .cc-savebar{display:none}
    body.cc-dirty .cc-savebar{display:flex;position:fixed;left:0;right:0;bottom:0;z-index:40;margin:0;gap:12px;
      padding:12px 16px calc(12px + env(safe-area-inset-bottom,0px));
      background:var(--ia-bg,#0b0b0c);border-top:1px solid var(--ia-border,#2a2a2e)}
    body.cc-dirty #cc-messages{padding-bottom:84px}
    .cc-save{padding:12px 22px;font-size:14px}
    .cc-drawer{width:100vw;border-left:none}
  }
</style>
@endpush

@section('content')
<div class="cc-wrap">
  <div class="cc-head">
    <h1>Communication</h1>
    <p>One place for every message your shop sends and receives.</p>
  </div>

  <div class="cc-sender">
    <span class="l">Sending as</span>
    <span class="v">{{ $fromName }} · {{ $fromEmail }}</span>
    <span class="sep"></span>
    <span class="l">Replies</span>
    <span class="v">{{ $replyTo ?: $fromEmail }}</span>
    <a href="{{ route('tenant.settings.index') }}">Edit sender details →</a>
  </div>

  <div class="cc-tabs">
    <button class="cc-tab on" data-tab="messages" type="button">Messages</button>
    <button class="cc-tab" data-tab="inbound" type="button">Inbound</button>
    <button class="cc-tab" data-tab="activity" type="button">Activity</button>
    <button class="cc-tab" data-tab="suppressions" type="button">Suppressions {{ $suppressionCount ? '(' . $suppressionCount . ')' : '' }}</button>
    {{-- link, not a panel: campaigns live on their
         own page and this tab navigates there. No data-tab on purpose. --}}
    <a class="cc-tab" href="{{ route('tenant.campaigns.index') }}" style="text-decoration:none;display:inline-block">Campaigns</a>
  </div>

  {{-- ================= MESSAGES ================= --}}
  <div class="cc-view on" id="cc-messages">
    <form method="POST" action="{{ route('tenant.communication.toggles') }}">
      @csrf
      @method('PATCH')
      <table class="cc-tbl">
        <thead>
          <tr>
            <th>Message</th>
            <th class="c">Email</th>
            <th class="c">Text</th>
            <th>Fires when</th>
            <th class="last"></th>
          </tr>
        </thead>
        <tbody>
          @php $lastGroup = null; @endphp
          @foreach($catalog as $m)
            @if($m['group'] !== $lastGroup)
              <tr class="cc-grp"><td colspan="5">{{ $m['group'] }}</td></tr>
              @php $lastGroup = $m['group']; @endphp
            @endif
            <tr>
              <td>
                <div class="cc-mname">{{ $m['label'] }}</div>
                <div class="cc-mdesc">{{ $m['desc'] }}</div>
              </td>

              {{-- email --}}
              <td class="c">
                @php $eid = 'sw_'.$m['key'].'_email'; $eon = $m['state']['email'] ?? false; @endphp
                <input type="hidden" name="notify_{{ $m['key'] }}_email" id="{{ $eid }}" value="{{ $eon ? 1 : 0 }}">
                <button type="button" class="cc-sw {{ $eon ? 'on' : '' }}" data-for="{{ $eid }}" onclick="ccTog(this)" aria-label="Toggle email"></button>
              </td>

              {{-- sms --}}
              <td class="c">
                @if(in_array('sms', $m['channels']))
                  @php $sid = 'sw_'.$m['key'].'_sms'; $son = $m['state']['sms'] ?? false; @endphp
                  @if($smsReady)
                    <input type="hidden" name="notify_{{ $m['key'] }}_sms" id="{{ $sid }}" value="{{ $son ? 1 : 0 }}">
                    <button type="button" class="cc-sw {{ $son ? 'on' : '' }}" data-for="{{ $sid }}" onclick="ccTog(this)" aria-label="Toggle text"></button>
                  @else
                    <span class="cc-blkwrap">
                      <button type="button" class="cc-sw blk" onclick="ccShake(this)" aria-label="Texting not set up"></button>
                      <a class="cc-blknote" href="{{ route('tenant.settings.messaging') }}">Set up texting</a>
                    </span>
                  @endif
                @else
                  <span class="cc-dash">—</span>
                @endif
              </td>

              @if($m['key'] === 'status_update')
                {{-- MARKER-STATUS-UPDATE-STATES: sends only for what is ticked here. --}}
                <td class="cc-fires">
                  <div>{{ $m['fires'] }}</div>
                  <div class="cc-states cc-states-row">
                    @foreach($updateOptions as $sv => $sl)
                      <label class="cc-chk"><input type="checkbox" name="status_update_states[]" value="{{ $sv }}" {{ in_array($sv, $updateStates, true) ? 'checked' : '' }}> {{ $sl }}</label>
                    @endforeach
                  </div>
                  <div class="cc-mdesc">{{ empty($updateStates) ? 'None picked, so this never sends.' : 'Completed is not here: the Complete step and the receipt cover it.' }}</div>
                </td>
              @else
                <td class="cc-fires">{{ $m['fires'] }}</td>
              @endif
              <td><button type="button" class="cc-edit" onclick="ccOpenEd(this)"
                    data-type="{{ $m['template'] }}"
                    data-editor="{{ $m['editor'] }}"
                    data-label="{{ $m['label'] }}"
                    data-desc="{{ $m['desc'] }}"
                    data-sms="{{ in_array('sms', $m['channels']) ? 1 : 0 }}"
                    data-vars="{{ implode(',', $m['vars']) }}"
                    data-subject="{{ $m['subject'] }}"
                    data-defsubject="{{ $m['def_subject'] }}"
                    data-body="{{ $m['body'] }}"
                    data-defbody="{{ $m['def_body'] }}">Edit</button></td>
            </tr>
          @endforeach

        </tbody>
      </table>

      {{-- receipt options (single source) --}}
      <div class="cc-opts">
        {{-- email header logo --}}
        <div class="cc-opt">
          <div style="flex:1;min-width:0">
            <div class="cc-optt">Email header logo</div>
            <div class="cc-optd">Shown on the dark header of every email. Your light logo usually reads best on it.</div>
            <div class="cc-logoctrls">
              <select name="email_logo_choice" id="ccLogoChoice" class="cc-inp cc-logosel" onchange="ccLogoPrev()">
                <option value="light"  {{ $emailLogoChoice === 'light'  ? 'selected' : '' }}>Light logo (recommended)</option>
                <option value="main"   {{ $emailLogoChoice === 'main'   ? 'selected' : '' }}>Main logo</option>
                <option value="custom" {{ $emailLogoChoice === 'custom' ? 'selected' : '' }}>Custom image URL</option>
                <option value="none"   {{ $emailLogoChoice === 'none'   ? 'selected' : '' }}>Shop name only</option>
              </select>
              <input type="url" name="email_logo_custom_url" id="ccLogoUrl" class="cc-inp cc-logourl"
                     value="{{ $emailLogoCustomUrl }}" placeholder="Paste an image URL" oninput="ccLogoPrev()"
                     style="{{ $emailLogoChoice === 'custom' ? '' : 'display:none' }}">
              <a class="cc-logobrowse" href="{{ route('tenant.media.index') }}" target="_blank" rel="noopener">Browse Media</a>
            </div>
          </div>
          <div class="cc-logoprev" id="ccLogoPreview"></div>
        </div>
        <div class="cc-opt">
          <div>
            <div class="cc-optt">Track email opens</div>
            <div class="cc-optd">Adds an invisible pixel so you can see when an email is opened. Some customers prefer this off.</div>
          </div>
          <input type="hidden" name="email_track_opens" id="sw_track_opens" value="{{ $trackOpens ? 1 : 0 }}">
          <button type="button" class="cc-sw {{ $trackOpens ? 'on' : '' }}" data-for="sw_track_opens" onclick="ccTog(this)" aria-label="Track opens"></button>
        </div>
        <div class="cc-opt">
          <div>
            <div class="cc-optt">Send the work-order receipt when an appointment becomes</div>
            <div class="cc-optd">Completed always sends. Shipped and Closed only apply if you use those states in your workflow.</div>
          </div>
          <div class="cc-states">
            <label class="cc-chk locked"><input type="checkbox" checked disabled> Completed</label>
            <label class="cc-chk"><input type="checkbox" name="receipt_appointment_trigger_states[]" value="shipped" {{ in_array('shipped', $triggerStates) ? 'checked' : '' }}> Shipped</label>
            <label class="cc-chk"><input type="checkbox" name="receipt_appointment_trigger_states[]" value="closed" {{ in_array('closed', $triggerStates) ? 'checked' : '' }}> Closed</label>
          </div>
        </div>
      </div>

      <div class="cc-savebar">
        <button type="submit" class="cc-save">Save changes</button>
        <span class="cc-dirty" id="ccDirty">All changes saved</span>
      </div>
    </form>

    <div class="cc-hint">
      <span>💡</span>
      @php
        $ccOn = fn ($k) => (bool) (collect($catalog)->firstWhere('key', $k)['state']['email'] ?? false);
        $ccLifeOff = collect($catalog)->where('group', 'Lifecycle')->filter(fn ($m) => ! ($m['state']['email'] ?? false))->pluck('label');
      @endphp
      <span>
        Receipts are <b>{{ $ccOn('sale_receipt') && $ccOn('appointment_receipt') ? 'on' : 'partly off' }}</b>.
        @if($ccLifeOff->isEmpty())
          Every lifecycle message above is on.
        @else
          Off right now: {{ $ccLifeOff->implode(', ') }}.
        @endif
        The work-order status update sends only for the statuses ticked on its row{{ empty($updateStates) ? ', and none are ticked' : '' }}.
      </span>
    </div>
  </div>

  {{-- ================= INBOUND ================= --}}
  <div class="cc-view" id="cc-inbound">
    <div class="cc-grid">
      <div class="cc-card">
        <div class="t"><h3>Text messaging</h3>
          @if($smsReady)<span class="b live"><span class="d"></span>Active</span>@else<span class="b bad"><span class="d"></span>Not set up</span>@endif
        </div>
        @if($smsReady)
          <p>Customers can text {{ $smsNumber }} and replies land in your Inbox.</p>
          <div class="meta">two-way · STOP/START handled · per-customer threads</div>
          <a class="cc-cta ghost" href="{{ route('tenant.settings.messaging') }}">Manage number</a>
        @else
          <p>Get a business number so customers can text you — and so the Text switches start working. Replies land in your Inbox.</p>
          <div class="meta">two-way · STOP/START handled · per-customer threads</div>
          <a class="cc-cta" href="{{ route('tenant.settings.messaging') }}">Set up texting</a>
        @endif
      </div>

      <div class="cc-card">
        <div class="t"><h3>Email replies</h3><span class="b warn"><span class="d"></span>Needs setup</span></div>
        <p>When a customer replies to any email, it lands back in the same Inbox thread. Quoted history is stripped automatically.</p>
        <div class="meta">built · set POSTMARK_INBOUND_ADDRESS + Postmark inbound webhook</div>
      </div>

      <div class="cc-card">
        <div class="t"><h3>Bounce handling</h3><span class="b warn"><span class="d"></span>Off</span></div>
        <p>Auto-remove dead addresses so you stop emailing them and protect your sending reputation.</p>
        <div class="meta">built · enable Bounce + SpamComplaint webhooks in Postmark</div>
        <a class="cc-cta ghost" href="{{ route('tenant.suppressions.index') }}">View suppressions</a>
      </div>
    </div>
  </div>

  {{-- ================= SUPPRESSIONS ================= --}}
  {{-- bounces and complaints. These addresses are
       refused at send time; the list is evidence, not a preference. --}}
  <div class="cc-view" id="cc-suppressions">
    <p style="font-size:13px;opacity:.6;margin:0 0 16px;max-width:70ch">
      Addresses that bounced or reported spam. Nothing is sent to them — removing one here
      only lets a future send try again, so remove only when you know the address is good.
    </p>
    @if($suppressions->isEmpty())
      <p style="font-size:13px;opacity:.45">Nothing suppressed. That's the healthy state.</p>
    @else
      <table class="cc-table" style="width:100%">
        <tr><th style="text-align:left">Address</th><th style="text-align:left">Reason</th><th style="text-align:left">Added</th><th></th></tr>
        @foreach($suppressions as $s)
          <tr>
            <td>{{ $s->email }}</td>
            <td style="opacity:.6">{{ $s->reason ?: '—' }}</td>
            <td style="opacity:.6">{{ tlocal($s->created_at, 'M j, Y') }}</td>
            <td style="text-align:right">
              <form method="POST" action="{{ route('tenant.suppressions.destroy', $s->id) }}" onsubmit="return false" data-supp-remove>
                @csrf @method('DELETE')
                <button type="button" class="ia-btn ia-btn--sm" onclick="ccRemoveSuppression(this)">Remove</button>
              </form>
            </td>
          </tr>
        @endforeach
      </table>
    @endif
  </div>

  {{-- ================= ACTIVITY ================= --}}
  <div class="cc-view" id="cc-activity">
    @if($logs->isEmpty())
      <div class="cc-log"><div class="cc-empty">No messages sent yet. Once a receipt or notification goes out, it shows up here.</div></div>
    @else
      <div class="cc-log">
        @foreach($logs as $log)
          @php
            $st = $log->status;
            $cls = $st === 'sent' ? 'live' : ($st === 'failed' ? 'bad' : 'off');
            $lbl = $st === 'sent' ? 'Sent' : ucfirst($st);
            $ev  = ucwords(str_replace('_', ' ', $log->event_type));
          @endphp
          <div class="cc-lr">
            <span class="b {{ $cls }}"><span class="d"></span>{{ $lbl }}</span>
            <span class="ev">{{ $ev }}<span class="ch">{{ strtoupper($log->channel) }}</span></span>
            <span class="to">{{ $log->recipient }}</span>
            <span class="tm">{{ $log->created_at?->copy()->setTimezone($tz)->format('M j g:ia') }}</span>
          </div>
        @endforeach
      </div>
      <p style="color:var(--ia-text-3,#74747a);font-size:12px;margin-top:11px">Shows what the app tried to send and the outcome. Delivery and bounce status come from Postmark.</p>
    @endif
  </div>

</div>

{{-- editor drawer --}}
<div class="cc-bd" id="ccBackdrop" onclick="ccCloseEd()"></div>
<aside class="cc-drawer" id="ccDrawer" aria-hidden="true">
  <div class="cc-dh">
    <div><h2 id="ccEdTitle">Edit message</h2><div class="ds" id="ccEdSub"></div></div>
    <button class="cc-x" type="button" onclick="ccCloseEd()">×</button>
  </div>
  <form method="POST" id="ccEdForm" action="">
    @csrf
    @method('PATCH')
    <input type="hidden" name="op" value="save">
    <div class="cc-dbody">
      <div class="cc-dgrid">
        <div>
          <div class="cc-fld">
            <label>Subject line</label>
            <input class="cc-inp" name="subject" id="ccEdSubject" autocomplete="off">
          </div>
          <div class="cc-fld">
            <label id="ccEdBodyLabel">Email body</label>
            <div class="cc-help" id="ccEdBodyHelp"></div>
            <textarea class="cc-inp cc-ta" name="body" id="ccEdBody" oninput="ccPrev()"></textarea>
            <div class="cc-vars" id="ccEdVars"></div>
          </div>
          <div class="cc-locked" id="ccEdLocked" style="display:none"><b>Built-in:</b> the header, line-item table, totals, and footer come from the receipt layout — that is why a receipt looks complete even with the greeting blank.</div>
          <div class="cc-fld" id="ccEdSmsWrap" style="display:none">
            <label>Text version</label>
            <div class="cc-help">Generated automatically for now — editable once texting is set up.</div>
            <textarea class="cc-inp" rows="2" disabled>@{{shop_name}}: details below. Reply STOP to opt out.</textarea>
          </div>
        </div>
        <div>
          <div class="cc-prevlab">Preview</div>
          <div class="cc-email">
            <div class="cc-ehead"><span class="lg">{{ $fromName }}</span></div>
            <div class="cc-ebody">
              <div class="cc-greet" id="ccPrevGreet"></div>
              <div class="cc-pitems" id="ccPrevItems" style="display:none">
                <div class="li"><span>Tune-up — full service</span><span>$95.00</span></div>
                <div class="li"><span>Brake pads (pair)</span><span>$38.00</span></div>
                <div class="li"><span>Shop labor</span><span>$25.00</span></div>
                <div class="tot"><span>Total</span><span>$158.00</span></div>
              </div>
            </div>
            <div class="cc-efoot" id="ccPrevFoot">{{ $fromName }}</div>
          </div>
          <p class="cc-prevnote" id="ccPrevNote"></p>
        </div>
      </div>
    </div>
    {{-- send test --}}
    <div class="cc-testrow">
      <span class="cc-testlbl">Send yourself a test</span>
      <input type="email" id="ccTestEmail" class="cc-inp cc-testinp" value="{{ $testEmail }}" placeholder="you@example.com" autocomplete="off">
      <button type="button" id="ccTestBtn" class="cc-ghost" onclick="ccSendTest()">Send test</button>
      <span class="cc-help" id="ccTestStatus"></span>
    </div>
    <div class="cc-dfoot">
      <button type="submit" class="cc-save">Save changes</button>
      <button type="submit" name="op" value="reset" class="cc-ghost" onclick="return confirm('Reset this message to the built-in default? Your custom copy will be removed.')">Reset to default</button>
      <span class="right cc-help" id="ccEdStatus"></span>
    </div>
  </form>
</aside>
@endsection

@push('scripts')
<script>
  (function(){
    // tabs are addressable. ?tab=suppressions opens that
    // tab (every "View suppressions" link redirects here with it), and a click
    // records the tab in the URL so a reload or a back() redirect — removing a
    // suppression, saving a form — returns to the tab you were on.
    function ccShowTab(name, record){
      var btn  = document.querySelector('.cc-tab[data-tab="' + name + '"]');
      var view = document.getElementById('cc-' + name);
      if (!btn || !view) return;
      document.querySelectorAll('.cc-tab').forEach(x=>x.classList.remove('on'));
      document.querySelectorAll('.cc-view').forEach(x=>x.classList.remove('on'));
      btn.classList.add('on');
      view.classList.add('on');
      if (record) {
        var u = new URL(window.location.href);
        if (name === 'messages') { u.searchParams.delete('tab'); } else { u.searchParams.set('tab', name); }
        history.replaceState(null, '', u.toString());
      }
    }
    document.querySelectorAll('.cc-tab').forEach(function(t){
      if (!t.dataset.tab) return; // link tabs navigate
      t.addEventListener('click', function(){ ccShowTab(t.dataset.tab, true); });
    });
    var ccStart = new URLSearchParams(window.location.search).get('tab');
    if (ccStart) { ccShowTab(ccStart, false); }
    var ccForm = document.querySelector('#cc-messages form'); /* any field change surfaces the Save bar */
    if(ccForm){ ccForm.addEventListener('change', function(){ document.body.classList.add('cc-dirty'); }); }
  })();
  function ccTog(btn){
    btn.classList.toggle('on');
    var inp = document.getElementById(btn.dataset.for);
    if(inp){ inp.value = btn.classList.contains('on') ? 1 : 0; }
    var d = document.getElementById('ccDirty');
    if(d){ d.textContent = 'Unsaved changes'; d.classList.add('on'); }
    document.body.classList.add('cc-dirty'); /* surface the Save bar */
  }
  function ccShake(btn){
    btn.animate([{transform:'translateX(0)'},{transform:'translateX(-3px)'},{transform:'translateX(3px)'},{transform:'translateX(0)'}],{duration:200});
  }

  // editor drawer
  var ccTplUrl = "{{ route('tenant.communication.template', ['type' => '__TYPE__']) }}";
  var ccLastField = null;
  var ccCurrentType = '';
  var ccTestUrl = "{{ route('tenant.communication.test', ['type' => '__TYPE__']) }}";
  var ccIsReceipt = false;
  function ccInsert(el, text){
    var s = el.selectionStart, e = el.selectionEnd;
    el.value = el.value.slice(0, s) + text + el.value.slice(e);
    el.selectionStart = el.selectionEnd = s + text.length;
    el.focus();
  }
  function ccPrev(){
    var body = document.getElementById('ccEdBody');
    var txt = (body.value && body.value.length) ? body.value : (body.placeholder || '');
    var g = document.getElementById('ccPrevGreet');
    g.textContent = txt;
    g.className = ccIsReceipt ? 'cc-greet receipt' : 'cc-greet';
  }
  function ccOpenEd(btn){
    var d = btn.dataset;
    ccIsReceipt = d.editor === 'receipt';
    document.getElementById('ccEdForm').action = ccTplUrl.replace('__TYPE__', d.type);
    ccCurrentType = d.type;
    var ccTs = document.getElementById('ccTestStatus'); if (ccTs) ccTs.textContent = '';
    document.getElementById('ccEdTitle').textContent = d.label;
    document.getElementById('ccEdSub').textContent   = d.desc || '';
    var subj = document.getElementById('ccEdSubject');
    subj.value = d.subject || ''; subj.placeholder = d.defsubject || '';
    var body = document.getElementById('ccEdBody');
    body.value = d.body || ''; body.placeholder = d.defbody || '';
    subj.onfocus = function(){ ccLastField = subj; };
    body.onfocus = function(){ ccLastField = body; };
    ccLastField = body; // default chip target until a field is focused
    document.getElementById('ccEdBodyLabel').textContent = ccIsReceipt ? 'Greeting' : 'Email body';
    document.getElementById('ccEdBodyHelp').textContent = ccIsReceipt
      ? 'One line above the receipt. The itemized layout, totals, and footer are built in automatically — you do not write those.'
      : 'This whole message is yours — there is no built-in layout underneath.';
    document.getElementById('ccEdLocked').style.display = ccIsReceipt ? '' : 'none';
    document.getElementById('ccEdSmsWrap').style.display = (d.sms === '1') ? '' : 'none';
    document.getElementById('ccPrevItems').style.display = ccIsReceipt ? '' : 'none';
    document.getElementById('ccPrevNote').textContent = ccIsReceipt
      ? 'Everything except your greeting is automatic layout.'
      : 'No built-in layout — what you type is the email.';
    var vbox = document.getElementById('ccEdVars'); vbox.innerHTML = '';
    var ccB1 = '{' + '{', ccB2 = '}' + '}';
    (d.vars || '').split(',').filter(Boolean).forEach(function(v){
      var s = document.createElement('span'); s.className = 'cc-var'; s.textContent = ccB1 + v + ccB2;
      s.onclick = function(){ ccInsert(ccLastField || body, ccB1 + v + ccB2); ccPrev(); };
      vbox.appendChild(s);
    });
    ccPrev();
    document.getElementById('ccBackdrop').classList.add('show');
    document.getElementById('ccDrawer').classList.add('show');
    document.body.classList.add('cc-editor-open');
  }
  function ccCloseEd(){
    document.getElementById('ccBackdrop').classList.remove('show');
    document.getElementById('ccDrawer').classList.remove('show');
    document.body.classList.remove('cc-editor-open');
  }
  document.addEventListener('keydown', function(e){ if(e.key === 'Escape') ccCloseEd(); });

  // send test (fetch; targets the saved message)
  function ccSendTest(){
    var email = (document.getElementById('ccTestEmail').value || '').trim();
    var status = document.getElementById('ccTestStatus');
    var btn = document.getElementById('ccTestBtn');
    if (!email) { status.textContent = 'Enter an email first.'; return; }
    var tokenEl = document.querySelector('#ccEdForm input[name=_token]');
    var token = tokenEl ? tokenEl.value : '';
    var label = btn.textContent;
    btn.disabled = true; btn.textContent = 'Sending…'; status.textContent = '';
    fetch(ccTestUrl.replace('__TYPE__', ccCurrentType), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'Accept': 'application/json' },
      body: JSON.stringify({ test_email: email })
    }).then(function(r){ return r.json(); })
      .then(function(d){ status.textContent = (d && d.message) ? d.message : 'Sent.'; })
      .catch(function(){ status.textContent = 'Could not send — check email settings.'; })
      .then(function(){ btn.disabled = false; btn.textContent = label; });
  }

  // email header logo picker + live preview
  var ccLogoLight = @json($logoLight);
  var ccLogoMain  = @json($logoMain);
  var ccShopName  = @json($fromName);
  function ccLogoText(prev){
    prev.innerHTML = '';
    var sp = document.createElement('span');
    sp.className = 'nm';
    sp.textContent = ccShopName;
    prev.appendChild(sp);
  }
  function ccLogoPrev(){
    var choice = document.getElementById('ccLogoChoice').value;
    var urlInput = document.getElementById('ccLogoUrl');
    urlInput.style.display = (choice === 'custom') ? '' : 'none';
    var prev = document.getElementById('ccLogoPreview');
    var src = '';
    if (choice === 'light') { src = ccLogoLight || ccLogoMain; }
    else if (choice === 'main') { src = ccLogoMain; }
    else if (choice === 'custom') { src = (urlInput.value || '').trim(); }
    if (choice !== 'none' && src) {
      var img = document.createElement('img');
      img.alt = '';
      img.onerror = function(){ ccLogoText(prev); };
      img.src = src;
      prev.innerHTML = '';
      prev.appendChild(img);
    } else {
      ccLogoText(prev);
    }
  }
  ccLogoPrev();
</script>

{{-- inside the scripts stack.
     It sat below the scripts stack (twice), outside every section of a
     view that extends a layout — the same fault fixed. --}}
<script>
function ccRemoveSuppression(btn) {
  var form = btn.closest('[data-supp-remove]');
  var row  = btn.closest('tr');
  var addr = row ? row.querySelector('td').textContent.trim() : 'this address';
  IntakeConfirm.show({
    title: 'Allow email to ' + addr + ' again?',
    message: 'It was suppressed because a message bounced or was reported as spam. Sending to a bad address again can hurt delivery for everyone in your shop.',
    confirmText: 'Remove from list',
    danger: true
  }).then(function (ok) {
    if (ok) { form.onsubmit = null; form.submit(); }
  });
}
</script>
@endpush
