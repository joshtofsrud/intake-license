@extends('layouts.tenant.app')
@php
  $pageTitle = 'Resources';
  // MARKER-RESOURCE-TYPES: Person · Equipment · Pool
  $unlinked   = $members->reject(fn ($m) => in_array((string) $m->id, $linkedIds, true))->values();
  $usedColors = $resources->where('is_active', true)->pluck('color_hex')->map(fn ($c) => strtoupper($c))->all();
  $freeColor  = collect($swatches)->first(fn ($s) => ! in_array(strtoupper($s), $usedColors, true)) ?? $swatches[0];
  $roleLabel  = fn ($r) => ucfirst((string) $r);
  $icons = [
    'person'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg>',
    'equipment' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="7" width="18" height="10" rx="2"/><path d="M7 17v3M17 17v3"/></svg>',
    'pool'      => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16M4 12h16M4 17h10"/></svg>',
  ];
@endphp

@section('content')

<div class="ia-page-head">
  <div class="ia-page-head-left">
    <h1 class="ia-page-title">Resources</h1>
    <p class="ia-page-subtitle">The columns of your calendar.</p>
  </div>
</div>

@if(session('flash'))
  <div class="ia-flash ia-flash--success" style="margin-bottom:16px">{{ session('flash') }}</div>
@endif
@if(session('error'))
  <div class="ia-flash ia-flash--error" style="margin-bottom:16px">{{ session('error') }}</div>
@endif
@if($errors->any())
  <div class="ia-flash ia-flash--error" style="margin-bottom:16px">{{ $errors->first() }}</div>
@endif

{{-- copyable invite link, same as the Team page --}}
@if(session('invite_url'))
<div class="rs-invite-banner">
  <div class="rs-invite-banner-title">&#10003; Invite sent to {{ session('invite_name') }}</div>
  <div class="rs-invite-banner-sub">We emailed a setup link to {{ session('invite_email') }}. If it doesn't arrive, copy the link and send it to them.</div>
  <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
    <input type="text" value="{{ session('invite_url') }}" readonly onclick="this.select()" class="rs-invite-banner-url">
    <button type="button" class="ia-btn ia-btn--secondary ia-btn--sm"
      onclick="navigator.clipboard.writeText('{{ session('invite_url') }}').then(()=>{ this.textContent='Copied'; })">Copy link</button>
  </div>
</div>
@endif

{{-- legend: what each kind is (some of it happens off-screen) --}}
<div class="ia-card ia-card--tight" style="margin-bottom:20px;font-size:12px;color:var(--ia-text-dim)">
  <strong style="color:var(--ia-text)">Person</strong> — linked to a team login &nbsp;·&nbsp;
  <strong style="color:var(--ia-text)">Equipment</strong> — bench, bay or station, no login &nbsp;·&nbsp;
  <strong style="color:var(--ia-text)">Pool</strong> — unclaimed work, staff claim it into their column
</div>

