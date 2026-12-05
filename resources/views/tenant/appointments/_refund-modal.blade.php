{{-- MARKER-WORK-ORDER-REFUND: give back any part of what was paid on this work order.
     Open with woRefundOpen() (defaults to the overage if there is one, else everything paid),
     or woRefundOpen(cents). Included once per work order page. --}}
@php
  $woPaid     = (int) $appointment->payments->sum('amount_cents');
  $woOverage  = max(0, $woPaid - (int) $appointment->total_cents);
  $woHasCard  = $appointment->sales()->whereNotNull('stripe_payment_intent_id')->exists() && (bool) ($currentTenant->direct_payments_enabled ?? tenant()?->direct_payments_enabled);
@endphp
<style>
  .wor-bg{position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.6);display:none;align-items:center;justify-content:center;padding:20px}
  .wor-bg.on{display:flex}
  .wor{background:var(--ia-surface);border:.5px solid var(--ia-border-strong,var(--ia-border));border-radius:14px;max-width:420px;width:100%;padding:22px;color:var(--ia-text)}
  .wor h3{font-size:16px;font-weight:600;margin:0 0 4px}
  .wor .sub{font-size:12.5px;color:var(--ia-text-muted);margin-bottom:16px}
  .wor label{display:block;font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--ia-text-muted);margin:0 0 6px}
  .wor input:not([type=checkbox]),.wor select{width:100%;box-sizing:border-box;padding:9px 12px;background:var(--ia-surface-2);border:.5px solid var(--ia-border);border-radius:8px;color:var(--ia-text);font:inherit;font-size:14px;margin-bottom:14px}
  .wor .amt{display:flex;align-items:center;gap:6px}
  .wor .amt span{opacity:.5;margin-bottom:14px}
  .wor .quick{display:flex;gap:6px;margin:-8px 0 14px}
  .wor .quick button{border:.5px solid var(--ia-border);background:none;color:var(--ia-text-muted);border-radius:99px;padding:4px 10px;font:inherit;font-size:12px;cursor:pointer}
  .wor .quick button:hover{color:var(--ia-text)}
  .wor .hint{font-size:11.5px;color:var(--ia-warn);margin:-8px 0 14px;line-height:1.4}
  .wor .msg{font-size:12.5px;min-height:16px;margin-bottom:10px;color:var(--ia-bad)}
  .wor .foot{display:flex;gap:10px}
  .wor .foot .ia-btn{flex:1}
</style>
<div class="wor-bg" id="woRefund" onclick="if(event.target===this)woRefundClose()">
  <div class="wor" role="dialog" aria-modal="true" aria-labelledby="woRefundT">
    <h3 id="woRefundT">Refund</h3>
    <div class="sub">{{ format_money($woPaid) }} paid on this work order.@if($woOverage > 0) Customer overpaid by {{ format_money($woOverage) }}.@endif</div>
    <label for="woRefundAmt">Amount</label>
    <div class="amt"><span>$</span><input id="woRefundAmt" type="number" min="0.01" step="0.01" max="{{ number_format($woPaid / 100, 2, '.', '') }}"></div>
    <div class="quick">
      @if($woOverage > 0)<button type="button" onclick="woRefundSet({{ $woOverage }})">The overage</button>@endif
      <button type="button" onclick="woRefundSet({{ $woPaid }})">Everything paid</button>
    </div>
    <label for="woRefundMethod">How it goes back</label>
    <select id="woRefundMethod" onchange="woRefundMethod()">
      <option value="cash">Cash</option>
      <option value="card">Card</option>
      <option value="check">Check</option>
      <option value="store_credit">Store credit</option>
      <option value="mark_paid">Already handled (record only)</option>
    </select>
    <div class="hint" id="woRefundCardHint" hidden>{{ $woHasCard ? 'Goes back to the card it was paid with, through Stripe.' : 'No card charge on this work order, so this only records it. Return the money on your card terminal.' }}</div>
    <label for="woRefundNote">Reason <span id="woRefundOpt" style="text-transform:none;letter-spacing:0">(optional)</span></label>
    <input id="woRefundNote" type="text" maxlength="500" placeholder="e.g. part didn't fit, labor adjusted">
    @php $woEmail = $appointment->customer?->email; @endphp
    @if($woEmail)
      <label style="display:flex;align-items:center;gap:8px;font-size:13px;margin:0 0 12px;cursor:pointer;text-transform:none;letter-spacing:0;color:var(--ia-text)"><input type="checkbox" id="woRefundEmail" checked style="width:16px;height:16px;margin:0;accent-color:var(--ia-switch-on)"> Email the customer <span style="color:var(--ia-text-muted)">{{ $woEmail }}</span></label>
    @else
      <div style="font-size:12px;color:var(--ia-text-muted);margin:0 0 12px">No email on file, so the customer won't be emailed.</div>
    @endif
    <div class="msg" id="woRefundMsg"></div>
    <div class="foot">
      <button type="button" class="ia-btn ia-btn--ghost" onclick="woRefundClose()">Cancel</button>
      <button type="button" class="ia-btn ia-btn--primary" id="woRefundGo" onclick="woRefundSend()">Refund</button>
    </div>
  </div>
