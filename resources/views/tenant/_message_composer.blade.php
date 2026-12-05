{{-- MARKER-MESSAGE-COMPOSER: write to a customer from anywhere in admin, through
     the Unified Inbox (text or email), without leaving the page. Any element with
     data-ia-message='{"customerId":…,"name":…,"phone":…,"email":…,"sms":true,
     "aboutType":"appointment","aboutId":…,"aboutLabel":…,"channel":"sms"}'
     opens it. The message lands in the inbox tagged with what it's about.
     Included once by the tenant layout when the shop has the inbox. --}}
<div class="iam-back" id="iamBack" hidden>
  <form class="iam" id="iamForm" role="dialog" aria-modal="true" aria-labelledby="iamTitle" novalidate>
    <div class="iam-h">
      <div><div class="iam-t" id="iamTitle">Message</div><div class="iam-about" id="iamAbout"></div></div>
      <button type="button" class="iam-x" data-iam-close aria-label="Close">&times;</button>
    </div>
    <div class="iam-seg" id="iamSeg" role="radiogroup" aria-label="Send as">
      <label><input type="radio" name="channel" value="sms"> <span>Text</span> <small id="iamPhone"></small></label>
      <label><input type="radio" name="channel" value="email"> <span>Email</span> <small id="iamEmail"></small></label>
    </div>
    <textarea name="body" id="iamBody" class="ia-input" rows="5" maxlength="1200" required placeholder="Write your message…"></textarea>
    <div class="iam-foot">
      <span class="iam-msg" id="iamMsg" role="status" aria-live="polite"></span>
      <button type="button" class="ia-btn ia-btn--secondary ia-btn--sm" data-iam-close>Cancel</button>
      <button type="submit" class="ia-btn ia-btn--primary ia-btn--sm" id="iamSend">Send</button>
    </div>
    <div class="iam-done" id="iamDone" hidden>
      <b>Sent.</b> <span id="iamDoneText"></span>
      <div class="iam-foot"><a class="ia-btn ia-btn--secondary ia-btn--sm" id="iamOpen" href="#">Open in inbox</a><button type="button" class="ia-btn ia-btn--primary ia-btn--sm" data-iam-close>Done</button></div>
    </div>
  </form>
</div>
<style>
  /* buttons that took the place of tel:/sms:/mailto: links keep their tile looks */
  button.cmd-tile[data-ia-message],button.appt-m-tile[data-ia-message],button.ma-mcontact-tile[data-ia-message]{font:inherit;color:inherit;width:100%;cursor:pointer}
  .iam-back{position:fixed;inset:0;z-index:9990;background:rgba(0,0,0,.5);display:flex;align-items:center;justify-content:center;padding:16px}
  .iam-back[hidden],.iam [hidden]{display:none!important}
  .iam{width:100%;max-width:480px;background:var(--ia-surface);border:1px solid var(--ia-border-strong);border-radius:var(--ia-r-lg,12px);padding:20px;box-shadow:0 24px 60px rgba(0,0,0,.5)}
  .iam-h{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;margin-bottom:14px}
  .iam-t{font-size:16px;font-weight:700;color:var(--ia-text)}
  .iam-about{font-size:12px;color:var(--ia-text-muted);margin-top:2px}
  .iam-x{border:0;background:none;color:var(--ia-text-muted);font-size:22px;line-height:1;cursor:pointer;padding:0 4px}
  .iam-seg{display:flex;gap:6px;margin-bottom:10px;flex-wrap:wrap}
  .iam-seg label{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:99px;border:1px solid var(--ia-border-strong);font-size:12.5px;color:var(--ia-text-muted);cursor:pointer}
  .iam-seg label:has(input:checked){background:var(--ia-accent-soft);border-color:color-mix(in srgb,var(--ia-tint) 40%,transparent);color:var(--ia-text)}
  .iam-seg label[hidden]{display:none}
  .iam-seg input{position:absolute;opacity:0;pointer-events:none}
  .iam-seg small{color:var(--ia-text-dim);font-size:11.5px}
  .iam textarea{width:100%;resize:vertical;min-height:110px}
  .iam-foot{display:flex;align-items:center;gap:8px;justify-content:flex-end;margin-top:12px}
  .iam-msg{margin-right:auto;font-size:12px;color:var(--ia-bad)}
  .iam-done{font-size:13.5px;color:var(--ia-text-muted);padding:6px 0 0}
  .iam-done b{color:var(--ia-good)}
