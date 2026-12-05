{{-- team list (replaces old team/index.blade.php) --}}
@extends('layouts.tenant.app')
@php
  $pageTitle = 'Team';
  $me        = Auth::guard('tenant')->user();
  $pinModeOn = $currentTenant->pin_tier_active;
@endphp

@push('styles')
<style>
.tm-invite { background:var(--ia-surface); border:0.5px solid var(--ia-border); border-radius:var(--ia-r-lg); padding:20px 24px; margin-bottom:24px; display:none; }
.tm-invite.open { display:block; }
.tm-name { font-weight:500; font-size:13px; }
.tm-name-sub { font-size:11px; color:var(--ia-text-dim); margin-top:1px; }
.tm-me-tag { display:inline-block; margin-left:6px; font-size:9.5px; font-weight:500; padding:1px 6px; border-radius:8px; background:var(--ia-accent); color:var(--ia-accent-text); }
.tm-avatar { width:30px; height:30px; border-radius:50%; background:var(--ia-accent); color:var(--ia-accent-text); display:inline-flex; align-items:center; justify-content:center; font-size:11px; font-weight:600; flex-shrink:0; }
.tm-row-clickable { cursor:pointer; }
.tm-row-clickable:hover td { background:rgba(255,255,255,.025); }
.tm-row-me td { background:var(--ia-accent-soft); }
/* MARKER-RESOURCE-TYPES: Calendar column + "not on team" rows */
.tm-cal { display:flex; align-items:center; gap:9px; font-size:12.5px; }
.tm-cal-dot { width:10px; height:10px; border-radius:3px; flex:none; }
.tm-orphan td { background:color-mix(in srgb, var(--ia-warn) 4%, transparent); }
.tm-orphan-av { width:30px; height:30px; border-radius:50%; border:1px dashed color-mix(in srgb, var(--ia-warn) 55%, transparent); color:var(--ia-warn); display:inline-flex; align-items:center; justify-content:center; font-size:11px; font-weight:600; flex-shrink:0; }
.tm-orphan-sub { font-size:11px; color:var(--ia-warn); margin-top:1px; }
.tm-match { display:none; margin:2px 0 14px; padding:10px 12px; border-radius:var(--ia-r-md); background:color-mix(in srgb, var(--ia-tint) 7%, transparent); border:0.5px solid color-mix(in srgb, var(--ia-tint) 30%, transparent); font-size:12.5px; align-items:center; gap:10px; }
.tm-match.is-on { display:flex; }
.tm-inv-opt { display:flex; align-items:center; gap:9px; font-size:12.5px; color:var(--ia-text-muted); margin:6px 0 14px; }
</style>
@endpush

@section('content')
<div class="ia-page-head">
  <div class="ia-page-head-left">
    <h1 class="ia-page-title">Team</h1>
    <p class="ia-page-subtitle">{{ $members->count() }} {{ Str::plural('member', $members->count()) }}
      @if($pinModeOn) · PIN mode on @endif
    </p>
  </div>
  <div class="ia-page-actions">
    @if($me->isOwner())
      <a href="{{ route('tenant.team.roles') }}" class="ia-btn ia-btn--ghost">Roles & access</a>
      <a href="{{ route('tenant.team.devices') }}" class="ia-btn ia-btn--ghost">All devices</a>
      <a href="{{ route('tenant.team.policy') }}" class="ia-btn ia-btn--ghost">Sign-in policy</a>
    @endif
    @if($me->isManager())
      {{-- seats used, and no Invite button once the plan is full --}}
      @php $seatLim = tenant()->seatLimit(); $seatUsed = tenant()->seatCount(); @endphp
      @if($seatLim !== null)
        <span style="font-size:12.5px;color:var(--ia-text-muted);align-self:center">{{ $seatUsed }} of {{ $seatLim }} team members</span>
      @endif
      @if(tenant()->canAddSeat())
        <button type="button" class="ia-btn ia-btn--primary" id="invite-toggle">+ Invite member</button>
      @else
        <span style="font-size:12.5px;align-self:center">Your plan is full — upgrade to add more.</span>
      @endif
    @endif
  </div>
</div>