{{-- ───────────── Add ───────────── --}}
<div class="ia-card" style="padding:18px 20px;margin-bottom:20px">
  <div class="rs-add-head">
    <h2 class="ia-h3" style="margin:0">Add a resource</h2>
    <div class="rs-seg" id="rs-type-seg" role="tablist">
      <button type="button" class="is-on" data-kind="person">{!! $icons['person'] !!}Person</button>
      <button type="button" data-kind="equipment">{!! $icons['equipment'] !!}Equipment</button>
      <button type="button" data-kind="pool">{!! $icons['pool'] !!}Pool</button>
    </div>
  </div>

  {{-- Person · someone already on the team --}}
  <form method="POST" action="{{ route('tenant.resources.store') }}" class="rs-pane {{ $unlinked->isNotEmpty() ? 'is-on' : '' }}" data-pane="person">
    @csrf
    <input type="hidden" name="kind" value="person">
    <div class="rs-fields">
      <div class="rs-f rs-f-name">
        <label class="ia-label">Team member</label>
        <select name="member_id" class="ia-input" id="rs-member-sel">
          @foreach($unlinked as $m)
            <option value="{{ $m->id }}">{{ $m->name }} · {{ $roleLabel($m->role) }}{{ $m->is_active ? '' : ' (invited)' }}</option>
          @endforeach
          @foreach($members->filter(fn ($m) => in_array((string) $m->id, $linkedIds, true)) as $m)
            <option disabled>{{ $m->name }} · already on calendar</option>
          @endforeach
          <option value="__new">+ New person…</option>
        </select>
      </div>
      <div class="rs-f rs-f-sub">
        <label class="ia-label">Calendar label (optional)</label>
        <input type="text" name="subtitle" maxlength="120" placeholder="e.g. Senior tech" class="ia-input">
      </div>
      <div class="rs-f"><label class="ia-label">Color</label>@include('tenant.resources._color', ['selected' => $freeColor, 'name' => 'color_hex', 'rid' => null])</div>
      <div class="rs-f rs-f-cap"><label class="ia-label">Daily cap</label><input type="number" name="max_appointments_per_day" min="0" placeholder="No cap" class="ia-input"></div>
      <button type="submit" class="ia-btn ia-btn--primary">Add to calendar</button>
    </div>
  </form>

  {{-- Person · new --}}
  <form method="POST" action="{{ route('tenant.resources.store') }}" class="rs-pane {{ $unlinked->isEmpty() ? 'is-on' : '' }}" data-pane="person-new">
    @csrf
    <input type="hidden" name="kind" value="person">
    <input type="hidden" name="send_invite" value="{{ $canInvite && ! $seatsFull ? 1 : 0 }}" id="rs-send-invite">
    <div class="rs-fields">
      <div class="rs-f rs-f-name"><label class="ia-label">Name</label><input type="text" name="name" maxlength="120" required placeholder="e.g. Maya Rodriguez" class="ia-input" value="{{ old('name') }}"></div>
      <div class="rs-f rs-f-name rs-inv-only"><label class="ia-label">Email</label><input type="email" name="email" maxlength="255" placeholder="maya@email.com" class="ia-input" id="rs-new-email" value="{{ old('email') }}"></div>
      <div class="rs-f rs-inv-only" style="width:120px"><label class="ia-label">Role</label>
        <select name="role" class="ia-input">
          <option value="staff">Staff</option>
          <option value="manager">Manager</option>
          @if($isOwner)<option value="owner">Owner</option>@endif
        </select>
      </div>
      <div class="rs-f"><label class="ia-label">Color</label>@include('tenant.resources._color', ['selected' => $freeColor, 'name' => 'color_hex', 'rid' => null])</div>
      <div class="rs-f rs-f-cap"><label class="ia-label">Daily cap</label><input type="number" name="max_appointments_per_day" min="0" placeholder="No cap" class="ia-input"></div>
      <button type="submit" class="ia-btn ia-btn--primary" id="rs-new-btn">{{ $canInvite && ! $seatsFull ? 'Add & invite' : 'Add without login' }}</button>
    </div>
    <div class="rs-sub-opt">
      @if($canInvite && ! $seatsFull)
        <label><button type="button" class="ia-toggle ia-toggle--sm on" id="rs-invite-toggle"><span class="ia-toggle-sr">Send team invite</span></button>Send team invite</label>
      @elseif($seatsFull)
        <span>Your plan's team seats are full — they'll be added without a login. <a href="{{ route('tenant.team.index') }}">Team</a></span>
      @else
        <span>Only a manager or owner can send invites — they'll be added without a login.</span>
      @endif
      @if($unlinked->isNotEmpty())
        <button type="button" class="rs-link" id="rs-back-members">← Pick someone from your team</button>
      @endif
    </div>
  </form>

  {{-- Equipment --}}
  <form method="POST" action="{{ route('tenant.resources.store') }}" class="rs-pane" data-pane="equipment">
    @csrf
    <input type="hidden" name="kind" value="equipment">
    <div class="rs-fields">
      <div class="rs-f rs-f-name"><label class="ia-label">Name</label><input type="text" name="name" maxlength="120" required placeholder="e.g. Bench 2" class="ia-input"></div>
      <div class="rs-f rs-f-sub"><label class="ia-label">Subtitle (optional)</label><input type="text" name="subtitle" maxlength="120" placeholder="e.g. Back room" class="ia-input"></div>
      <div class="rs-f"><label class="ia-label">Color</label>@include('tenant.resources._color', ['selected' => $freeColor, 'name' => 'color_hex', 'rid' => null])</div>
      <div class="rs-f rs-f-cap"><label class="ia-label">Daily cap</label><input type="number" name="max_appointments_per_day" min="0" placeholder="No cap" class="ia-input"></div>
      <button type="submit" class="ia-btn ia-btn--primary">Add</button>
    </div>
  </form>

  {{-- Pool --}}
  <form method="POST" action="{{ route('tenant.resources.store') }}" class="rs-pane" data-pane="pool">
    @csrf
    <input type="hidden" name="kind" value="pool">
    <input type="hidden" name="catch_unassigned" value="1" id="rs-pool-catch">
    <div class="rs-fields">
      <div class="rs-f rs-f-name"><label class="ia-label">Name</label><input type="text" name="name" maxlength="120" value="Up for grabs" class="ia-input"></div>
      <div class="rs-f rs-f-sub"><label class="ia-label">Who can claim</label>
        <select name="claim" class="ia-input"><option value="anyone">Anyone on the calendar</option><option value="managers">Managers &amp; owners</option></select>
      </div>
      <div class="rs-f"><label class="ia-label">Color</label>@include('tenant.resources._color', ['selected' => '#64748B', 'name' => 'color_hex', 'rid' => null])</div>
      <div class="rs-f rs-f-cap"><label class="ia-label">Daily cap</label><input type="number" name="max_appointments_per_day" min="0" placeholder="No cap" class="ia-input"></div>
      <button type="submit" class="ia-btn ia-btn--primary">Add pool</button>
    </div>
    <div class="rs-sub-opt">
      <label><button type="button" class="ia-toggle ia-toggle--sm on" data-mirror="rs-pool-catch"><span class="ia-toggle-sr">Catch</span></button>New drop-offs with no one assigned land here</label>
    </div>
  </form>
