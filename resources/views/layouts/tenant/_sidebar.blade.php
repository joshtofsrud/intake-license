{{-- ================================================================
     MARKER-UNIFIED-ADMIN: the sidebar is the menu and nothing else. The
     shop logo, search, inbox, notes, alerts, the location switcher and the
     account menu moved to the top bar (_topbar). The collapse toggle is
     there too, at the left end of the bar.
     ================================================================ --}}
<aside class="ia-sidebar {{ is_impersonating() ? 'is-impersonating' : '' }}" aria-label="Menu">

  {{-- Primary nav --}}
  @include('layouts.tenant._nav-items')

  {{-- stage 6: offline sync status. Rendered server-side in the online
       state, identical to renderSidebarBlock()'s output, so the pill is
       present at first paint instead of appearing once the script runs.
       offline-sync.js replaces this with the same markup on init; if the
       connection is actually down, navigator.onLine corrects it in
       milliseconds. Gated on the same addon check renderMounts() uses. --}}
  <div id="ioMountSidebar">
    @php
      // resolved here rather than inherited: these partials render before
      // the layout's $ioEnabled block runs.
      $ioStatusEnabled = app()->bound('tenant')
          && app(\App\Services\FeatureAccessService::class)->hasAddon(app('tenant'), 'offline_sync');
    @endphp
    @if($ioStatusEnabled)
      <div class="io-status io-srow" role="button" tabindex="0" aria-label="Offline sync status and settings">
        <span class="io-dot"></span>
        <span>Online</span>
        <span class="io-chev">&#9662;</span>
      </div>
    @endif
  </div>

  {{-- Bottom: brand footer (respects show_intake_branding) --}}
  <div class="ia-sidebar-bottom">
    @include('layouts.tenant._brand-footer')
  </div>

</aside>