@if($me->isManager())
<div class="tm-invite" id="invite-card">
  <div style="font-size:13px;font-weight:500;margin-bottom:16px">Invite a team member</div>
  <form method="POST" action="{{ route('tenant.team.store') }}">
    @csrf
    <input type="hidden" name="calendar" value="{{ old('calendar', 1) }}" id="tm-cal-input">
    <input type="hidden" name="link_resource_id" value="" id="tm-link-input">
    <div class="ia-input-grid-3">
      <div class="ia-form-group">
        <label class="ia-form-label">Name <span class="ia-required">*</span></label>
        <input type="text" name="name" class="ia-input" value="{{ old('name') }}" required id="tm-name-input" autocomplete="off">
      </div>
      <div class="ia-form-group">
        <label class="ia-form-label">Email <span class="ia-required">*</span></label>
        <input type="email" name="email" class="ia-input" value="{{ old('email') }}" required>
      </div>
      <div class="ia-form-group">
        <label class="ia-form-label">Role <span class="ia-required">*</span></label>
        <select name="role" class="ia-input">
          <option value="staff"   @selected(old('role') === 'staff')>Staff</option>
          <option value="manager" @selected(old('role') === 'manager')>Manager</option>
          {{-- a shop can have several owners; only an
               owner can create one. --}}
          @if($me->isOwner())
            <option value="owner" @selected(old('role') === 'owner')>Owner</option>
          @endif
        </select>
        @if($me->isOwner())
          <div style="font-size:11px;color:var(--ia-text-dim);margin-top:5px">Owners get full access including billing. A shop can have more than one.</div>
        @endif
      </div>
    </div>
    {{-- MARKER-RESOURCE-TYPES --}}
    <div class="tm-match" id="tm-match">
      <span class="tm-cal-dot" id="tm-match-dot"></span>
      <span style="flex:1"><strong style="font-weight:500" id="tm-match-name"></strong> is already a calendar column — this invite links to it.</span>
    </div>
    <div class="tm-inv-opt" id="tm-cal-opt">
      <button type="button" class="ia-toggle ia-toggle--sm {{ old('calendar', 1) ? 'on' : '' }}" id="tm-cal-toggle"><span class="ia-toggle-sr">Show on calendar</span></button>
      <span>Show on calendar</span>
    </div>
    <div style="display:flex;gap:8px;margin-top:4px">
      <button type="submit" class="ia-btn ia-btn--primary ia-btn--sm">Send invite</button>
      <button type="button" class="ia-btn ia-btn--ghost ia-btn--sm" id="invite-cancel">Cancel</button>
    </div>
  </form>
</div>
@endif

@if(session('error'))
  <div class="ia-flash ia-flash--error" style="margin-bottom:16px">{{ session('error') }}</div>
@endif

{{-- persistent, copyable invite link banner --}}
@if(session('invite_url'))
<div style="border:0.5px solid color-mix(in srgb, var(--ia-good) 40%, transparent);background:color-mix(in srgb, var(--ia-good) 10%, transparent);border-radius:var(--ia-r-lg);padding:16px 20px;margin-bottom:24px">
  <div style="font-size:13px;font-weight:600;color:var(--ia-good);margin-bottom:6px">&#10003; Invite sent to {{ session('invite_name') }}</div>
  <div style="font-size:12.5px;color:var(--ia-text-muted);margin-bottom:12px">We emailed a setup link to {{ session('invite_email') }}. If it doesn't arrive, copy the link and send it to them directly.</div>
  <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
    <input type="text" value="{{ session('invite_url') }}" readonly onclick="this.select()"
      style="flex:1;min-width:220px;font-family:ui-monospace,monospace;font-size:12px;color:var(--ia-text);background:var(--ia-surface-2);border:0.5px solid var(--ia-border);border-radius:8px;padding:9px 11px">
    <button type="button" class="ia-btn ia-btn--secondary ia-btn--sm"
      onclick="navigator.clipboard.writeText('{{ session('invite_url') }}').then(()=>{ this.textContent='Copied'; })">Copy link</button>
  </div>
</div>
@endif

<div class="ia-card ia-card--tight" style="margin-bottom:20px;font-size:12px;color:var(--ia-text-dim)">
  <strong style="color:var(--ia-text)">Owner</strong> — full access including billing &nbsp;·&nbsp;
  <strong style="color:var(--ia-text)">Manager</strong> — full access except billing &nbsp;·&nbsp;
  <strong style="color:var(--ia-text)">Staff</strong> — appointments and customers only
</div>

