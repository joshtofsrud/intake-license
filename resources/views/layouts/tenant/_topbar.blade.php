{{-- ================================================================
     MARKER-UNIFIED-ADMIN: the top bar (desktop, 1024px and up).

     One bar across every admin page: the sidebar toggle, the shop, the
     location, search, the clock, inbox, notes, alerts and the account
     menu. Everything here used to sit in the sidebar's identity block.
     Phones keep their own header (_mobile-header) and never draw this.
     ================================================================ --}}
@php
  // the logo variant that reads on the look's dark backdrop
  $tbLogo = \App\Support\ColorHelper::pickLogo($currentTenant, \App\Support\AdminLook::defaults()['ia-bg']);
  $tbLogoHeight = max(16, min(34, (int) ($currentTenant->logo_size_admin ?? 26)));
  $tbUser = $authUser ?? null;
  $tbPunch = null;
  $tbOnClock = false;
  $tbShowClock = $tbUser && empty($pinLockPending) && ! $tbUser->exempt_from_timeclock;
  if ($tbShowClock) {
      $tbPunch = \App\Models\Tenant\TenantTimePunch::openFor($currentTenant->id, $tbUser->id);
      $tbOnClock = (bool) $tbPunch;
  }
  $tbMins = $tbPunch ? $tbPunch->minutes() : 0;
