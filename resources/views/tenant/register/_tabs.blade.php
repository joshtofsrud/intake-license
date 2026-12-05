{{-- The Register's tabs, one list for every Register page (they had drifted:
     four pages were missing Registers). $regTab is the active one;
     $regCustomOpen is the open custom-item count, where the page has it. --}}
@php
  $regTabs = [
    'transaction'    => ['Transaction',         'tenant.register.index'],
    'history'        => ['Transaction History', 'tenant.register.history.index'],
    'custom-items'   => ['Custom items',        'tenant.register.custom-items'],
    'quotes'         => ['Quotes',              'tenant.register.quotes.index'],
    'layaways'       => ['Layaways',            'tenant.register.layaways.index'],
    'registers'      => ['Registers',           'tenant.register.registers'],
    'reconciliation' => ['Reconciliation',      'tenant.register.reconciliation'],
    'settings'       => ['Settings',            'tenant.register.settings'],
  ];
@endphp
@foreach($regTabs as $regKey => [$regLabel, $regRoute])
  @if(\Illuminate\Support\Facades\Route::has($regRoute))
  <a href="{{ route($regRoute) }}" class="reg-tab-link {{ ($regTab ?? '') === $regKey ? 'active' : '' }}">{{ $regLabel }}@if($regKey === 'custom-items' && ($regCustomOpen ?? 0) > 0) <span class="ci-tabn">{{ $regCustomOpen }}</span>@endif</a>
  @endif
@endforeach
