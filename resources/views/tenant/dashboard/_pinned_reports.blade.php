{{-- MARKER-REPORT-DELIVERY: reports this person pinned from Reports > Custom. Their own dashboard only. --}}
@php
  $rbPins = \App\Services\Tenant\ReportBuilder\PinnedReports::for(tenant(), \Illuminate\Support\Facades\Auth::guard('tenant')->user());
  $rbFmt = fn ($v, $t) => \App\Services\Tenant\ReportBuilder\ReportEngine::format($v, $t);
  // MARKER-UNIFIED-ADMIN: $rbRail draws the same pins as one panel in a dashboard column (the Pinned reports block)
  $rbRail = $rbRail ?? false;
  $rbCanReports = \App\Support\Dashboard\BlockAccess::for(\Illuminate\Support\Facades\Auth::guard('tenant')->user())->can('reports');
@endphp
@if(count($rbPins) || ($rbRail && $rbCanReports))
<style>
  .rbp-wrap{margin-top:28px}
  .rbp-h{display:flex;align-items:baseline;gap:10px;margin-bottom:10px}
  .rbp-h h2{font-size:12px;text-transform:uppercase;letter-spacing:.08em;font-weight:600;color:var(--ia-text-dim,#888);margin:0}
  .rbp-h span{font-size:11.5px;color:var(--ia-text-dim,#888)}
  .rbp-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));gap:22px 28px}
  @media (max-width:560px){.rbp-grid{grid-template-columns:1fr}}
  .rbp{border-top:1px solid var(--ia-border,#222);padding-top:12px;min-width:0}
  .rbp-top{display:flex;gap:8px;align-items:baseline;margin-bottom:8px}
  .rbp-top a.nm{font-weight:600;font-size:14px;color:var(--ia-text,#eee);text-decoration:none}
  .rbp-top a.nm:hover{text-decoration:underline}
  .rbp-top .rg{font-size:11.5px;color:var(--ia-text-dim,#888);margin-left:auto;white-space:nowrap}
  .rbp table{width:100%;border-collapse:collapse;font-size:12.5px;font-variant-numeric:tabular-nums}
  .rbp th{text-align:left;font-size:10.5px;text-transform:uppercase;letter-spacing:.06em;color:var(--ia-text-dim,#888);font-weight:600;padding:5px 4px;border-bottom:1px solid var(--ia-border,#222)}
  .rbp td{padding:6px 4px;border-bottom:1px solid var(--ia-border,#1c1c1c)}
  .rbp .r{text-align:right;white-space:nowrap}
  .rbp tr.t td{font-weight:600;border-bottom:0}
  .rbp .num{font-size:30px;font-weight:600;letter-spacing:-.02em;line-height:1.1}
  .rbp .lb{font-size:12px;color:var(--ia-text-dim,#888);margin-top:4px}
  .rbp .bars div{display:grid;grid-template-columns:minmax(0,38%) 1fr auto;gap:8px;align-items:center;font-size:12px;padding:3px 0}
  .rbp .bars span:first-child{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
  .rbp .bars i{display:block;height:7px;border-radius:4px;background:var(--ia-tint,#96c878);opacity:.85}
  .rbp .more{font-size:11.5px;color:var(--ia-text-dim,#888);margin-top:6px}
  .rbp .more a{color:inherit}
  .rbp-rail{margin-top:28px}
  .rbp-rail .rbp-grid{display:block;border:1px solid var(--ia-border);border-radius:var(--ia-r-lg,12px);background:color-mix(in srgb,var(--ia-surface) 72%,transparent);overflow:hidden}
  .rbp-rail .rbp{border-top:1px solid rgba(255,255,255,.045);padding:12px 14px}
  .rbp-rail .rbp:first-child{border-top:0}
  .rbp-rail .rbp-top a.nm{font-size:13.5px;font-weight:500}
  .rbp-rail .rbp--number{display:grid;grid-template-columns:minmax(0,1fr) auto;column-gap:12px;align-items:baseline}
  .rbp-rail .rbp--number .rbp-top{margin:0;display:block;min-width:0}
  .rbp-rail .rbp--number .rbp-top .rg{display:block;margin:2px 0 0}
  .rbp-rail .rbp--number .num{font-size:15px;font-weight:600;letter-spacing:0;font-variant-numeric:tabular-nums;grid-column:2;grid-row:1}
  .rbp-rail .rbp--number .lb{display:none}
  .rbp-rail a.rbp-none{display:flex;justify-content:space-between;gap:12px;padding:12px 14px;color:var(--ia-text-muted);font-size:13px;text-decoration:none}
  .rbp-rail a.rbp-none:hover{background:var(--ia-hover);color:var(--ia-text)}
</style>
<div class="rbp-wrap{{ $rbRail ? ' rbp-rail' : '' }}">
  @if ($rbRail)
    <div class="sd-sec-h"><div><h2>Pinned reports</h2><span title="Refreshed every 15 minutes. Pin or unpin under Reports › Custom › Share.">yours only</span></div>@if ($rbCanReports)<a class="sd-link" href="{{ route('tenant.reports.custom') }}">Reports →</a>@endif</div>
  @else
  <div class="rbp-h"><h2>Pinned reports</h2><span>yours only · refreshed every 15 minutes · pin or unpin under Reports › Custom › Share</span></div>
  @endif
  <div class="rbp-grid">
    @if (! count($rbPins))
      <a class="rbp-none" href="{{ route('tenant.reports.custom') }}"><span>Pin a report to see it here</span><span aria-hidden="true">→</span></a>
    @endif
    @foreach($rbPins as $pin)
      @php $link = route('tenant.reports.custom', ['open' => $pin['id']]); $tb = $pin['table']; @endphp
      <div class="rbp rbp--{{ ! empty($pin['locked']) || $pin['error'] || ! $tb || $tb['count'] === 0 ? 'note' : $pin['as'] }}">
        <div class="rbp-top"><a class="nm" href="{{ $link }}">{{ $pin['name'] }}</a><span class="rg">{{ $pin['range'] ?? '' }}</span></div>
        @if(!empty($pin['locked']))
          <div class="lb"><span style="display:inline-flex;vertical-align:-2px"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="width:12px;height:12px;flex:none"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg></span> Part of extended reports. It shows again when the shop has them. <a href="{{ $link }}">What's included</a></div>
        @elseif($pin['error'])
          <div class="lb">{{ $pin['error'] }} <a href="{{ $link }}">Open it</a></div>
        @elseif(!$tb || $tb['count'] === 0)
          <div class="lb">Nothing matches this report right now. <a href="{{ $link }}">Open it</a></div>
        @elseif($pin['as'] === 'number')
          <div class="num">{{ $rbFmt($tb['total'][1] ?? ($tb['rows'][0][1] ?? null), $tb['types'][1]) }}</div>
          <div class="lb">{{ $tb['head'][1] }}{{ $tb['total'] ? ', total' : '' }} · {{ $tb['count'] }} {{ \Illuminate\Support\Str::plural(mb_strtolower($tb['head'][0]), $tb['count']) }}</div>
        @elseif($pin['as'] === 'chart')
          @php $vals = array_map(fn ($r) => max(0, (float) ($r[1] ?? 0)), array_slice($tb['rows'], 0, 8)); $mx = max($vals ?: [0]) ?: 1; @endphp
          <div class="lb" style="margin:0 0 6px">{{ $tb['head'][1] }}</div>
          <div class="bars">
            @foreach(array_slice($tb['rows'], 0, 8) as $i => $r)
              <div><span>{{ $r[0] }}</span><span><i style="width:{{ max(2, round($vals[$i] / $mx * 100)) }}%"></i></span><span class="r">{{ $rbFmt($r[1], $tb['types'][1]) }}</span></div>
            @endforeach
          </div>
        @else
          @php $cols = min(count($tb['head']), 4); @endphp
          <table>
            <tr>@for($c = 0; $c < $cols; $c++)<th class="{{ $c ? 'r' : '' }}">{{ $tb['head'][$c] }}</th>@endfor</tr>
            @foreach(array_slice($tb['rows'], 0, 6) as $r)
              <tr>@for($c = 0; $c < $cols; $c++)<td class="{{ $c ? 'r' : '' }}">{{ $c ? $rbFmt($r[$c], $tb['types'][$c]) : $r[0] }}</td>@endfor</tr>
            @endforeach
            @if($tb['total'])
              <tr class="t">@for($c = 0; $c < $cols; $c++)<td class="{{ $c ? 'r' : '' }}">{{ $c ? $rbFmt($tb['total'][$c], $tb['types'][$c]) : 'Total' }}</td>@endfor</tr>
            @endif
          </table>
        @endif
        @if($tb && ($tb['count'] > 6 || count($tb['head']) > 4) && $pin['as'] !== 'number')
          <div class="more">{{ $tb['count'] > 6 ? ($tb['count'] - 6) . ' more row' . ($tb['count'] - 6 === 1 ? '' : 's') : '' }}{{ $tb['count'] > 6 && count($tb['head']) > 4 ? ' and ' : '' }}{{ count($tb['head']) > 4 ? (count($tb['head']) - 4) . ' more column' . (count($tb['head']) - 4 === 1 ? '' : 's') : '' }} — <a href="{{ $link }}">open the full report</a></div>
        @endif
      </div>
    @endforeach
  </div>
</div>
@endif