</div>

{{-- ───────────── List ───────────── --}}
<div class="ia-card" style="padding:0;overflow:visible">
  <div class="rs-list-head">
    <span class="ia-label">{{ $resources->count() }} resource{{ $resources->count() === 1 ? '' : 's' }}</span>
    <span class="rs-list-hint">Drag to reorder calendar columns</span>
  </div>

  @if($resources->isEmpty())
    <div class="ia-empty" style="padding:40px;text-align:center">
      <div class="ia-empty-title">No resources yet</div>
      <div class="ia-empty-body" style="margin-top:6px">Add your first one above to start filling your calendar.</div>
    </div>
  @else
    <div id="resource-list">
      @foreach($resources as $r)
        @php
          $kind    = $r->kind();
          $member  = $r->staffUser;
          $invited = $member && in_array((string) $member->id, $pendingInvites, true);
          $dup     = $r->is_active && $r->color_hex && collect($resources)->contains(fn ($o) => $o->id !== $r->id && $o->is_active && strtoupper($o->color_hex) === strtoupper($r->color_hex));
        @endphp
        <div class="resource-row rs-row {{ $r->is_active ? '' : 'is-off' }}" data-resource-id="{{ $r->id }}">
          <div class="drag-handle" title="Drag to reorder">⋮⋮</div>
          <span class="rs-type" title="{{ ucfirst($kind) }}">{!! $icons[$kind] !!}</span>

          <div class="rs-name">
            @if($member)
              <div class="rs-linked">{{ $member->name }}<a href="{{ route('tenant.team.show', $member->id) }}" title="The name comes from Team">Edit on Team →</a></div>
            @else
              <input type="text" data-field="name" value="{{ $r->name }}" maxlength="120" class="ia-input rs-edit">
            @endif
          </div>

          <div class="rs-sub">
            @if($kind === 'pool')
              <select data-field="claim" class="ia-input rs-edit" title="Who can claim">
                <option value="anyone" @selected($r->claimPolicy() === 'anyone')>Anyone can claim</option>
                <option value="managers" @selected($r->claimPolicy() === 'managers')>Managers &amp; owners claim</option>
              </select>
            @else
              <input type="text" data-field="subtitle" value="{{ $r->subtitle }}" maxlength="120" placeholder="{{ $kind === 'person' ? 'Calendar label' : 'Subtitle' }}" class="ia-input rs-edit">
            @endif
          </div>

          <div class="rs-chipcell">
            @if($kind === 'person')
              @if($member && $invited)
                <span class="rs-chip inv">Invite sent</span>
              @elseif($member)
                <span class="rs-chip team">Team · {{ $roleLabel($member->role) }}</span>
              @else
                <span class="rs-chip warn" title="Bookable, but can't sign in or clock in">Not on team</span>
                @if($canInvite && isset($nameMatches[$r->id]))
                  {{-- MARKER-RESOURCE-LINK --}}
                  <form method="POST" action="{{ route('tenant.resources.link', $r->id) }}" style="display:inline">
                    @csrf
                    <input type="hidden" name="member_id" value="{{ $nameMatches[$r->id]->id }}">
                    <button type="submit" class="rs-mini" title="Join this column to {{ $nameMatches[$r->id]->name }}'s team login — appointments stay">Link</button>
                  </form>
                @elseif($canInvite && ! $seatsFull)
                  <button type="button" class="rs-mini" data-invite="{{ $r->id }}" data-name="{{ $r->name }}">Invite</button>
                @endif
              @endif
            @elseif($kind === 'pool')
              <span class="rs-chip neu">{{ $waiting[$r->id] ?? 0 }} waiting</span>
              <button type="button" class="ia-toggle ia-toggle--sm rs-catch {{ $r->catchesUnassigned() ? 'on' : '' }}" title="New drop-offs with no one assigned land here"><span class="ia-toggle-sr">Catch unassigned</span></button>
            @else
              <span class="rs-chip neu">Equipment</span>
            @endif
          </div>

          <div class="rs-colorcell">
            @include('tenant.resources._color', ['selected' => $r->color_hex, 'name' => null, 'rid' => $r->id])
            <span class="rs-dup" @if(! $dup) hidden @endif title="Same colour as another column">!</span>
          </div>

          <input type="number" data-field="max_appointments_per_day" min="0" value="{{ $r->max_appointments_per_day }}" placeholder="No cap" class="ia-input rs-edit rs-cap" title="Max spots per day. Blank = no cap.">

          <button type="button" class="ia-toggle resource-row-toggle {{ $r->is_active ? 'on' : '' }}" data-field="is_active" title="{{ $r->is_active ? 'On the calendar' : 'Hidden — history kept' }}">
            <span class="ia-toggle-sr">{{ $r->is_active ? 'Active' : 'Inactive' }}</span>
          </button>

          <button type="button" class="ia-btn ia-btn--secondary ia-btn--sm rs-save" disabled>Save</button>
        </div>
      @endforeach
    </div>
  @endif