<div class="ia-table-wrap">
  <table class="ia-table">
    <thead>
      <tr>
        <th>Name</th>
        <th>Role</th>
        <th title="On = a bookable column on the calendar. Off = can sign in, not bookable.">Calendar</th>
        <th>Status</th>
        @if($pinModeOn)<th>PIN</th>@endif
        {{-- devices + last-seen columns removed --}}
        <th></th>
      </tr>
    </thead>
    <tbody>
      @foreach($members as $member)
      @php $isMe = $member->id === $me->id; @endphp
      <tr class="tm-row-clickable @if($isMe) tm-row-me @endif"
          onclick="window.location.href='{{ $isMe ? route('tenant.account.index') : route('tenant.team.show', $member->id) }}'">
        <td>
          <div style="display:flex;align-items:center;gap:10px">
            <div class="tm-avatar">{{ strtoupper(substr($member->name, 0, 2)) }}</div>
            <div>
              <div class="tm-name">{{ $member->name }}@if($isMe)<span class="tm-me-tag">you</span>@endif</div>
              <div class="tm-name-sub">{{ $member->email }}</div>
            </div>
          </div>
        </td>
        <td><span class="ia-badge">{{ ucfirst($member->role) }}</span></td>
        @php $col = $columnFor->get($member->id); $calOn = $col && $col->is_active; @endphp
        <td onclick="event.stopPropagation()">
          <div class="tm-cal">
            @if($me->isManager())
              <button type="button" class="ia-toggle ia-toggle--sm tm-cal-switch {{ $calOn ? 'on' : '' }}"
                      data-member="{{ $member->id }}" data-name="{{ $member->name }}"
                      data-upcoming="{{ $col ? (int) ($upcoming[$col->id] ?? 0) : 0 }}"
                      data-column="{{ $col?->id }}"
                      data-match="{{ isset($memberMatch[$member->id]) ? $memberMatch[$member->id]->id : '' }}"
                      title="{{ $calOn ? 'On the calendar' : 'Off the calendar' }}"><span class="ia-toggle-sr">Calendar</span></button>
            @endif
            <span class="tm-cal-label">
              @if($calOn)<span class="tm-cal-dot" style="background:{{ $col->color_hex }};display:inline-block;vertical-align:-1px;margin-right:6px"></span>{{ $col->subtitle ?: 'On calendar' }}@else<span style="color:var(--ia-text-dim)">Off</span>@endif
            </span>
          </div>
        </td>
        <td>
          @if(in_array((string) $member->id, $pendingInvites, true))
            <span class="ia-badge ia-badge--pending">Invited</span>
          @elseif($member->is_active)
            <span class="ia-badge ia-badge--completed">Active</span>
          @else
            <span class="ia-badge ia-badge--cancelled">Inactive</span>
          @endif
        </td>
        @if($pinModeOn)
        <td>
          @php
            $pinLocked = $member->pin_locked_until && $member->pin_locked_until->isFuture();
            $hasPin    = (bool) $member->pin_hash;
          @endphp
          @if($pinLocked)
            <span class="ia-badge ia-badge--cancelled">Locked</span>
          @elseif($hasPin)
            <span class="ia-badge ia-badge--completed">Set</span>
          @else
            <span class="ia-badge ia-badge--pending">Not set</span>
          @endif
        </td>
        @endif
        <td style="text-align:right;color:var(--ia-text-dim);font-family:var(--ia-font-mono);font-size:14px">›</td>
      </tr>
      @endforeach
      {{-- MARKER-RESOURCE-TYPES: people on the calendar who have no login --}}
      @foreach($orphans as $o)
      <tr class="tm-orphan">
        <td>
          <div style="display:flex;align-items:center;gap:10px">
            <div class="tm-orphan-av">{{ strtoupper(substr($o->name, 0, 2)) }}</div>
            <div>
              <div class="tm-name">{{ $o->name }}</div>
              <div class="tm-orphan-sub">On the calendar, not on the team</div>
            </div>
          </div>
        </td>
        <td><span style="color:var(--ia-text-dim)">—</span></td>
        <td><div class="tm-cal"><span class="tm-cal-dot" style="background:{{ $o->color_hex }}"></span>{{ $o->subtitle ?: 'On calendar' }}</div></td>
        <td colspan="{{ $pinModeOn ? 3 : 2 }}" style="text-align:right">
          @if($me->isManager() && isset($orphanMatch[$o->id]))
            {{-- MARKER-RESOURCE-LINK: same name as a team member with no column --}}
            <form method="POST" action="{{ route('tenant.resources.link', $o->id) }}" style="display:inline">
              @csrf
              <input type="hidden" name="member_id" value="{{ $orphanMatch[$o->id]->id }}">
              <button type="submit" class="ia-btn ia-btn--primary ia-btn--sm" title="Joins this column to their team login — appointments stay">Link to {{ \Illuminate\Support\Str::before($orphanMatch[$o->id]->name, ' ') ?: $orphanMatch[$o->id]->name }}'s login</button>
            </form>
          @elseif($me->isManager() && tenant()->canAddSeat())
            <button type="button" class="ia-btn ia-btn--primary ia-btn--sm tm-orphan-invite" data-name="{{ $o->name }}" data-resource="{{ $o->id }}">Invite</button>
          @elseif($me->isManager())
            <span style="font-size:12px;color:var(--ia-text-dim)">Plan full</span>
          @endif
        </td>
      </tr>
      @endforeach
    </tbody>
  </table>
