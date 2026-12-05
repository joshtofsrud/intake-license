{{-- MARKER-UNIFIED-ADMIN: the work order header, shared by the one-item and
     many-item pages. Back link, what it is and its number, the customer, then
     the actions. Status lives in the steps under the header; the header only
     shows a status pill once the job is cancelled or refunded.

     Its buttons click the page's own controls (data-am-proxy), so every flow
     is the one the page already runs.
       $apStepSel    selector of a status step, e.g. '.appt-progress-step'
       $apReopenSel  selector of the page's Reopen button
       $apHeadClass  the page's own header class --}}
@php
  $hdStatus   = (string) $appointment->status;
  $hdSteps    = $pipelineSteps ?? \App\Support\AppointmentStatus::pipeline();
  $hdIdx      = array_search($hdStatus, $hdSteps, true);
  $hdNext     = ($hdIdx !== false && isset($hdSteps[$hdIdx + 1])) ? $hdSteps[$hdIdx + 1] : null;
  $hdAllowed  = \App\Support\AppointmentStatus::TRANSITIONS[$hdStatus] ?? [];
  if ($hdNext && ! in_array($hdNext, $hdAllowed, true)) { $hdNext = null; }
  $hdVerb     = ['confirmed' => 'Confirm', 'in_progress' => 'Start work', 'completed' => 'Mark completed'];
  $hdTerminal = \App\Support\AppointmentStatus::isTerminal($hdStatus);
  $hdTone     = match (\App\Support\AppointmentStatus::role($hdStatus)) {
    'awaiting' => 'due', 'scheduled' => 'res', 'active' => 'going', 'done' => 'done', 'cancelled' => 'late', default => 'off',
  };
  $hdIsSlots  = $apptIsTimeSlots ?? ((tenant()->booking_mode ?? 'drop_off') === 'time_slots');
  $hdName     = $appointment->customer ? $appointment->customer->fullName() : $appointment->customerName();
  $hdPhone    = preg_replace('/[^0-9+]/', '', (string) $appointment->customer_phone);
  $hdEmail    = (string) $appointment->customer_email;
  $hdSale     = $hdTerminal ? null : $appointment->openRegisterSale();
  $hdDue      = max(0, (int) $appointment->total_cents - (int) $appointment->paid_cents);
  $hdPay      = $hdSale && $hdDue > 0;
  $hdBack     = parse_url(route('tenant.appointments.show', $appointment->id), PHP_URL_PATH);
@endphp
<header class="sd-head ap-head {{ $apHeadClass ?? '' }}">
  <div class="sd-head-l">
    <a class="ap-back" href="{{ route('tenant.appointments.index') }}">← Appointments</a>
    <div class="sd-eyebrow">{{ $hdIsSlots ? 'Appointment' : 'Work order' }} <span class="rf-mono">{{ $appointment->ra_number }}</span></div>
    <h1 class="sd-hi">{{ $hdName }}@if($hdTerminal)<span class="rf-hpill"><span class="rf-st {{ $hdTone }}">{{ $statusLabels[$hdStatus] ?? ucfirst(str_replace('_', ' ', $hdStatus)) }}</span></span>@endif</h1>
  </div>
  <div class="sd-head-r">
    @if($hdMsg = \App\Support\MessageTarget::forAppointment($appointment))
      {{-- MARKER-MESSAGE-COMPOSER: text or email through the inbox, tagged with this work order --}}
      <button type="button" class="ia-btn ia-btn--secondary" data-ia-message="{{ \App\Support\MessageTarget::attr($hdMsg) }}">Message</button>
    @elseif($hdPhone || $hdEmail)
      <a class="ia-btn ia-btn--secondary" href="{{ $hdPhone ? 'sms:' . $hdPhone : 'mailto:' . $hdEmail }}" title="{{ $hdPhone ? 'Text ' . $appointment->customer_phone : 'Email ' . $hdEmail }}">Message</a>
    @endif
    @if(data_get(tenant()->settings, 'work_order_tag.enabled', true) || $hdIsSlots)
      <button type="button" class="ia-btn ia-btn--secondary" onclick="window.openPrintComposer ? openPrintComposer('appointment', '{{ $appointment->id }}', {type:'tag', number:'{{ $appointment->ra_number }}'}) : (window.openTagModal && openTagModal())">Print &amp; send</button>
    @endif
    @if(! $hdTerminal)
      <button type="button" class="ia-btn ia-btn--secondary" data-am-proxy=".appt-b-reschedule-btn">Reschedule</button>
      @if($hdNext)
        <button type="button" class="ia-btn {{ $hdPay ? 'ia-btn--secondary' : 'ia-btn--primary' }}" data-am-proxy='{{ $apStepSel }}[data-status="{{ $hdNext }}"]'>{{ $hdVerb[$hdNext] ?? 'Mark ' . ($statusLabels[$hdNext] ?? $hdNext) }} →</button>
      @endif
      @if($hdPay)
        <a class="ia-btn ia-btn--primary" href="{{ route('tenant.register.index', []) }}?resume={{ $hdSale->id }}&{{ http_build_query(['return_to' => $hdBack, 'return_label' => 'Back to ' . $appointment->ra_number]) }}">Take payment · <span class="rf-mono">{{ format_money($hdDue) }}</span></a>
      @endif
    @else
      <button type="button" class="ia-btn ia-btn--secondary" data-am-proxy="{{ $apReopenSel }}">Reopen</button>
    @endif
  </div>
</header>
