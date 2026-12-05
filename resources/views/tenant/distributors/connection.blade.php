@extends('layouts.tenant.app')
@php $pageTitle = 'Distributors'; @endphp


@push('styles')
<style>
.dc-toggle{width:38px;height:21px;border-radius:99px;border:.5px solid var(--ia-border);background:rgba(127,127,127,.18);position:relative;cursor:pointer;flex:none;padding:0;transition:.15s}
.dc-toggle span{position:absolute;top:2px;left:2px;width:15px;height:15px;border-radius:50%;background:var(--ia-border-strong);transition:.15s}
.dc-toggle.on{background:var(--ia-accent-soft);border-color:var(--ia-accent)}
.dc-toggle.on span{left:20px;background:var(--ia-accent)}
.dc-card{background:var(--ia-surface);border:.5px solid var(--ia-border);border-radius:var(--ia-r-lg);padding:22px;margin-bottom:18px}
.dc-h{font-size:15px;font-weight:600;margin:0 0 4px}
.dc-sub{font-size:12.5px;color:var(--ia-text-dim);margin-bottom:16px;line-height:1.5}
.dc-row{display:flex;gap:16px;flex-wrap:wrap}
.dc-field{flex:1;min-width:200px;margin-bottom:14px}
.dc-field label{display:block;font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:var(--ia-text-dim);font-weight:600;margin-bottom:6px}
.dc-input{width:100%;background:var(--ia-input-bg);border:1px solid var(--ia-border);border-radius:var(--ia-r-md);padding:9px 11px;color:var(--ia-text);font-size:13px;font-family:var(--ia-mono)}
.dc-input:focus{outline:none;border-color:var(--ia-accent)}
.dc-btn{display:inline-flex;align-items:center;gap:7px;padding:9px 15px;border-radius:var(--ia-r-md);font-size:13px;font-weight:600;cursor:pointer;border:1px solid var(--ia-border-strong);background:var(--ia-surface-2);color:var(--ia-text)}
.dc-btn:disabled{opacity:.5;cursor:default}
.dc-btn.primary{background:var(--ia-accent);color:var(--ia-accent-text);border-color:var(--ia-accent)}
.dc-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:12px;margin-bottom:16px}
.dc-stat{background:var(--ia-surface-2);border:.5px solid var(--ia-border);border-radius:var(--ia-r-md);padding:13px 14px}
.dc-stat .k{font-size:10.5px;text-transform:uppercase;letter-spacing:.06em;color:var(--ia-text-dim);font-weight:600}
.dc-stat .v{font-size:20px;font-weight:700;font-family:var(--ia-mono);margin-top:3px}
.dc-banner{padding:11px 15px;border-radius:var(--ia-r-md);font-size:13px;margin-bottom:16px;border:1px solid}
.dc-ok{background:color-mix(in srgb, var(--ia-tint) 15%, transparent);border-color:color-mix(in srgb, var(--ia-tint) 40%, transparent);color:var(--ia-link)}
.dc-err{background:color-mix(in srgb, var(--ia-bad) 12%, transparent);border-color:color-mix(in srgb, var(--ia-bad) 40%, transparent);color:var(--ia-bad)}
.dc-note{font-size:12px;color:var(--ia-text-dim);background:var(--ia-accent-soft);border:1px solid color-mix(in srgb, var(--ia-tint) 20%, transparent);border-radius:var(--ia-r-md);padding:10px 13px;margin-bottom:16px;line-height:1.5}
.dc-unlock{display:flex;gap:9px;align-items:flex-start;margin-bottom:9px;font-size:12.5px;color:var(--ia-text-muted)}
.dc-unlock b{color:var(--ia-text)}
.dc-dim{color:var(--ia-text-dim)}
.dc-wh-t{width:100%;border-collapse:collapse;font-size:13px}
.dc-wh-t th{font-size:10.5px;text-transform:uppercase;letter-spacing:.05em;color:var(--ia-text-dim);font-weight:600;text-align:left;padding:0 10px 6px 0;white-space:nowrap}
.dc-wh-t td{padding:8px 10px 8px 0;border-top:.5px solid var(--ia-border);vertical-align:middle}
.dc-wh-t .n{text-align:right;font-family:var(--ia-mono);width:1%;white-space:nowrap;padding-right:22px}
.dc-wh-t .c{width:1%;white-space:nowrap}
.dc-wh-t td.c{display:table-cell}
.dc-wh-sub{font-size:11.5px;color:var(--ia-text-dim);margin-top:2px;line-height:1.45}
.dc-wh-pos{font-size:11px;color:var(--ia-text-dim);margin-left:6px;font-family:var(--ia-mono);vertical-align:middle}
.dc-wh-t .dc-toggle{vertical-align:middle}
.dc-wh-t .dc-toggle[disabled]{opacity:.5;cursor:wait}
.dc-wh-msg{font-size:11.5px;color:var(--ia-link);margin-left:6px}
.dc-wh-msg.err{color:var(--ia-bad)}
.dc-tip{display:inline-flex;align-items:center;justify-content:center;width:14px;height:14px;border-radius:50%;border:.5px solid var(--ia-border-strong);font-size:9.5px;color:var(--ia-text-dim);cursor:help;position:relative;text-transform:none;letter-spacing:0;margin-left:3px}
.dc-tip:hover::after,.dc-tip:focus::after{content:attr(data-tip);position:absolute;top:18px;right:-8px;width:240px;padding:8px 10px;background:var(--ia-surface);border:.5px solid var(--ia-border-strong);border-radius:var(--ia-r-md);font-size:11.5px;font-weight:400;line-height:1.45;color:var(--ia-text-muted);white-space:normal;z-index:20;box-shadow:0 6px 20px rgba(0,0,0,.35)}
</style>
@endpush