</div>

{{-- MARKER-RESOURCE-LINK: turning a member on when a column already has their name --}}
@if($me->isManager())
<div class="ia-confirm-backdrop" id="tm-link-dialog" style="display:none">
  <form method="POST" action="" class="ia-confirm-card" id="tm-link-form" style="max-width:420px">
    @csrf
    <input type="hidden" name="member_id" id="tm-link-member">
    <div class="ia-confirm-title" id="tm-link-title">Use the existing column?</div>
    <div class="ia-confirm-message">It keeps its appointments and history.</div>
    <div class="ia-confirm-actions">
      <button type="button" class="ia-confirm-btn" id="tm-link-cancel">Cancel</button>
      <button type="button" class="ia-confirm-btn" id="tm-link-new">Make a new column</button>
      <button type="submit" class="ia-confirm-btn ia-confirm-btn--primary">Use existing</button>
    </div>
  </form>
</div>
@endif

{{-- MARKER-RESOURCE-TYPES: taking someone off the calendar (in-app dialog) --}}
@if($me->isManager())
<div class="ia-confirm-backdrop" id="tm-off-dialog" style="display:none">
  <div class="ia-confirm-card" style="max-width:420px">
    <div class="ia-confirm-title" id="tm-off-title">Take them off the calendar?</div>
    <div class="ia-confirm-message" style="margin-bottom:14px">Their column hides. Past appointments and reports stay with them.</div>
    <div id="tm-off-move" style="display:none">
      <label class="ia-label" style="display:block;margin-bottom:5px" id="tm-off-move-label"></label>
      <select class="ia-input" style="width:100%" id="tm-off-target">
        @foreach($moveTargets as $mt)
          <option value="{{ $mt->id }}" data-column="{{ $mt->id }}">{{ $mt->name }}{{ $mt->isPool() ? ' (pool)' : '' }}</option>
        @endforeach
      </select>
    </div>
    <div class="ia-confirm-actions" style="margin-top:20px">
      <button type="button" class="ia-confirm-btn" id="tm-off-cancel">Cancel</button>
      <button type="button" class="ia-confirm-btn ia-confirm-btn--primary" id="tm-off-go">Take off calendar</button>
    </div>
  </div>
</div>
@endif
@endsection