</div>
<script>
(function () {
  var PAID = {{ $woPaid }}, OVER = {{ $woOverage }}, URL = @json(route('tenant.register.appointment-refund')), APPT = @json((string) $appointment->id);
  var $ = function (id) { return document.getElementById(id); };
  function money(c) { return '$' + (c / 100).toFixed(2); }
  function reasonNeeded() { var c = Math.round(parseFloat($('woRefundAmt').value || 0) * 100); return c > OVER; }
  function paint() {
    $('woRefundOpt').textContent = reasonNeeded() ? '(needed)' : '(optional)';
    $('woRefundGo').textContent = 'Refund ' + money(Math.round(parseFloat($('woRefundAmt').value || 0) * 100));
  }
  window.woRefundSet = function (c) { $('woRefundAmt').value = (c / 100).toFixed(2); $('woRefundMsg').textContent = ''; paint(); };
  window.woRefundMethod = function () { $('woRefundCardHint').hidden = $('woRefundMethod').value !== 'card'; };
  window.woRefundOpen = function (c) {
    woRefundSet(typeof c === 'number' ? c : (OVER > 0 ? OVER : PAID));
    $('woRefundNote').value = ''; woRefundMethod(); if ($('woRefundEmail')) $('woRefundEmail').checked = true;
    $('woRefund').classList.add('on'); setTimeout(function () { $('woRefundAmt').focus(); }, 30);
  };
  window.woRefundClose = function () { $('woRefund').classList.remove('on'); };
  $('woRefundAmt').addEventListener('input', function () { $('woRefundMsg').textContent = ''; paint(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && $('woRefund').classList.contains('on')) woRefundClose(); });
  window.woRefundSend = function () {
    var cents = Math.round(parseFloat($('woRefundAmt').value || 0) * 100), msg = $('woRefundMsg'), note = $('woRefundNote').value.trim();
    if (!(cents > 0)) { msg.textContent = 'Enter an amount greater than zero.'; return; }
    if (cents > PAID) { msg.textContent = 'That is more than the ' + money(PAID) + ' paid.'; return; }
    if (cents > OVER && !note) { msg.textContent = 'Add a reason. It goes on the payment record.'; $('woRefundNote').focus(); return; }
    var btn = $('woRefundGo'); btn.disabled = true; btn.textContent = 'Refunding…';
    fetch(URL, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': (document.querySelector('meta[name=csrf-token]') || {}).content || '' },
      body: JSON.stringify({ appointment_id: APPT, amount_cents: cents, method: $('woRefundMethod').value, notes: note, notify: $('woRefundEmail') ? $('woRefundEmail').checked : false }) })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (b) { return { ok: r.ok, b: b }; }); })
      .then(function (res) {
        if (res.ok && res.b.ok) { location.reload(); return; }
        btn.disabled = false; paint();
        msg.textContent = (res.b && (res.b.error || res.b.message)) || 'That didn’t go through. Nothing was refunded.';
      }, function () { btn.disabled = false; paint(); msg.textContent = 'Couldn’t reach the server. Nothing was refunded.'; });
  };
})();
</script>
