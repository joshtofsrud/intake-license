{{-- MARKER-UNIFIED-ADMIN: the few facts that sit beside the status steps. --}}
@php
  $fxSlots = $apptIsTimeSlots ?? ((tenant()->booking_mode ?? 'drop_off') === 'time_slots');
  $fxTime  = $appointment->appointment_time ? \Carbon\Carbon::parse($appointment->appointment_time)->format('g:i A') : null;
  $fxRes   = $appointment->resource;
@endphp
<div class="ap-facts">
  <span>{{ $fxSlots ? 'Booked for' : 'Drop-off' }} <b>{{ $appointment->appointment_date->format('D, M j') }}{{ $fxTime ? ' · ' . $fxTime : '' }}</b></span>
  @if(! $fxSlots && $appointment->promised_at)
    <span>Promised <b>{{ tlocal_date($appointment->promised_at) }}</b></span>
  @endif
  @if($fxRes)
    <span>With <b>{{ $fxRes->name }}</b></span>
  @endif
  @if(isset($fxExtra) && $fxExtra)
    <span>{{ $fxExtra }}</span>
  @endif
</div>
