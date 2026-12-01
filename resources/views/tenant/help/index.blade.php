@extends('layouts.tenant.app')
@php $pageTitle = 'Help & Guides'; @endphp

{{-- MARKER-HELP-CLEAN: guides only. The hand-written tour that lived here
     (17 sections, written before most screens existed, much of it stale) is
     retired; each area gets a step-by-step guide on real screenshots instead.
     Every plan sees the same page: guides for features the shop has open
     normally, guides for add-ons it doesn't have show what unlocks them. --}}
@push('styles')
<style>
  .hx{max-width:860px}
  .hx-head{display:flex;align-items:flex-end;gap:16px;flex-wrap:wrap;margin-bottom:18px}
  .hx-head h1{font-size:26px;font-weight:800;letter-spacing:-.025em;margin:0}
  .hx-sub{font-size:13px;color:var(--ia-text-muted);margin-top:3px}
  .hx-links{margin-left:auto;display:flex;gap:16px;font-size:13px}
  .hx-links a{color:var(--ia-text-muted);text-decoration:none}
  .hx-links a:hover{color:var(--ia-text)}
  .hx-search{position:relative;margin-bottom:14px}
  .hx-search input{width:100%;background:var(--ia-surface);border:0.5px solid var(--ia-border);border-radius:var(--ia-r-md);
    color:inherit;font:inherit;font-size:14px;padding:12px 14px 12px 38px}
  .hx-search input:focus{outline:none;border-color:var(--ia-accent)}
  .hx-search svg{position:absolute;left:13px;top:50%;transform:translateY(-50%);opacity:.5}
  .hx-jump{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:26px}
  .hx-jump a{font-size:12.5px;padding:5px 11px;border-radius:99px;border:0.5px solid var(--ia-border);color:var(--ia-text-muted);text-decoration:none}
  .hx-jump a:hover{color:var(--ia-text);border-color:var(--ia-accent)}
  .hx-cat{margin-bottom:26px;scroll-margin-top:16px}
  .hx-cat h2{font-size:11.5px;font-weight:700;color:var(--ia-text-muted);margin:0 0 6px;text-transform:uppercase;letter-spacing:.07em}
  .hx-row{display:flex;align-items:center;gap:12px;padding:12px 2px;border-bottom:0.5px solid var(--ia-border);color:inherit;text-decoration:none}
  .hx-row:last-child{border-bottom:0}
  a.hx-row:hover .hx-t{color:var(--ia-accent)}
  .hx-t{font-size:14px;font-weight:550;transition:color .12s}
  .hx-m{font-size:12px;color:var(--ia-text-muted);margin-top:1px}
  .hx-main{flex:1;min-width:0}
  .hx-chev{color:var(--ia-text-muted)}
  .hx-locked .hx-t{color:var(--ia-text-muted)}
  .hx-add{font-size:11.5px;padding:4px 10px;border-radius:99px;white-space:nowrap;text-decoration:none;
    color:var(--ia-accent);border:0.5px solid var(--ia-accent);background:var(--ia-accent-soft)}
  .hx-empty{padding:28px 0;color:var(--ia-text-muted);font-size:13.5px;line-height:1.7}
  .hx-empty a{color:var(--ia-accent)}
  .hx-foot{margin-top:34px;padding-top:16px;border-top:0.5px solid var(--ia-border);font-size:13px;color:var(--ia-text-muted)}
  .hx-foot a{color:var(--ia-accent);text-decoration:none}
  .hx-mark{background:var(--ia-accent-soft);color:inherit;border-radius:3px;padding:0 2px}
</style>
@endpush

@section('content')
@php
  $hxSupport = config('intake.support_email', 'hello@intake.works');
  $hxCats    = $helpCats->filter(fn ($c) => ($helpGrouped[$c->id] ?? collect())->count() > 0)->values();
  $hxMark    = function (string $text) use ($helpQ) {
      $safe = e($text);
      if ($helpQ === '') return $safe;
      return preg_replace('/(' . preg_quote(e($helpQ), '/') . ')/i', '<mark class="hx-mark">$1</mark>', $safe);
  };
@endphp
<div class="hx">
  <div class="hx-head">
    <div>
      <h1>Help &amp; Guides</h1>
      <div class="hx-sub">
        @if($helpReadable > 0)
          {{ $helpReadable }} step-by-step {{ $helpReadable === 1 ? 'guide' : 'guides' }} for your shop, on real screens.
        @else
          Step-by-step guides on real screens.
        @endif
      </div>
    </div>
    <div class="hx-links">
      <a href="{{ route('tenant.whats_new.changelog') }}">What's new</a>
      <a href="{{ route('tenant.whats_new.roadmap') }}">What's coming</a>
    </div>
  </div>

  <form method="GET" action="{{ route('tenant.help.index') }}" class="hx-search">
    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
    <input type="search" name="q" value="{{ $helpQ }}" placeholder="Search — try a word you see on the screen" autocomplete="off">
  </form>

  @if($helpQ === '' && $hxCats->count() > 1)
    <div class="hx-jump">
      @foreach($hxCats as $c)<a href="#cat-{{ $c->id }}">{{ $c->name }}</a>@endforeach
    </div>
  @endif

  @forelse($hxCats as $cat)
    <section class="hx-cat" id="cat-{{ $cat->id }}">
      <h2>{{ $cat->name }}</h2>
      @foreach($helpGrouped[$cat->id] as $row)
        @php $a = $row['article']; @endphp
        @if($row['state'] === 'read')
          <a class="hx-row" href="{{ route('tenant.help.article', $a->slug) }}">
            <span class="hx-main">
              <span class="hx-t">{!! $hxMark($a->title) !!}</span>
              @if(! empty($row['meta']))<div class="hx-m">{{ $row['meta'] }}</div>@endif
            </span>
            <span class="hx-chev">›</span>
          </a>
        @else
          @php $need = collect($a->missingAddonsFor(tenant()))->map(fn ($c) => $helpAddonNames[$c] ?? $c); @endphp
          <a class="hx-row hx-locked" href="{{ route('tenant.help.article', $a->slug) }}">
            <span class="hx-main">
              <span class="hx-t">{!! $hxMark($a->title) !!}</span>
              <div class="hx-m">Part of {{ $need->join(' and ') }}</div>
            </span>
            <span class="hx-add">Add {{ $need->first() }}</span>
          </a>
        @endif
      @endforeach
    </section>
  @empty
    <div class="hx-empty">
      @if($helpQ !== '')
        Nothing matches “{{ $helpQ }}”.
        @if($helpCats->count())
          Try a word you see on the screen, or <a href="{{ route('tenant.help.index') }}">see every guide</a>.
        @endif
      @else
        Guides are on their way.
      @endif
      <br>Stuck on something? Email <a href="mailto:{{ $hxSupport }}?subject={{ rawurlencode('Help with ' . (tenant()->name ?? 'Intake')) }}">{{ $hxSupport }}</a> and we'll walk you through it.
    </div>
  @endforelse

  @if($hxCats->count())
    <div class="hx-foot">
      Can't find it? Email <a href="mailto:{{ $hxSupport }}?subject={{ rawurlencode('Help with ' . (tenant()->name ?? 'Intake')) }}">{{ $hxSupport }}</a> — we'll answer, and write the guide.
    </div>
  @endif
</div>
@endsection