@section('content')

{{-- rebuilt from the committed original with the
     multi-distributor boxes folded in. The previous patch replaced this whole
     section and silently dropped the tabs, the Account # field and the
     "what your key unlocks" panel. --}}
<div class="ia-section">
  <h1 style="font-size:20px;font-weight:600;margin-bottom:14px">Distributor catalogs</h1>
  @include('layouts.tenant._inventory-tabs')

  <p class="dc-sub">Connect each distributor you buy from to unlock your cost and live availability.</p>

  {{-- MARKER-CONNECTED-POS-SECTION: the shop's own outside POS is a connection too; it has a section of its own --}}
  @if(tenant()->connected_pos_enabled && auth('tenant')->user()?->canAccessSection('connected_pos'))
    @php $cpConn = \App\Models\Tenant\TenantPosConnection::where('tenant_id', tenant()->id)->first(); @endphp
    <div style="display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;padding:12px 0;margin-bottom:18px;border-top:.5px solid var(--ia-border);border-bottom:.5px solid var(--ia-border);font-size:13px">
      <div>
        <span style="font-weight:600">Connected POS</span>
        <span class="dc-dim" style="margin-left:8px">
          @if($cpConn)
            {{ \App\Models\PlatformPosAdapter::forCode($cpConn->adapter_code)->displayLabel() }} · {{ $cpConn->status === 'connected' ? 'connected' : 'needs attention' }} · {{ $cpConn->modeLabel() }}
            · {{ number_format(\Illuminate\Support\Facades\DB::table('tenant_pos_items')->where('tenant_id', tenant()->id)->whereNull('removed_at')->whereNotNull('inventory_item_id')->count()) }} linked,
            {{-- MARKER-CONNECTED-DISTRIBUTORS: the same waiting count the Connected POS pages show --}}
            {{ number_format(($cposConn = \App\Models\Tenant\TenantPosConnection::where('tenant_id', tenant()->id)->first()) ? app(\App\Services\Pos\PosImportService::class)->counts($cposConn)['waiting'] : 0) }} waiting in Import
          @else
            The POS your shop already uses. Not connected yet.
          @endif
        </span>
      </div>
      <a href="{{ route('tenant.cpos.home') }}" style="color:var(--ia-link);text-decoration:none;white-space:nowrap">Open Connected POS →</a>
    </div>
  @endif

  <div class="dc-note">Turn on the distributors you buy from. Your <b>own</b> key
  unlocks <b>your cost</b> and <b>live availability</b> — per-account, never shared between shops.</div>

  @if (count($boxes) > 1)
    <div class="dc-note">
      When two distributors carry the same item, the one placed higher supplies its product
      information — the name, description and specs on your items. Use the arrows to reorder.
      This doesn't change who you buy from.
    </div>
  @endif

  @foreach ($boxes as $i => $b)
    <div class="dc-card" data-sync-scope>
      <div style="display:flex;align-items:baseline;justify-content:space-between;gap:12px;flex-wrap:wrap">
        <div style="display:flex;align-items:center;gap:12px">
          @if (! empty($b['managed']))
            <span class="dc-toggle {{ $b['enabled'] ? 'on' : '' }}" style="cursor:default" title="Switched on by Intake"><span></span></span>
          @else
          <form method="POST" action="{{ route('tenant.distributors.connection.toggle') }}">
            @csrf
            <input type="hidden" name="code" value="{{ $b['code'] }}">
            <input type="hidden" name="enabled" value="{{ $b['enabled'] ? '' : '1' }}">
            <button type="submit" class="dc-toggle {{ $b['enabled'] ? 'on' : '' }}"
                    title="{{ $b['enabled'] ? 'Turn off' : 'Turn on' }}"><span></span></button>
          </form>
          @endif
          <div>
            <h2 class="dc-h" style="margin:0">{{ $b['label'] }}</h2>
            <p class="dc-sub" style="margin-bottom:0">
              @if (! empty($b['managed']))
                {{ $b['enabled'] ? 'Switched on for your shop by Intake.' : 'Off. Intake switches this on for its dealers.' }}
              @elseif($b['enabled'])
                Stored encrypted. Used only for your shop's cost &amp; availability.
              @else
                Turn on to import from the {{ $b['label'] }} catalog and add your account key.
              @endif
            </p>
          </div>
        </div>
        <div style="font-size:12px;color:var(--ia-text-dim);text-align:right">
          {{-- this said "connected" whenever a credential
               was STORED, so a distributor could show connected and
               auth_failed on the same card. It now reflects the last test. --}}
          @php $st = $b['sub']->last_sync_status; @endphp
          @if ($st === 'connected')
            <span style="color:var(--ia-link)">connected</span><br>
          @elseif ($st === 'auth_failed')
            <span style="color:var(--ia-bad)">credentials rejected</span><br>
          @elseif ($st === 'unreachable')
            {{-- not a credential problem. --}}
            <span style="color:var(--ia-warn,#D9A441)">couldn't reach it</span><br>
          @elseif ($b['hasKey'])
            <span style="color:var(--ia-text-dim)">saved, not tested</span><br>
          @endif
          {{ number_format($b['linked']) }} linked item{{ $b['linked'] === 1 ? '' : 's' }}
        </div>
      </div>

      @if($b['enabled'])

      @if (count($boxes) > 1)
        {{-- Position in words; the stored number never appears. Its own form so
             a reorder can't be read as a credential change. --}}
        <div style="display:flex;align-items:center;gap:10px;margin:14px 0;padding:9px 12px;
                    background:var(--ia-surface-2);border-radius:var(--ia-r-md);flex-wrap:wrap">
          <span style="font-size:12.5px;font-weight:600">
            {{ $i === 0 ? '1st' : ($i === 1 ? '2nd' : ($i === 2 ? '3rd' : ($i + 1) . 'th')) }} choice for product info
          </span>
          <span style="font-size:11.5px;color:var(--ia-text-dim);flex:1;min-width:200px">
            @if ($i === 0)
              Its name, description and specs are used when more than one distributor carries an item.
            @else
              Used only where higher-placed distributors don't carry the item.
            @endif
          </span>
          <form method="POST" action="{{ route('tenant.distributors.connection.priority') }}"
                style="display:flex;gap:5px;margin:0">
            @csrf
            <input type="hidden" name="distributor_code" value="{{ $b['code'] }}">
            <button class="dc-btn" name="direction" value="up" style="padding:5px 11px" @disabled($i === 0)>&uarr;</button>
            <button class="dc-btn" name="direction" value="down" style="padding:5px 11px" @disabled($i === count($boxes) - 1)>&darr;</button>
          </form>
        </div>
      @endif

      {{-- which list price this distributor's new items
           start at, and a check of where its items sit today. Its own form, so
           it never travels through the credential form (a blank field there
           means "keep the saved key"). --}}
      @if ($b['enabled'])
        <div class="dc-row" style="border-top:.5px solid var(--ia-border);padding-top:16px;margin-top:14px">
          <div class="dc-field" style="min-width:280px">
            <label>Price new items at</label>
            <form method="POST" action="{{ route('tenant.distributors.connection.pricing') }}" style="margin:0">
              @csrf
              <input type="hidden" name="distributor_code" value="{{ $b['code'] }}">
              <div style="display:inline-flex;border:1px solid var(--ia-border-strong);border-radius:var(--ia-r-md);overflow:hidden">
                @foreach (['msrp' => 'MSRP', 'map' => 'MAP'] as $val => $lbl)
                  <button type="submit" name="price_seed" value="{{ $val }}"
                          style="padding:8px 16px;font-size:13px;font-weight:600;border:0;cursor:pointer;
                                 {{ ($b['priceSeed'] ?? 'map') === $val
                                     ? 'background:var(--ia-accent);color:var(--ia-accent-text)'
                                     : 'background:transparent;color:var(--ia-text-dim)' }}">{{ $lbl }}</button>
                @endforeach
              </div>
            </form>
            <div style="font-size:11.5px;color:var(--ia-text-dim);margin-top:6px;line-height:1.5">
              Applies to items this distributor's imports create from now on. MAP is the lowest
              price you may advertise, so pricing there gives up the margin between the two.
              Prices you set yourself are never changed.
            </div>
          </div>
          <div class="dc-field" style="min-width:240px">
            <label>Pricing check</label>
            <button type="button" class="dc-btn" data-pricing-check="{{ $b['code'] }}">Check pricing against MAP / MSRP</button>
            <div style="font-size:11.5px;color:var(--ia-text-dim);margin-top:6px;line-height:1.5">
              See where this distributor's items sit today, and fix them in one go.
            </div>
          </div>
        </div>
      @endif

      {{-- MARKER-BOX-WAREHOUSES: this distributor's warehouses. "Count in my
           stock" is the register's star; "Ship online orders" is the
           Fulfillment tab's choice. Both save as they are switched. --}}
      @if ($b['enabled'])
        @php $wh = $b['wh']; @endphp
        <div class="dc-wh" data-wh-box data-code="{{ $b['code'] }}"
             style="border-top:.5px solid var(--ia-border);padding-top:16px;margin-top:14px">
          @if (! $wh['rows'])
            <div style="font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:var(--ia-text-dim);font-weight:600;margin-bottom:8px">Warehouse</div>
            <div style="font-size:12.5px;color:var(--ia-text-dim);line-height:1.5">
              None yet. {{ $b['label'] }} lists its warehouses with stock, so they appear here after the first
              refresh of your linked items{{ $b['hasKey'] ? '' : ', once the account is connected' }}.
            </div>
          @else
            <table class="dc-wh-t">
              <thead><tr>
                <th>Warehouse</th>
                <th class="n">Your items in stock</th>
                <th class="c">Count in my stock <span class="dc-tip" tabindex="0" data-tip="Which warehouses add up to the {{ $b['label'] }} stock number on the register and your items. The same as the stars in the register's stock panel. Your own stock and prices are not affected.">?</span></th>
                @if ($wh['can_ship'])
                  <th class="c">Ship online orders <span class="dc-tip" tabindex="0" data-tip="Online orders may ship straight from this warehouse. The order they are tried in is set on Online store, Fulfillment.">?</span></th>
                @endif
              </tr></thead>
              <tbody>
              @foreach ($wh['rows'] as $r)
                <tr>
                  <td title="{{ $r['full_name'] }}">
                    {{ $r['name'] }}
                    @if (! empty($r['closeout']))
                      <div class="dc-wh-sub">Limited, often end-of-line. Counts come from JBI's stock file, applied at the next refresh.</div>
                    @endif
                  </td>
                  <td class="n">{{ ! empty($r['closeout']) && ! $r['counts'] ? '—' : number_format($r['in_stock']) }}</td>
                  <td class="c">
                    @if (! empty($r['closeout']))
                      <button type="button" class="dc-toggle {{ $r['counts'] ? 'on' : '' }}" data-wh-closeout
                              aria-pressed="{{ $r['counts'] ? 'true' : 'false' }}" aria-label="Count {{ $r['name'] }} in my stock"><span></span></button>
                    @else
                      <button type="button" class="dc-toggle {{ $r['counts'] ? 'on' : '' }}" data-wh-count="{{ $r['code'] }}"
                              aria-pressed="{{ $r['counts'] ? 'true' : 'false' }}" aria-label="Count {{ $r['name'] }} in my stock"><span></span></button>
                    @endif
                  </td>
                  @if ($wh['can_ship'])
                    <td class="c">
                      @if ($r['ship'] === null)
                        <span class="dc-dim" title="This warehouse doesn't ship to your customers.">—</span>
                      @else
                        <button type="button" class="dc-toggle {{ $r['ship'] ? 'on' : '' }}" data-wh-ship="{{ $r['id'] }}"
                                aria-pressed="{{ $r['ship'] ? 'true' : 'false' }}" aria-label="Ship online orders from {{ $r['name'] }}"><span></span></button>
                        @if ($r['ship'] && $r['ship_pos'])
                          <span class="dc-wh-pos">{{ $r['ship_pos'] }} of {{ $wh['ship_total'] }}</span>
                        @endif
                      @endif
                    </td>
                  @endif
                </tr>
              @endforeach
              </tbody>
            </table>
            <div style="font-size:11.5px;color:var(--ia-text-dim);margin-top:7px;line-height:1.5">
              Switches save straight away. <span class="dc-wh-msg" aria-live="polite"></span>
              @if ($wh['can_ship'] && \Illuminate\Support\Facades\Route::has('tenant.storefront.settings'))
                Change the order online orders try them in on
                <a href="{{ route('tenant.storefront.settings', ['tab' => 'ful']) }}" style="color:var(--ia-link)">Online store, Fulfillment</a>.
              @endif
            </div>
          @endif
        </div>
      @endif

      @if (! empty($b['managed']))
        @include('tenant.distributors._stock-file')
      @endif

      <form method="POST" action="{{ route('tenant.distributors.connection.key') }}" style="margin-top:14px">
        @csrf
        <input type="hidden" name="distributor_code" value="{{ $b['code'] }}">

        <div class="dc-row">
          @if (! empty($b['platformSupplied']) && empty($b['managed']))
            <div class="dc-field" style="min-width:280px">
              <div style="font-size:12.5px;line-height:1.55;color:var(--ia-text-dim)">
                Intake holds the {{ $b['label'] }} login for every shop, so there is
                no key to enter. Switch it on, choose your vendor below, and save.
                Your cost, stock and next-available dates come through the same way as
                the other distributors, and stock for each warehouse is shown separately.
              </div>
            </div>
          @endif
          @foreach ($b['fields'] as $f)
            <div class="dc-field">
              <label>{{ $f['label'] }}</label>
              <input class="dc-input" type="{{ $f['type'] === 'password' ? 'text' : $f['type'] }}"
                     name="{{ $f['name'] }}" autocomplete="off"
                     {{-- each field hints at ITS OWN stored
                          value. Both BTI fields used to show the whole joined
                          credential, so the username box hinted at the password. --}}
                     placeholder="{{ $b['hints'][$f['name']] ?? ('paste your ' . $b['label'] . ' ' . strtolower($f['label'])) }}">
            </div>
          @endforeach
          @if (empty($b['managed']))
          <div class="dc-field" style="max-width:180px">
            <label>Account #</label>
            <input class="dc-input" type="text" name="account_number"
                   value="{{ $b['sub']->account_number }}"
                   placeholder="{{ strtoupper($b['code']) === 'JBI' ? 'needed for live stock' : 'optional' }}">
          </div>
          @endif
        </div>

        {{-- which vendor is this distributor --}}
        <div class="dc-row">
          <div class="dc-field" style="max-width:320px">
            <label>This distributor is which of your vendors?</label>
            <select class="dc-input" name="vendor_id">
              <option value="">Not linked — create one on first import</option>
              @foreach ($b['vendors'] as $v)
                <option value="{{ $v->id }}" @selected($b['linkedVendorId'] === $v->id)>
                  {{ $v->name }}@if($v->distributor_code && $v->distributor_code !== strtolower($b['code'])) (linked to {{ strtoupper($v->distributor_code) }})@endif
                </option>
              @endforeach
            </select>
            <div style="font-size:11.5px;color:var(--ia-text-dim);margin-top:5px;line-height:1.5">
              @if ($b['linkedVendorId'])
                Imported items, costs and stock attach to this vendor, and its
                free-freight minimum and program discount are what the
                lowest-price rule compares.
              @else
                Pick the vendor you already use for {{ $b['label'] }}. Leave it
                unlinked and the first import creates a separate vendor called
                {{ strtoupper($b['code']) }}, leaving your own record — and its
                freight minimum and discount — out of the picture.
              @endif
            </div>
          </div>
        </div>

        @if ($b['hasKey'] && empty($b['managed']))
          <div style="font-size:11.5px;color:var(--ia-text-dim);margin-bottom:10px">
            Leave a field blank to keep the value already saved for it.
          </div>
        @endif

        @if ($b['enabled'] && empty($b['managed']))
          {{-- MARKER-SUPPLY-RUN: what this box's cost and stock come from --}}
          @php $sr = $b['supplyRun'] ?? null; @endphp
          <div style="font-size:11.5px;color:var(--ia-text-dim);margin:0 0 10px;line-height:1.5">
            Cost and stock come from Intake's shared {{ $b['label'] }} run, fetched once for every shop
            @if ($sr && $sr->status === 'done') (last run finished {{ \Carbon\Carbon::parse($sr->finished_at)->diffForHumans() }}, {{ number_format($sr->linked) }} part numbers)
            @elseif ($sr && $sr->status === 'running') (a run is going now: {{ number_format($sr->processed) }} of {{ number_format($sr->linked) }} part numbers)
            @else (no run yet; the first is tonight) @endif.
            Refresh copies the latest run into your items; part numbers no run has seen yet are fetched straight away. Your received cost on an item always wins.
          </div>
        @endif

        {{-- a 30s form post with no feedback
             reads as a hung page. Say what's happening and why. --}}
        <div style="display:flex;gap:10px;margin-top:4px;flex-wrap:wrap;align-items:center">
          <button class="dc-btn primary" type="submit" data-dc-save>Save</button>
          @if (empty($b['managed']))
          <button class="dc-btn" type="submit" data-dc-test
                  data-dc-slow="{{ strtoupper($b['code']) === 'BTI' ? '1' : '0' }}"
                  formaction="{{ route('tenant.distributors.connection.test') }}">Test connection</button>
          @endif
          @if ($b['enabled'] && $b['hasKey'])
            {{-- this distributor only: cost, stock and warehouses for linked items --}}
            <button class="dc-btn" type="submit" data-sync-start data-sync-title="Refreshing {{ $b['label'] }}"
                    formaction="{{ route('tenant.distributors.connection.refresh') }}">Refresh stock &amp; cost</button>
          @endif
        </div>
        <div data-dc-testnote
             style="display:none;font-size:11.5px;color:var(--ia-text-dim);margin-top:9px;line-height:1.5"></div>
        @include('tenant.distributors._sync-progress', ['code' => $b['code'], 'state' => $b['progress']])
      </form>
      @endif
    </div>
  @endforeach

  {{-- the pricing check modal. --}}
  <script>
  // this script sits above the modal markup, so at
  // parse time the modal doesn't exist yet: the first version bailed out here
  // and the button did nothing. Wait for the document instead.
  document.addEventListener('DOMContentLoaded', function () {
    var bg = document.getElementById('pcModalBg');
    if (!bg) { return; }
    var body = document.getElementById('pcBody'), title = document.getElementById('pcTitle');
    var sweep = document.getElementById('pcSweep'), codeIn = document.getElementById('pcCode');
    var apply = document.getElementById('pcApply');
    var money = function (c) {
      return '$' + (Math.abs(c) / 100).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };
    var row = function (label, value, strong) {
      return '<div style="display:flex;justify-content:space-between;gap:12px;padding:11px 0;border-bottom:.5px solid var(--ia-border)'
        + (strong ? ';font-weight:600' : '')
        + '"><span>' + label + '</span><span style="font-family:var(--ia-font-mono)">' + value + '</span></div>';
    };

    document.querySelectorAll('[data-pricing-check]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var code = btn.getAttribute('data-pricing-check');
        title.textContent = code + ' pricing';
        body.innerHTML = 'Checking\u2026';
        sweep.style.display = 'none';
        bg.style.display = 'flex';

        fetch('{{ route('tenant.distributors.connection.pricing.check') }}?code=' + encodeURIComponent(code),
              { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (d) {
            if (!d || !d.ok) { body.innerHTML = 'Could not read this distributor&rsquo;s pricing.'; return; }
            var s = d.stats, t = s.target.toUpperCase(), other = t === 'MSRP' ? 'MAP' : 'MSRP';
            var html = row('At MSRP', s.at_msrp.toLocaleString())
              + row('At MAP', s.at_map.toLocaleString())
              + row('Priced by you', s.shop_priced.toLocaleString())
              + row('No price from the feed', s.no_price.toLocaleString())
              + row('Still at the import&rsquo;s price, movable to ' + t, s.change.toLocaleString(), true);

            if (s.change > 0 && !d.running) {
              html += '<div style="font-size:12px;color:var(--ia-text-dim);background:var(--ia-accent-soft);'
                + 'border:1px solid color-mix(in srgb, var(--ia-warn) 25%, transparent);border-radius:var(--ia-r-md);padding:10px 13px;margin-top:14px;line-height:1.55">'
                + '<b>What this does.</b> ' + s.change.toLocaleString() + ' items still at the price the import gave them move to '
                + t + ', ' + (s.delta_cents >= 0 ? 'raising' : 'lowering') + ' them by ' + money(s.delta_cents)
                + ' in total, ' + Math.abs(s.avg_pct) + '% each on average. Prices you set yourself, and items with no '
                + t + ', are left alone. It is recorded as one batch, so it can be put back from Catalog changes.</div>';
              apply.textContent = 'Move ' + s.change.toLocaleString() + ' items to ' + t;
              codeIn.value = d.code;
              sweep.style.display = '';
            } else if (d.running) {
              html += '<div style="font-size:12.5px;color:var(--ia-text-dim);margin-top:14px">A sweep is already running in the background.</div>';
            } else {
              html += '<div style="font-size:12.5px;color:var(--ia-text-dim);margin-top:14px">Nothing to change: every untouched price is already at '
                + t + '. Switch the setting to ' + other + ' to check the other way.</div>';
            }
            body.innerHTML = html;
          })
          .catch(function () { body.innerHTML = 'Could not read this distributor&rsquo;s pricing.'; });
      });
    });

    document.getElementById('pcClose').addEventListener('click', function () { bg.style.display = 'none'; });
    bg.addEventListener('click', function (e) { if (e.target === bg) { bg.style.display = 'none'; } });
  });
  </script>

  <script>
  (function () {
    document.querySelectorAll('[data-dc-test]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var form = btn.closest('form');
        if (!form) { return; }

        var slow = btn.getAttribute('data-dc-slow') === '1';
        var note = form.querySelector('[data-dc-testnote]');
        var save = form.querySelector('[data-dc-save]');

        // Let the submit proceed, then lock the row down on the next tick —
        // disabling before submit would drop the button's formaction.
        setTimeout(function () {
          btn.disabled = true;
          btn.textContent = slow ? 'Checking\u2026 about 30s' : 'Checking\u2026';
          if (save) { save.disabled = true; }
          if (note) {
            note.style.display = '';
            note.textContent = slow
              ? 'BTI has no status endpoint \u2014 the only address that answers rebuilds their entire stock feed on every request, so this takes about 30 seconds. Nothing is wrong; the page will reload with the result.'
              : 'Sending one authenticated request to confirm the credentials work.';
          }
        }, 0);
      });
    });
  })();
  </script>


  {{-- MARKER-BOX-WAREHOUSES: the switches save as they flip; a refusal flips them back and says why --}}
  <script>
  document.addEventListener('DOMContentLoaded', function () {
    var CSRF = @json(csrf_token());
    var urls = {
      count: @json(route('tenant.distributors.connection.warehouse.count')),
      ship: @json(route('tenant.distributors.connection.warehouse.ship')),
      option: @json(route('tenant.distributors.connection.option'))
    };
    document.querySelectorAll('[data-wh-box]').forEach(function (box) {
      var code = box.getAttribute('data-code');
      var msg = box.querySelector('.dc-wh-msg'), msgT = null;
      function say(t, bad) {
        msg.textContent = t; msg.classList.toggle('err', !!bad);
        clearTimeout(msgT); msgT = setTimeout(function () { msg.textContent = ''; }, bad ? 6000 : 2500);
      }
      box.addEventListener('click', function (e) {
        var b = e.target.closest('.dc-toggle');
        if (!b || b.disabled) { return; }
        var on = !b.classList.contains('on'), url, body;
        if (b.hasAttribute('data-wh-count')) {
          url = urls.count; body = { distributor_code: code, warehouse: b.getAttribute('data-wh-count'), on: on };
        } else if (b.hasAttribute('data-wh-ship')) {
          url = urls.ship; body = { warehouse_id: b.getAttribute('data-wh-ship'), on: on };
        } else if (b.hasAttribute('data-wh-closeout')) {
          url = urls.option; body = { distributor_code: code, option: 'include_closeout', value: on ? '1' : '0' };
        } else { return; }
        b.classList.toggle('on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); b.disabled = true;
        fetch(url, {
          method: 'POST', credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': CSRF },
          body: JSON.stringify(body)
        }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok && j.ok, j: j }; }); })
          .then(function (res) {
            b.disabled = false;
            if (res.ok) { say(res.j.message || 'Saved'); return; }
            b.classList.toggle('on', !on); b.setAttribute('aria-pressed', !on ? 'true' : 'false');
            say((res.j && res.j.message) || 'Not saved. Try again.', true);
          })
          .catch(function () {
            b.disabled = false; b.classList.toggle('on', !on); b.setAttribute('aria-pressed', !on ? 'true' : 'false');
            say('Not saved. Check your connection and try again.', true);
          });
      });
    });
  });
  </script>
  <div class="dc-card">
    <div style="font-size:12.5px;color:var(--ia-text-muted);padding:6px 0 2px">
      Each box refreshes its own distributor. To check every distributor at once and review
      what changed, use <a href="{{ route('tenant.distributors.attention') }}" style="color:var(--ia-link)">Catalog attention</a>.
    </div>
  </div>

  <div class="dc-card">
    <h2 class="dc-h">What your key unlocks</h2>
    <div class="dc-unlock"><span style="color:var(--ia-link)">&check;</span><div><b>Your dealer cost</b> — per-account pricing on every linked item.</div></div>
    <div class="dc-unlock"><span style="color:var(--ia-link)">&check;</span><div><b>Live availability</b> — per-warehouse stock on the item.</div></div>
    <div class="dc-unlock"><span style="color:var(--ia-link)">&check;</span><div><b>Pricing attention</b> — vanished cost/MAP/MSRP flags on items you stock.</div></div>
    <div class="dc-unlock"><span class="dc-dim">&cir;</span><div class="dc-dim">Without a key: catalog, MAP and MSRP are visible, but cost, availability and flags stay hidden.</div></div>
  </div>
</div>

{{-- the pricing check, in the app's own modal styles. --}}
<div id="pcModalBg" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:900;align-items:flex-start;justify-content:center;padding:48px 16px;overflow:auto">
  <div class="dc-card" style="width:100%;max-width:620px;margin:0" role="dialog" aria-label="Pricing check">
    <h2 class="dc-h" id="pcTitle">Pricing check</h2>
    <p class="dc-sub" id="pcSub">Where each item's price came from, and what it is now.</p>
    <div id="pcBody" style="font-size:13px">Loading…</div>
    <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:18px;flex-wrap:wrap">
      <button type="button" class="dc-btn" id="pcClose">Close</button>
      <form method="POST" action="{{ route('tenant.distributors.connection.pricing.sweep') }}" id="pcSweep" style="margin:0;display:none">
        @csrf
        <input type="hidden" name="distributor_code" id="pcCode" value="">
        <button type="submit" class="dc-btn primary" id="pcApply">Apply</button>
      </form>
    </div>
  </div>
</div>
@endsection
