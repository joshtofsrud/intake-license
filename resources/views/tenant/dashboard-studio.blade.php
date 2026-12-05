@extends($dashLayout ?? 'layouts.tenant.app'){{-- MARKER-DASH-PREVIEW: master admin's preview draws the same page in layouts.tenant.preview --}}
{{-- MARKER-DASH-STUDIO: the Studio dashboard frame — the date, greeting and
     actions, the layout switch, then the template's rows (numbers, Needs you,
     the queue beside the calendar and today). Search lives in the top bar on
     a desktop. Motion runs once on load and never on the quiet refresh; it is
     off for anyone whose device asks for less motion. --}}
@php
  $see ??= \App\Support\Dashboard\BlockAccess::for(auth('tenant')->user());
  $sd = $studio ?? null;
  $sdLoc = null;
  if (tenant()?->multi_location_enabled && session('current_location_id')) {
      $sdLoc = \App\Models\Tenant\TenantLocation::where('tenant_id', tenant()->id)->whereKey(session('current_location_id'))->value('name');
  }
@endphp
@section('title', 'Dashboard')
@section('mobile-fab', $see->can('register') ? 'walk-in' : 'new-booking')
@push('styles')
  <link rel="stylesheet" href="{{ asset('css/tenant/dashboard-simple.css') }}?v={{ filemtime(public_path('css/tenant/dashboard-simple.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/tenant/dashboard-studio.css') }}?v={{ filemtime(public_path('css/tenant/dashboard-studio.css')) }}">
@endpush

@section('content')
<div class="sd sd-dash" id="sd" data-sd-root>{{-- sd-dash: the dashboard's own phone and tablet rules (the rental desk shares .sd and keeps its own) --}}
  @php
    // MARKER-UNIFIED-ADMIN: the date sits over the greeting on a desktop and leads the summary on a phone
    $sdDate = $sd['date'] ?? $greeting['date_long'];
    $sdSum  = $sd['summary'] ?? '';
    $sdKeys = \App\Support\Dashboard\Layout::blockKeys($dashRows);
    $sdNeed = in_array('studio_needs', $sdKeys, true) ? collect($attention['cards'] ?? [])->filter(fn ($c) => ($c['count'] ?? 0) > 0)->count() : 0;
    $sdHello = rtrim(\App\Support\Dashboard\BriefView::hello(['name' => null] + $greeting), '.');
  @endphp
  <header class="sd-head" id="sdHead">
    <div class="sd-head-l">
      <div class="sd-eyebrow">{{ $sdDate }}</div>
      <h1 class="sd-hi">{{ $sdHello }}@if (! empty($greeting['name'])), <em>{{ $greeting['name'] }}</em>@endif</h1>
      <p class="sd-sub" data-sd-live="summary"><span class="sd-sub-date">{{ $sdDate }}{{ $sdSum ? ' · ' : '' }}</span>@if ($sdNeed)<span class="sd-sub-need"><a href="#sdNy">{{ $sdNeed }} {{ $sdNeed === 1 ? 'thing needs' : 'things need' }} you</a>{{ $sdSum ? ' · ' : '' }}</span>@endif{{ $sdSum }}</p>
    </div>
    <div class="sd-head-r">
      {{-- phone and tablet only: on a desktop the search lives in the top bar --}}
      <button type="button" class="sd-search" data-ar-search aria-label="Search">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        <span>Search customers, jobs, items</span>
      </button>
      {{-- phone: the layout switch and Customize fold into this one button, beside the search --}}
      <button type="button" class="sd-viewbtn" data-sd-view aria-expanded="false" aria-controls="sdHeadBar" aria-label="Dashboard layout and Customize">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="3" y="3" width="8" height="8" rx="2.5"/><rect x="13" y="3" width="8" height="8" rx="2.5"/><path d="M3 15h10M3 19h10"/><rect x="16" y="14" width="5" height="7" rx="1.5"/></svg>
      </button>
      <div class="sd-sw-top">@include('tenant.dashboard._switch')</div>
      @if ($see->can('register'))
        <a href="{{ route('tenant.register.index') }}" class="ia-btn ia-btn--secondary sd-hide-m">New sale</a>
      @endif
      @if ($see->can('schedule'))
        <a href="{{ route('tenant.appointments.index', ['new' => 1]) }}" class="ia-btn ia-btn--primary sd-hide-m">New booking</a>
      @endif
    </div>
    <div class="sd-head-bar" id="sdHeadBar">
      @include('tenant.dashboard._switch', ['flat' => true])
      @if ($sdLoc)
        <span class="sd-loc" title="Jobs with no location show at every location">Showing {{ $sdLoc }} · jobs with no location show everywhere</span>
      @endif
      <span class="sd-head-sp"></span>
      @include('tenant.dashboard._customize_button')
    </div>
  </header>

  @include('tenant.dashboard._rows')

  <p class="sd-legend"><i aria-hidden="true"></i>Live · updates every 30 seconds · figures are for today in your time zone · sales are payments taken, less refunds</p>
</div>
<div class="sd-pop" id="sdPop" role="tooltip" hidden></div>
@include('tenant.dashboard._customize_panel')
{{-- pinned reports sit in the template when it places the block; otherwise under the page as before --}}
@if (! in_array('pinned_reports', $sdKeys, true))
  @include('tenant.dashboard._pinned_reports')
@endif
@endsection

@push('scripts')
  <script src="{{ asset('js/tenant/dashboard-studio.js') }}?v={{ filemtime(public_path('js/tenant/dashboard-studio.js')) }}" defer></script>
@endpush