</div>

{{-- Invite a "Not on team" person (in-app dialog) --}}
@if($canInvite)
<div class="ia-confirm-backdrop" id="rs-invite-dialog" style="display:none">
  <form method="POST" action="" class="ia-confirm-card" id="rs-invite-form" style="max-width:420px">
    @csrf
    <div class="ia-confirm-title" id="rs-invite-title">Add to the team</div>
    <div class="ia-confirm-message" style="margin-bottom:14px">They keep their column and its appointments.</div>
    <label class="ia-label" style="display:block;margin-bottom:5px">Email</label>
    <input type="email" name="email" required class="ia-input" style="width:100%;margin-bottom:12px" id="rs-invite-email">
    <label class="ia-label" style="display:block;margin-bottom:5px">Role</label>
    <select name="role" class="ia-input" style="width:100%">
      <option value="staff">Staff</option>
      <option value="manager">Manager</option>
      @if($isOwner)<option value="owner">Owner</option>@endif
    </select>
    <div class="ia-confirm-actions" style="margin-top:20px">
      <button type="button" class="ia-confirm-btn" data-close-dialog>Cancel</button>
      <button type="submit" class="ia-confirm-btn ia-confirm-btn--primary">Send invite</button>
    </div>
  </form>
</div>
@endif

@endsection

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/tenant/resources.css') }}?v={{ filemtime(public_path('css/tenant/resources.css')) }}">
@endpush