</style>
<script>
(function () {
  'use strict';
  var back = document.getElementById('iamBack'), form = document.getElementById('iamForm');
  if (!back || !form) return;
  var url = @json(route('tenant.inbox.start')), csrf = @json(csrf_token());
  var body = document.getElementById('iamBody'), msg = document.getElementById('iamMsg'), send = document.getElementById('iamSend');
  var done = document.getElementById('iamDone'), seg = document.getElementById('iamSeg');
  var cur = null, lastFocus = null;
  window.iaMessageOn = true;

  function open(d) {
    cur = d || {};
    lastFocus = document.activeElement;
    document.getElementById('iamTitle').textContent = 'Message ' + (cur.name || 'customer');
    document.getElementById('iamAbout').textContent = cur.aboutLabel ? 'About ' + cur.aboutLabel + ' · lands in the inbox' : 'Lands in the inbox';
    var canSms = !!(cur.phone && cur.sms !== false), canEmail = !!cur.email;
    var sms = seg.querySelector('[value=sms]'), em = seg.querySelector('[value=email]');
    sms.closest('label').hidden = !canSms; em.closest('label').hidden = !canEmail;
    document.getElementById('iamPhone').textContent = cur.phone || '';
    document.getElementById('iamEmail').textContent = cur.email || '';
    var ch = cur.channel === 'email' && canEmail ? 'email' : (canSms ? 'sms' : 'email');
    (ch === 'sms' ? sms : em).checked = true;
    body.value = cur.body || ''; msg.textContent = ''; send.disabled = false;
    form.querySelectorAll('.iam-seg, textarea, .iam > .iam-foot').forEach(function (el) { el.hidden = false; });
    done.hidden = true;
    if (!canSms && !canEmail) {
      msg.textContent = 'There is no phone or email for this customer yet. Add one on their profile.';
      send.disabled = true;
    }
    back.hidden = false;
    setTimeout(function () { body.focus(); }, 30);
  }
  function close() { back.hidden = true; cur = null; if (lastFocus && lastFocus.focus) lastFocus.focus(); }
  window.iaMessage = open;

  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-ia-message]');
    if (t) {
      e.preventDefault();
      if (t.classList.contains('is-disabled') || t.classList.contains('is-off')) return;
      var d = {}; try { d = JSON.parse(t.getAttribute('data-ia-message')); } catch (x) {}
      if (t.dataset.iaChannel) d.channel = t.dataset.iaChannel;
      open(d);
      return;
    }
    if (e.target.closest('[data-iam-close]') || e.target === back) close();
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !back.hidden) close(); });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (!cur) return;
    var text = body.value.trim();
    if (!text) { msg.textContent = 'Write a message first.'; body.focus(); return; }
    var fd = new FormData();
    fd.append('_token', csrf);
    fd.append('customer_id', cur.customerId);
    fd.append('body', text);
    fd.append('channel', (seg.querySelector('input:checked') || {}).value || 'sms');
    if (cur.aboutType && cur.aboutId) { fd.append('about_type', cur.aboutType); fd.append('about_id', cur.aboutId); }
    send.disabled = true; msg.textContent = '';
    send.textContent = 'Sending…';
    fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok && j.ok, j: j }; }); })
      .then(function (res) {
        send.textContent = 'Send'; send.disabled = false;
        if (!res.ok) {
          var m = res.j && (res.j.message || (res.j.errors && Object.values(res.j.errors)[0] && Object.values(res.j.errors)[0][0]));
          msg.textContent = m || 'That didn\'t send. Try again.';
          return;
        }
        form.querySelectorAll('.iam-seg, textarea, .iam > .iam-foot').forEach(function (el) { el.hidden = true; });
        document.getElementById('iamDoneText').textContent = 'It\'s in the inbox under ' + (cur.name || 'this customer') + '.';
        document.getElementById('iamOpen').href = res.j.url;
        done.hidden = false;
      })
      .catch(function () { send.textContent = 'Send'; send.disabled = false; msg.textContent = 'Couldn\'t reach Intake. Check your connection and try again.'; });
  });
})();
</script>
