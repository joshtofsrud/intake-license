@extends('layouts.tenant.app')
@php $pageTitle = 'Campaigns'; @endphp

@push('styles')
<style>
.cm-new-card {
  margin-bottom: 20px;
  border-top:1px solid var(--ia-border);padding:18px 0 6px;
}
.cm-new-form { display: flex; gap: 10px; align-items: stretch; }
.cm-new-form input {
  flex: 1;
  background: var(--ia-surface-2);
  border: 0.5px solid var(--ia-border);
  border-radius: var(--ia-r-md);
  color: var(--ia-text);
  padding: 10px 14px;
  font-size: 13px;
  font-family: inherit;
}
.cm-new-form input:focus { outline: none; border-color: var(--ia-accent); }

.cm-group { margin-bottom: 28px; }
.cm-group-head {
  display: flex; align-items: center; justify-content: space-between;
  margin-bottom: 10px;
}
.cm-group-title {
  font-size: 11px;
  text-transform: uppercase;
  letter-spacing: .08em;
  font-weight: 600;
  opacity: .5;
}
.cm-group-count {
  font-size: 11px; opacity: .35;
}

.cm-list { display: flex; flex-direction: column; gap: 6px; }
.cm-row {
  display: grid;
  grid-template-columns: 1fr auto auto auto;
  gap: 16px;
  align-items: center;
  padding: 14px 16px;
  text-decoration: none;
  color: inherit;
  transition: background .1s;
  border-bottom:1px solid var(--ia-border);padding-left:2px;padding-right:2px;
}
.cm-row:hover { background: var(--ia-hover); }

.cm-row-name { font-size: 14px; font-weight: 500; }
.cm-row-meta { font-size: 11px; opacity: .45; margin-top: 2px; }
.cm-row-stat { font-size: 12px; opacity: .6; text-align: right; min-width: 80px; }
.cm-row-stat-value { font-weight: 600; color: var(--ia-text); }

.cm-status-pill {
  font-size: 10px;
  padding: 3px 9px;
  border-radius: 999px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: .04em;
}
.cm-status-pill.draft     { background: var(--ia-hover); color: var(--ia-text-muted); }
.cm-status-pill.scheduled { background: color-mix(in srgb, var(--ia-warn) 12%, transparent); color: var(--ia-warn); }
.cm-status-pill.sending   { background: color-mix(in srgb, var(--ia-info) 12%, transparent); color: var(--ia-info); }
.cm-status-pill.sent      { background: var(--ia-accent-soft); color: var(--ia-text); }

.cm-empty {
  padding: 14px 16px;
  border: 0.5px dashed var(--ia-border);
  border-radius: var(--ia-r-md);
  font-size: 13px;
  opacity: .4;
  text-align: center;
}

@media (max-width: 700px) {
  /* name on the left, status on the right, the figures on a line beneath;
     it used to stack into a full-width pill, a stat and a stray chevron */
  .cm-row { grid-template-columns: minmax(0, 1fr) auto; gap: 4px 12px; }
  .cm-row > :first-child { min-width: 0; }
  .cm-status-pill { justify-self: end; }
  .cm-row-stat { grid-column: 1 / -1; text-align: left; min-width: 0; }
  .cm-row-stat br { display: none; }
  .cm-row-stat-value::after { content: '\00a0'; }
  .cm-row > div:last-child:not(.cm-row-stat) { display: none; }
  .cm-new-form { flex-direction: column; }
}
</style>
@endpush

@section('content')

<div class="ia-page-head">
  <div class="ia-page-head-left">
    <h1 class="ia-page-title">Campaigns</h1>
    <p class="ia-page-subtitle">Send broadcasts and automated follow-ups to your customer list.</p>
  </div>
  <a href="{{ route('tenant.consent.index') }}" class="ia-btn ia-btn--ghost" style="text-decoration:none">Contacts &amp; consent</a>
</div>

{{-- Flash messages --}}

{{-- New campaign form --}}
<div class="cm-new-card">
  <div style="font-size:11px;text-transform:uppercase;letter-spacing:.07em;font-weight:500;opacity:.4;margin-bottom:8px">
    Start a new campaign
  </div>
  <form method="POST" action="{{ route('tenant.campaigns.store') }}" class="cm-new-form">
    @csrf
    <input type="text" name="name" placeholder="e.g. Spring service reminder" required>
    <button type="submit" class="ia-btn ia-btn--primary">Create draft</button>
  </form>
  <p style="font-size:11px;opacity:.4;margin-top:8px">
    You have {{ $customerCount }} {{ Str::plural('customer', $customerCount) }} in your list.
  </p>
</div>