@push('scripts')
<script>
  var t = document.getElementById('invite-toggle');
  var c = document.getElementById('invite-card');
  var x = document.getElementById('invite-cancel');
  if (t) t.addEventListener('click', function(){ c.classList.add('open'); t.style.display='none'; });
  if (x) x.addEventListener('click', function(){ c.classList.remove('open'); t.style.display=''; });
  @if($errors->any() || session('error'))
    c && c.classList.add('open');
  @endif

  // MARKER-RESOURCE-TYPES ───────────────────────────────────────────
  (function () {
    var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var orphans = {!! json_encode($orphans->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'color' => $o->color_hex])->values(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
    function toast(ok, msg) { if (window.IntakeToast) IntakeToast[ok ? 'success' : 'error'](msg); }

    // invite card: Show on calendar + link to an existing column with that name
    var calTog = document.getElementById('tm-cal-toggle'), calIn = document.getElementById('tm-cal-input');
    var nameIn = document.getElementById('tm-name-input'), linkIn = document.getElementById('tm-link-input');
    var match = document.getElementById('tm-match'), calOpt = document.getElementById('tm-cal-opt');
    if (calTog) calTog.addEventListener('click', function () { calTog.classList.toggle('on'); calIn.value = calTog.classList.contains('on') ? 1 : 0; });
    function checkMatch() {
      if (!nameIn) return;
      var v = nameIn.value.trim().toLowerCase();
      var hit = orphans.find(function (o) { return o.name.trim().toLowerCase() === v; });
      linkIn.value = hit ? hit.id : '';
      match.classList.toggle('is-on', !!hit);
      calOpt.style.display = hit ? 'none' : '';
      if (hit) { document.getElementById('tm-match-name').textContent = hit.name; document.getElementById('tm-match-dot').style.background = hit.color; }
    }
    if (nameIn) nameIn.addEventListener('input', checkMatch);
    document.querySelectorAll('.tm-orphan-invite').forEach(function (b) {
      b.addEventListener('click', function () {
        if (c) c.classList.add('open');
        if (t) t.style.display = 'none';
        nameIn.value = b.getAttribute('data-name');
        checkMatch();
        var email = c.querySelector('input[name=email]');
        if (email) email.focus();
        c.scrollIntoView({ behavior: 'smooth', block: 'center' });
      });
    });

    // Calendar switch per member
    var dlg = document.getElementById('tm-off-dialog'), pending = null;
    function closeDlg() { dlg.classList.remove('is-shown'); setTimeout(function () { dlg.style.display = 'none'; }, 150); pending = null; }
    function send(btn, on, moveTo, newColumn) {
      btn.classList.add('is-busy');
      var body = { on: on ? 1 : 0 };
      if (moveTo) body.move_to = moveTo;
      if (newColumn) body.new_column = 1;
      return fetch("{{ url('admin/team') }}/" + btn.getAttribute('data-member') + '/calendar', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
        body: JSON.stringify(body),
      }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok && j.ok, j: j }; }); })
        .then(function (res) {
          btn.classList.remove('is-busy');
          if (!res.ok && res.j && res.j.match) { openLink(btn, res.j.match); return false; }
          toast(res.ok, (res.j && res.j.message) || 'Could not update the calendar');
          if (res.ok) setTimeout(function () { window.location.reload(); }, 700);
          return res.ok;
        }).catch(function () { btn.classList.remove('is-busy'); toast(false, 'Could not update — check your connection'); return false; });
    }
    document.querySelectorAll('.tm-cal-switch').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.stopPropagation();
        if (btn.classList.contains('is-busy')) return;
        if (!btn.classList.contains('on')) {
          if (btn.getAttribute('data-match')) { openLink(btn, btn.getAttribute('data-match')); return; }
          send(btn, true);
          return;
        }
        pending = btn;
        var n = parseInt(btn.getAttribute('data-upcoming') || '0', 10);
        var first = btn.getAttribute('data-name').split(' ')[0];
        document.getElementById('tm-off-title').textContent = 'Take ' + first + ' off the calendar?';
        var move = document.getElementById('tm-off-move'), sel = document.getElementById('tm-off-target');
        Array.from(sel.options).forEach(function (o) { o.hidden = o.getAttribute('data-column') === btn.getAttribute('data-column'); });
        var firstOk = Array.from(sel.options).find(function (o) { return !o.hidden; });
        if (n > 0 && !firstOk) {
          toast(false, first + ' has ' + n + ' upcoming appointments and there is no other column to move them to. Add one on Resources first.');
          pending = null;
          return;
        }
        if (firstOk) sel.value = firstOk.value;
        move.style.display = n > 0 ? '' : 'none';
        document.getElementById('tm-off-move-label').textContent = n + ' upcoming ' + (n === 1 ? 'appointment' : 'appointments') + ' — move to';
        dlg.style.display = 'flex';
        requestAnimationFrame(function () { dlg.classList.add('is-shown'); });
      });
    });
    // MARKER-RESOURCE-LINK
    var ldlg = document.getElementById('tm-link-dialog'), linkBtn = null;
    function openLink(btn, columnId) {
      linkBtn = btn;
      document.getElementById('tm-link-form').action = "{{ url('admin/resources') }}/" + columnId + '/link';
      document.getElementById('tm-link-member').value = btn.getAttribute('data-member');
      document.getElementById('tm-link-title').textContent = 'Use the existing ' + btn.getAttribute('data-name') + ' column?';
      ldlg.style.display = 'flex';
      requestAnimationFrame(function () { ldlg.classList.add('is-shown'); });
    }
    function closeLink() { ldlg.classList.remove('is-shown'); setTimeout(function () { ldlg.style.display = 'none'; }, 150); }
    if (ldlg) {
      document.getElementById('tm-link-cancel').addEventListener('click', closeLink);
      ldlg.addEventListener('click', function (e) { if (e.target === ldlg) closeLink(); });
      document.getElementById('tm-link-new').addEventListener('click', function () { closeLink(); if (linkBtn) send(linkBtn, true, null, true); });
    }

    if (dlg) {
      document.getElementById('tm-off-cancel').addEventListener('click', closeDlg);
      dlg.addEventListener('click', function (e) { if (e.target === dlg) closeDlg(); });
      document.getElementById('tm-off-go').addEventListener('click', function () {
        if (!pending) return;
        var btn = pending, n = parseInt(btn.getAttribute('data-upcoming') || '0', 10);
        var target = n > 0 ? document.getElementById('tm-off-target').value : null;
        closeDlg();
        send(btn, false, target);
      });
    }
  })();
</script>
@endpush