@endphp
<nav class="ia-topbar" aria-label="Shop and account">

  <button type="button" class="ia-sb-collapse-btn" id="ia-sb-collapse"
          aria-label="Collapse sidebar" aria-expanded="true" title="Collapse sidebar  [">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
         stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <rect x="3" y="4" width="18" height="16" rx="3"/><path d="M9 4v16"/>
    </svg>
  </button>

  <a href="{{ route('tenant.dashboard') }}" class="ia-tb-brand" aria-label="{{ $currentTenant->name }}: dashboard">
    @if($tbLogo)
      <img src="{{ $tbLogo }}" alt="{{ $currentTenant->name }}" style="height:{{ $tbLogoHeight }}px">
    @else
      <span class="ia-tb-mark">{{ strtoupper(substr($currentTenant->name, 0, 1)) }}</span>
      <span class="ia-tb-name">{{ $currentTenant->name }}</span>
    @endif
  </a>

  {{-- draws nothing unless this person works at two or more locations --}}
  @include('layouts.tenant._location-switcher')

  <button type="button" class="ia-tb-search" data-ar-search aria-label="Search (Cmd/Ctrl-K)">
    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
    <span>Search customers, sales, appointments</span><kbd>⌘K</kbd>
  </button>

  <div class="ia-tb-right">
    {{-- the clock: one tap to clock in; on the clock it opens the account
         menu, where Clock out lives, so a stray click can't end a shift --}}
    @if($tbShowClock)
      @if($tbOnClock)
        <button type="button" class="ia-tb-clock" data-tb-account
                title="On the clock. Clock out is in your account menu.">On the clock · {{ intdiv($tbMins, 60) }}h {{ $tbMins % 60 }}m</button>
      @else
        <form method="POST" action="{{ route('tenant.timeclock.in') }}" class="ia-tb-clock-form">
          @csrf<input type="hidden" name="source" value="lock_screen">
          <button type="submit" class="ia-tb-clock is-off" title="You're not clocked in">Clock in</button>
        </form>
      @endif
    @endif

    {{-- inbox, notes, alerts; also carries the search dialog --}}
    @include('layouts.tenant._attention-row')

    @if($tbUser)
    <details class="ia-sb-user-details" data-loc-switcher="root" data-tb-account-menu>
      <summary class="ia-sb-user-row {{ is_impersonating() ? 'is-impersonating' : '' }}" aria-haspopup="menu" aria-label="Account menu"
               title="{{ $tbUser->name }}{{ is_impersonating() ? ' (impersonating)' : '' }}">
        <div class="ia-sb-user-avatar">{{ strtoupper(substr($tbUser->name, 0, 2)) }}</div>
      </summary>
      <div class="ia-sb-user-menu" role="menu">
        <div class="ia-tb-who">
          <b>{{ $tbUser->name }}</b>
          <span>{{ ucfirst($tbUser->role) }}</span>
          {{-- persistent chrome, so the state is always visible without a
               bar sitting on top of the page. --}}
          @if(is_impersonating())
            <div class="ia-sb-imp-badge">Impersonating</div>
          @endif
        </div>

        @if(is_impersonating())
          <a href="{{ config('app.url') }}/admin/impersonate/stop" class="ia-sb-imp-stop" role="menuitem">
            <span class="ia-sb-imp-dot" aria-hidden="true"></span>
            <span>
              <span class="ia-sb-imp-title">Stop impersonating</span>
              <span class="ia-sb-imp-sub">Their PIN lock is bypassed</span>
            </span>
          </a>
        @endif

        {{-- punch without leaving the page. Hidden for anyone exempt from
             the clock; shows elapsed time when on shift. --}}
        @if(! $tbUser->exempt_from_timeclock)
          <form method="POST" action="{{ $tbOnClock ? route('tenant.timeclock.out') : route('tenant.timeclock.in') }}" style="margin:0">
            @csrf
            <button type="submit" class="ia-sb-user-menu-item" role="menuitem">
              @if($tbOnClock)
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/>
                </svg>
                <span>Clock out<span style="opacity:.5"> · {{ intdiv($tbMins, 60) }}h {{ $tbMins % 60 }}m</span></span>
              @else
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <circle cx="12" cy="12" r="9"/><polyline points="12 8 12 12 14 15"/>
                </svg>
                <span>Clock in</span>
              @endif
            </button>
          </form>
        @endif

        {{-- MARKER-FLOAT-SIDEBAR: this person's sidebar style --}}
        <form method="POST" action="{{ route('tenant.sidebar.set') }}" style="margin:0" class="ia-sb-float-form">
          @csrf
          <input type="hidden" name="admin_sidebar" value="{{ ($adminSidebar ?? 'locked') === 'float' ? 'locked' : 'float' }}">
          <button type="submit" class="ia-sb-user-menu-item" role="menuitem">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              @if(($adminSidebar ?? 'locked') === 'float')
                <rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18"/>
              @else
                <rect x="2" y="3" width="20" height="18" rx="3"/><rect x="5" y="6" width="5" height="12" rx="1.5"/>
              @endif
            </svg>
            <span>{{ ($adminSidebar ?? 'locked') === 'float' ? 'Sidebar without a panel' : 'Sidebar as a panel' }}</span>
          </button>
        </form>

        {{-- switch user (PIN tier only). Never on the demo: it asks for a
             PIN and a password no visitor can know. Hidden while
             impersonating: the page refuses, and a dead end is worse than
             leaving it out. --}}
        @if($currentTenant->pin_tier_active && ! $currentTenant->is_demo && ! is_impersonating())
        <a href="{{ route('tenant.switch') }}" class="ia-sb-user-menu-item" role="menuitem">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
               stroke="currentColor" stroke-width="2" stroke-linecap="round"
               stroke-linejoin="round" aria-hidden="true">
            <path d="M16 3h5v5"/><path d="M21 3l-7 7"/>
            <path d="M8 21H3v-5"/><path d="M3 21l7-7"/>
          </svg>
          <span>Switch user</span>
        </a>
        @endif

        <button type="button" class="ia-sb-user-menu-item"
                onclick="document.getElementById('logout-form').submit()"
                role="menuitem">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
               stroke="currentColor" stroke-width="2" stroke-linecap="round"
               stroke-linejoin="round" aria-hidden="true">
            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
            <polyline points="16 17 21 12 16 7"/>
            <line x1="21" y1="12" x2="9" y2="12"/>
          </svg>
          <span>Sign out</span>
        </button>
      </div>
    </details>
    @endif
  </div>

  {{-- Logout form (referenced by the account menu) --}}
  <form id="logout-form" method="POST" action="{{ route('tenant.logout') }}" style="display:none">
    @csrf
  </form>
</nav>
<script>
  // "On the clock" opens the account menu, where Clock out is.
  document.addEventListener('click', function (e) {
    if (!e.target.closest || !e.target.closest('[data-tb-account]')) return;
    var m = document.querySelector('[data-tb-account-menu]');
    if (m) { e.stopImmediatePropagation(); m.open = true; }
  }, true);
</script>
