{{-- MARKER-DASH-TEMPLATES: the dashboard layout switch. It was a row of labeled
     buttons that made switching look like the most important thing on the page;
     now it's one small icon button (the current layout's icon) that opens a short
     menu, the same as on a phone. $flat = true draws just the menu list, for
     places that already sit inside a menu (the phone Studio button).
     $segStyle positions the button where a page needs it. --}}
@php
  $flat     = $flat ?? false;
  $segStyle = $segStyle ?? null;
  $vpIcons  = \App\Support\Dashboard\DashboardTemplates::ICONS;
  $vpCur    = $activeTemplate['label'] ?? 'Dashboard';
@endphp
@if (count($switchTemplates) > 1)
@php ob_start(); @endphp
  <div class="ia-viewpick-menu" role="menu">
    <div class="ia-viewpick-h">Dashboard layout</div>
    @foreach ($switchTemplates as $sw)
      @php
        $swIcon = $vpIcons[$sw['icon']] ?? $vpIcons['overview'];
        $swBeta = $sw['beta'] ? '<span class="ia-viewpick-beta">Beta</span>' : '';
      @endphp
      @if ($sw['key'] === $activeTemplate['key'])
        <span class="ia-viewpick-item on" role="menuitemradio" aria-checked="true">{!! $swIcon !!}<span>{{ $sw['label'] }}</span>{!! $swBeta !!}<svg class="ia-viewpick-tick" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg></span>
      @else
        <form method="POST" action="{{ route('tenant.dashboard.view') }}">
          @csrf<input type="hidden" name="view" value="{{ $sw['key'] }}">
          <button type="submit" class="ia-viewpick-item" role="menuitemradio" aria-checked="false">{!! $swIcon !!}<span>{{ $sw['label'] }}</span>{!! $swBeta !!}</button>
        </form>
      @endif
    @endforeach
  </div>
@php $vpMenu = ob_get_clean(); @endphp
@if ($flat)
  <div class="ia-viewpick is-flat">{!! $vpMenu !!}</div>
@else
  <details class="ia-viewpick"@if ($segStyle) style="{{ $segStyle }}"@endif>
    <summary title="Dashboard layout: {{ $vpCur }}" aria-label="Dashboard layout: {{ $vpCur }}">{!! $vpIcons[$activeTemplate['icon'] ?? 'overview'] ?? $vpIcons['overview'] !!}</summary>
    {!! $vpMenu !!}
  </details>
  @once
  <script>
    // close the layout menu on a click elsewhere or Esc
    document.addEventListener('click', function (e) {
      document.querySelectorAll('details.ia-viewpick[open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') document.querySelectorAll('details.ia-viewpick[open]').forEach(function (d) { d.removeAttribute('open'); });
    });
  </script>
  @endonce
@endif
@endif
