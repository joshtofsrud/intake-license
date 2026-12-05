{{-- Block: Special orders (Studio). MARKER-UNIFIED-ADMIN
     The open special orders that need someone first: late from the vendor,
     arrived and waiting, still to order, then on their way. Each row opens
     its order. Only drawn for people who can open Special orders. --}}
@php $sdSo = $studio['special'] ?? null; @endphp
@if ($sdSo)
<section class="sd-so sd-in" style="--d:180ms" data-sd-live="special">
  <div class="sd-sec-h">
    <div><h2>{{ $dashBlock['title'] ?? 'Special orders' }}</h2>@if ($sdSo['open'] > count($sdSo['rows']))<span>{{ count($sdSo['rows']) }} of {{ $sdSo['open'] }} open</span>@endif</div>
    <a class="sd-link" href="{{ route('tenant.special-orders.index') }}">All →</a>
  </div>
  <div class="sd-panel">
    @forelse ($sdSo['rows'] as $r)
      <a class="sd-so-r" href="{{ $r['url'] }}">
        <span><b>{{ $r['name'] }}</b><small>{{ $r['sub'] }}</small></span>
        <span class="sd-pill {{ $r['tone'] }}">{{ $r['label'] }}</span>
      </a>
    @empty
      <a class="sd-so-r none" href="{{ route('tenant.special-orders.index') }}"><span><b>Nothing on order</b><small>Start one from a sale, a work order or the Special orders page</small></span><span class="ar" aria-hidden="true">→</span></a>
    @endforelse
  </div>
</section>
@endif