{{-- Drafts --}}
<div class="cm-group">
  <div class="cm-group-head">
    <span class="cm-group-title">Drafts</span>
    <span class="cm-group-count">{{ $groups['draft']->count() }}</span>
  </div>
  @if($groups['draft']->isEmpty())
    <div class="cm-empty">No drafts. Create one above to get started.</div>
  @else
    <div class="cm-list">
      @foreach($groups['draft'] as $c)
        <a href="{{ route('tenant.campaigns.show', $c->id) }}" class="cm-row">
          <div>
            <div class="cm-row-name">{{ $c->name }}</div>
            <div class="cm-row-meta">Updated {{ $c->updated_at->diffForHumans() }}</div>
          </div>
          <span class="cm-status-pill draft">Draft</span>
          <div class="cm-row-stat"><span class="cm-row-stat-value">—</span><br>recipients</div>
          <div style="opacity:.3;font-size:16px">›</div>
        </a>
      @endforeach
    </div>
  @endif
</div>

{{-- Scheduled / sending --}}
<div class="cm-group">
  <div class="cm-group-head">
    <span class="cm-group-title">Scheduled &amp; sending</span>
    <span class="cm-group-count">{{ $groups['scheduled']->count() }}</span>
  </div>
  @if($groups['scheduled']->isEmpty())
    <div class="cm-empty">Nothing scheduled.</div>
  @else
    <div class="cm-list">
      @foreach($groups['scheduled'] as $c)
        <a href="{{ route('tenant.campaigns.show', $c->id) }}" class="cm-row">
          <div>
            <div class="cm-row-name">{{ $c->name }}</div>
            <div class="cm-row-meta">
              @if($c->scheduled_at)
                Scheduled {{ tlocal($c->scheduled_at, 'M j · g:ia') }}
              @else
                Sending now…
              @endif
            </div>
          </div>
          <span class="cm-status-pill {{ $c->status }}">{{ ucfirst($c->status) }}</span>
          @php $lc = $listCounts[$c->id] ?? null; @endphp
          @if($lc && $lc['total'] > 0)
            {{-- MARKER-SHOP-CAMPAIGN-REPORT: sending progress --}}
            <div class="cm-row-stat">
              <span class="cm-row-stat-value">{{ number_format($lc['went_out']) }}</span> / {{ number_format($lc['total']) }} sent
              <br>{{ $lc['eta_minutes'] ? ($lc['eta_minutes'] < 90 ? 'about ' . $lc['eta_minutes'] . ' min left' : 'about ' . round($lc['eta_minutes'] / 60, 1) . ' h left') : $lc['progress'] . '% done' }}
              <div style="height:3px;border-radius:2px;background:var(--ia-hover);margin-top:5px;overflow:hidden"><i style="display:block;height:100%;width:{{ $lc['progress'] }}%;background:var(--ia-accent)"></i></div>
            </div>
          @else
          <div class="cm-row-stat"><span class="cm-row-stat-value">{{ $c->total_recipients }}</span><br>recipients</div>
          @endif
          <div style="opacity:.3;font-size:16px">›</div>
        </a>
      @endforeach
    </div>
  @endif
</div>

{{-- Sent --}}
<div class="cm-group">
  <div class="cm-group-head">
    <span class="cm-group-title">Sent</span>
    <span class="cm-group-count">{{ $groups['sent']->count() }}</span>
  </div>
  @if($groups['sent']->isEmpty())
    <div class="cm-empty">No completed campaigns yet.</div>
  @else
    <div class="cm-list">
      @foreach($groups['sent'] as $c)
        <a href="{{ route('tenant.campaigns.show', $c->id) }}" class="cm-row">
          <div>
            <div class="cm-row-name">{{ $c->name }}</div>
            <div class="cm-row-meta">Sent {{ $c->sent_at?->diffForHumans() }}</div>
          </div>
          <span class="cm-status-pill sent">Sent</span>
          @php $lc = $listCounts[$c->id] ?? null; @endphp
          <div class="cm-row-stat">
            @if($lc)
              {{-- MARKER-SHOP-CAMPAIGN-REPORT: rates on the list --}}
              <span class="cm-row-stat-value">{{ $lc['open_rate'] !== null ? rtrim(rtrim(number_format($lc['open_rate'], 1), '0'), '.') . '%' : '—' }}</span> opened ·
              <span class="cm-row-stat-value">{{ $lc['click_rate'] !== null ? rtrim(rtrim(number_format($lc['click_rate'], 1), '0'), '.') . '%' : '—' }}</span> clicked
              <br>{{ number_format($lc['delivered']) }} delivered{{ $lc['bounced'] ? ' · ' . $lc['bounced'] . ' bounced' : '' }}{{ $lc['unsubscribed'] ? ' · ' . $lc['unsubscribed'] . ' unsubscribed' : '' }}
            @else
              <span class="cm-row-stat-value">{{ $c->total_sent }}</span> / {{ $c->total_recipients }}<br>delivered
            @endif
          </div>
          <div style="opacity:.3;font-size:16px">›</div>
        </a>
      @endforeach
    </div>
  @endif
</div>

@if($campaigns->contains(fn ($c) => $c->status === 'sending'))
  {{-- MARKER-SHOP-CAMPAIGN-REPORT: keep sending progress current --}}
  <script>setTimeout(function () { location.reload(); }, 30000);</script>
@endif
@endsection