@push('scripts')
  <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
  <script>
    (function () {
      'use strict';

      var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
      var list = document.getElementById('resource-list');
      var base = "{{ url('admin/resources') }}/";
      function toast(ok, msg) { if (window.IntakeToast) IntakeToast[ok ? 'success' : 'error'](msg); }
      function patch(id, body) {
        return fetch(base + id, {
          method: 'PATCH',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
          body: JSON.stringify(body),
        });
      }

      // ---- Add: type picker and panes ----
      var memberSel = document.getElementById('rs-member-sel');
      function showPane(p) {
        document.querySelectorAll('.rs-pane').forEach(function (f) { f.classList.toggle('is-on', f.getAttribute('data-pane') === p); });
      }
      function personPane() { return (!memberSel || memberSel.value === '__new' || !memberSel.querySelector('option[value]:not([value="__new"])')) ? 'person-new' : 'person'; }
      document.querySelectorAll('#rs-type-seg button').forEach(function (b) {
        b.addEventListener('click', function () {
          document.querySelectorAll('#rs-type-seg button').forEach(function (x) { x.classList.toggle('is-on', x === b); });
          var k = b.getAttribute('data-kind');
          showPane(k === 'person' ? personPane() : k);
        });
      });
      if (memberSel) memberSel.addEventListener('change', function () { if (memberSel.value === '__new') showPane('person-new'); });
      var back = document.getElementById('rs-back-members');
      if (back) back.addEventListener('click', function () {
        var first = memberSel.querySelector('option[value]:not([value="__new"])');
        if (first) memberSel.value = first.value;
        showPane('person');
      });
      var invTog = document.getElementById('rs-invite-toggle');
      function syncInvite() {
        var on = !!(invTog && invTog.classList.contains('on'));
        document.getElementById('rs-send-invite').value = on ? 1 : 0;
        document.querySelectorAll('.rs-inv-only').forEach(function (el) { el.style.display = on ? '' : 'none'; });
        var email = document.getElementById('rs-new-email');
        if (email) email.required = on;
        document.getElementById('rs-new-btn').textContent = on ? 'Add & invite' : 'Add without login';
      }
      if (invTog) invTog.addEventListener('click', function () { invTog.classList.toggle('on'); syncInvite(); });
      syncInvite();
      document.querySelectorAll('[data-mirror]').forEach(function (t) {
        t.addEventListener('click', function () {
          t.classList.toggle('on');
          document.getElementById(t.getAttribute('data-mirror')).value = t.classList.contains('on') ? 1 : 0;
        });
      });

      // ---- Compact colour control ----
      function closePops(except) { document.querySelectorAll('.rs-pop.is-on').forEach(function (p) { if (p !== except) p.classList.remove('is-on'); }); }
      document.addEventListener('click', function () { closePops(null); });
      document.querySelectorAll('.rs-color').forEach(function (wrap) {
        var btn = wrap.querySelector('.rs-color-btn'), pop = wrap.querySelector('.rs-pop');
        btn.addEventListener('click', function (e) { e.stopPropagation(); closePops(pop); pop.classList.toggle('is-on'); });
        pop.addEventListener('click', function (e) { e.stopPropagation(); });
        pop.querySelectorAll('[data-hex]').forEach(function (sw) {
          sw.addEventListener('click', function () {
            var hex = sw.getAttribute('data-hex');
            pop.querySelectorAll('[data-hex]').forEach(function (x) { x.classList.toggle('is-sel', x === sw); });
            btn.querySelector('i').style.background = hex;
            wrap.setAttribute('data-value', hex);
            var input = wrap.querySelector('input[type=hidden]');
            if (input) input.value = hex;
            pop.classList.remove('is-on');
            var row = wrap.closest('.rs-row');
            if (row) { markDirty(row); refreshDupes(); }
          });
        });
      });

      // ---- Rows: explicit Save ----
      function markDirty(row) {
        var b = row.querySelector('.rs-save');
        b.disabled = false;
        b.classList.remove('ia-btn--secondary'); b.classList.add('ia-btn--primary');
      }
      function markClean(row) {
        var b = row.querySelector('.rs-save');
        b.disabled = true; b.textContent = 'Save';
        b.classList.remove('ia-btn--primary'); b.classList.add('ia-btn--secondary');
      }
      function refreshDupes() {
        var rows = Array.from(document.querySelectorAll('.rs-row'));
        rows.forEach(function (row) {
          var me = row.querySelector('.rs-color').getAttribute('data-value');
          var on = !row.classList.contains('is-off');
          var dup = on && rows.some(function (o) { return o !== row && !o.classList.contains('is-off') && o.querySelector('.rs-color').getAttribute('data-value').toUpperCase() === me.toUpperCase(); });
          row.querySelector('.rs-dup').hidden = !dup;
        });
      }
      document.querySelectorAll('.rs-row').forEach(function (row) {
        row.querySelectorAll('.rs-edit').forEach(function (el) {
          el.addEventListener('input', function () { markDirty(row); });
          el.addEventListener('change', function () { markDirty(row); });
          el.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); row.querySelector('.rs-save').click(); } });
        });
        row.querySelector('.rs-save').addEventListener('click', function () {
          var b = this, id = row.getAttribute('data-resource-id'), body = {};
          row.querySelectorAll('.rs-edit').forEach(function (el) { body[el.getAttribute('data-field')] = el.value; });
          body.color_hex = row.querySelector('.rs-color').getAttribute('data-value');
          b.disabled = true; b.textContent = 'Saving…';
          patch(id, body).then(function (r) {
            if (r.ok) { markClean(row); refreshDupes(); toast(true, 'Saved'); }
            else { b.disabled = false; b.textContent = 'Save'; return r.json().then(function (j) { toast(false, (j && j.message) || 'Could not save — check the fields'); }); }
          }).catch(function () { b.disabled = false; b.textContent = 'Save'; toast(false, 'Could not save — check your connection'); });
        });
      });

      // ---- Active on/off (immediate) ----
      document.querySelectorAll('.resource-row-toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
          if (btn.classList.contains('is-busy')) return;
          var row = btn.closest('.rs-row'), id = row.getAttribute('data-resource-id');
          var newVal = !btn.classList.contains('on');
          btn.classList.add('is-busy');
          patch(id, { is_active: newVal ? 1 : 0 }).then(function (r) {
            btn.classList.remove('is-busy');
            if (!r.ok) { toast(false, 'Could not update — try again'); return; }
            btn.classList.toggle('on', newVal);
            row.classList.toggle('is-off', !newVal);
            btn.setAttribute('title', newVal ? 'On the calendar' : 'Hidden — history kept');
            btn.querySelector('.ia-toggle-sr').textContent = newVal ? 'Active' : 'Inactive';
            refreshDupes();
            toast(true, newVal ? 'Back on the calendar' : 'Hidden from the calendar · history kept');
          }).catch(function () { btn.classList.remove('is-busy'); toast(false, 'Could not update — check your connection'); });
        });
      });

      // ---- Pool: catch unassigned drop-offs (immediate, one pool at a time) ----
      document.querySelectorAll('.rs-catch').forEach(function (btn) {
        btn.addEventListener('click', function () {
          if (btn.classList.contains('is-busy')) return;
          var id = btn.closest('.rs-row').getAttribute('data-resource-id');
          var newVal = !btn.classList.contains('on');
          btn.classList.add('is-busy');
          patch(id, { catch_unassigned: newVal ? 1 : 0 }).then(function (r) {
            btn.classList.remove('is-busy');
            if (!r.ok) { toast(false, 'Could not update — try again'); return; }
            if (newVal) document.querySelectorAll('.rs-catch.on').forEach(function (o) { o.classList.remove('on'); });
            btn.classList.toggle('on', newVal);
            toast(true, newVal ? 'New unassigned drop-offs will land here' : 'This pool no longer catches new drop-offs');
          }).catch(function () { btn.classList.remove('is-busy'); toast(false, 'Could not update — check your connection'); });
        });
      });

      // ---- Invite a "Not on team" person ----
      var dlg = document.getElementById('rs-invite-dialog');
      function closeDialog() { if (!dlg) return; dlg.classList.remove('is-shown'); setTimeout(function () { dlg.style.display = 'none'; }, 150); }
      document.querySelectorAll('[data-invite]').forEach(function (b) {
        b.addEventListener('click', function () {
          document.getElementById('rs-invite-form').action = base + b.getAttribute('data-invite') + '/invite';
          document.getElementById('rs-invite-title').textContent = 'Add ' + b.getAttribute('data-name') + ' to the team';
          dlg.style.display = 'flex';
          requestAnimationFrame(function () { dlg.classList.add('is-shown'); });
          setTimeout(function () { document.getElementById('rs-invite-email').focus(); }, 60);
        });
      });
      if (dlg) {
        dlg.addEventListener('click', function (e) { if (e.target === dlg) closeDialog(); });
        dlg.querySelectorAll('[data-close-dialog]').forEach(function (b) { b.addEventListener('click', closeDialog); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && dlg.style.display === 'flex') closeDialog(); });
      }

      // ---- Drag-to-reorder ----
      if (list && window.Sortable) {
        Sortable.create(list, {
          handle: '.drag-handle',
          animation: 150,
          onEnd: function () {
            var ids = Array.from(list.querySelectorAll('.rs-row')).map(function (r) { return r.getAttribute('data-resource-id'); });
            fetch("{{ route('tenant.resources.reorder') }}", {
              method: 'POST',
              headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
              body: JSON.stringify({ order: ids }),
            }).then(function (r) { toast(r.ok, r.ok ? 'Column order saved' : 'Could not save the order'); })
              .catch(function () { toast(false, 'Could not save the order — check your connection'); });
          }
        });
      }
    })();
  </script>
@endpush
