@extends('layouts.tenant.app')

@php $pageTitle = 'Transaction History'; @endphp

@push('styles')
<style>
  .reg-tabs-bar{
    display:flex;gap:4px;margin:0 0 18px;border-bottom:0.5px solid var(--ia-border);
    flex-wrap:wrap
  }
  /* ----------------------------------------------- */
  /* display:contents keeps the links as direct flex children of the bar on
     desktop, so nothing about the existing layout changes. */
  .reg-tabs-scroll{display:contents}

  @media (max-width: 760px){
    .ia-page-subtitle{display:none}

    .reg-tabs-bar{display:block;flex-wrap:nowrap}
    .reg-tabs-scroll{
      display:flex;gap:4px;overflow-x:auto;scrollbar-width:none;
      -webkit-overflow-scrolling:touch
    }
    .reg-tabs-scroll::-webkit-scrollbar{display:none}
    .reg-tab-link{white-space:nowrap;flex:0 0 auto;padding:10px 14px}
  }

  .reg-tab-link{
    padding:10px 18px;font-size:13px;font-weight:500;color:var(--ia-text-dim);
    text-decoration:none;border-bottom:2px solid transparent;margin-bottom:-0.5px;
    transition:color var(--ia-t),border-color var(--ia-t)
  }
  .reg-tab-link:hover{color:var(--ia-text)}
  .reg-tab-link.active{color:var(--ia-text);border-bottom-color:var(--ia-accent)}

  .h-empty{
    padding:60px 20px;text-align:center;color:var(--ia-text-dim);
    border:0.5px dashed var(--ia-border);border-radius:var(--ia-r-lg);
    background:var(--ia-surface)
  }
  .h-empty h3{font-size:16px;color:var(--ia-text);margin-bottom:6px;font-weight:500}

  .h-toolbar{
    display:flex;align-items:center;justify-content:space-between;gap:12px;
    margin-bottom:14px;flex-wrap:wrap
  }
  .h-search{
    flex:1;min-width:220px;max-width:380px;padding:9px 12px;
    background:var(--ia-input-bg);border:0.5px solid var(--ia-border);
    border-radius:var(--ia-r-md);color:var(--ia-text);font-size:13px;
    font-family:inherit
  }
  .h-search:focus{outline:none;border-color:var(--ia-accent)}
  .h-count{font-size:13px;color:var(--ia-text-dim)}



  .h-filters{
    display:flex;flex-wrap:wrap;gap:6px;margin-bottom:14px
  }
  .h-chip{
    padding:6px 12px;background:transparent;
    border:0.5px solid var(--ia-border);border-radius:99px;
    color:var(--ia-text-dim);font-size:12px;font-family:inherit;cursor:pointer;
    transition:all var(--ia-t)
  }
  .h-chip:hover{color:var(--ia-text);border-color:var(--ia-border-strong)}
  .h-chip.active{
    background:var(--ia-accent);color:var(--ia-accent-text);
    border-color:var(--ia-accent);font-weight:500
  }

  .h-table-wrap{
    background:var(--ia-surface);border:0.5px solid var(--ia-border);
    border-radius:var(--ia-r-lg);overflow:hidden
  }
  .h-table{width:100%;border-collapse:collapse}
  .h-table thead th{
    text-align:left;padding:12px 14px;font-size:11px;font-weight:600;
    color:var(--ia-text-dim);text-transform:uppercase;letter-spacing:.06em;
    background:var(--ia-surface-2);border-bottom:0.5px solid var(--ia-border);
    user-select:none;white-space:nowrap
  }
  .h-table thead th.sortable{cursor:pointer}
  .h-table thead th.sortable a{color:inherit;text-decoration:none;display:inline-flex;align-items:center}
  a.h-chip{text-decoration:none;display:inline-flex;align-items:center}
  #hTableWrap.is-loading{opacity:.55;transition:opacity .15s}
  #hPager{margin-top:14px}
  .h-empty-search a{color:var(--ia-link)}
  .h-table thead th.sortable:hover{color:var(--ia-text)}
  .h-table thead th .sort-arrow{
    display:inline-block;margin-left:4px;font-size:10px;
    color:var(--ia-text-muted);opacity:.5
  }
  .h-table thead th.sort-active .sort-arrow{
    color:var(--ia-link);opacity:1
  }
  .h-table tbody td{
    padding:12px 14px;font-size:13px;color:var(--ia-text);
    border-bottom:0.5px solid var(--ia-border);vertical-align:middle
  }
  .h-table tbody tr:last-child td{border-bottom:none}
  .h-table tbody tr{cursor:pointer}
  .h-table tbody tr:hover{background:var(--ia-hover)}

  .h-sale-num{font-family:'SF Mono',Menlo,monospace;font-size:12px}
  .h-sale-num.muted{color:var(--ia-text-dim);font-style:italic}
  .h-status{
    display:inline-block;padding:2px 8px;border-radius:99px;
    font-size:10px;text-transform:uppercase;letter-spacing:.06em;font-weight:600
  }
  .h-status.draft{background:rgba(255,255,255,.06);color:var(--ia-text-dim)}
  .h-status.quote{background:color-mix(in srgb, var(--ia-tint) 15%, transparent);color:var(--ia-link)}
  .h-status.unpaid{background:color-mix(in srgb, var(--ia-warn) 15%, transparent);color:var(--ia-warn)}
  .h-status.paid{background:color-mix(in srgb, var(--ia-good) 15%, transparent);color:var(--ia-good)}
  .h-status.partial{background:color-mix(in srgb, var(--ia-warn) 15%, transparent);color:var(--ia-warn)}
  .h-status.refunded{background:color-mix(in srgb, var(--ia-bad) 15%, transparent);color:var(--ia-bad)}

  .h-total{font-weight:600;text-align:right;font-variant-numeric:tabular-nums}
  .h-total.refund{color:var(--ia-bad)}
  .h-tx-group{font-family:'SF Mono',Menlo,monospace;font-size:11px;color:var(--ia-text-dim)}
  .h-tx-group.linked{color:var(--ia-link)}
  .h-meta{color:var(--ia-text-dim);font-size:12px}

  .h-empty-search{
    padding:40px 20px;text-align:center;color:var(--ia-text-dim);font-size:13px
  }
  /* ---------------------------------------------- */
  /* this block MUST stay last in the stylesheet:
     media queries add no specificity, so it has to out-order the base
     .h-table tbody td rules above, and match their specificity. */
  .h-sortbar{display:none}
  .h-more{display:none;margin:14px 0 4px;width:100%;padding:12px;
    background:transparent;border:0.5px solid var(--ia-border);
    border-radius:var(--ia-r-md);color:var(--ia-text);font-size:13px;
    font-family:inherit;cursor:pointer}
  .h-more:hover{background:rgba(127,127,127,.06)}
  .h-more.on{display:block}

  @media (max-width: 760px){
    /* count above a full-width search rather than squeezed beside it */
    .h-toolbar{flex-wrap:wrap;gap:8px}
    .h-count{flex:1 1 100%;order:-1}
    .h-search{flex:1 1 100%;max-width:none;min-width:0}

    /* sort lives in the header row on desktop; the cards have no header */
    .h-sortbar{display:flex;gap:8px;align-items:center;margin:0 0 12px}
    .h-sortbar select{flex:1;min-width:0;padding:9px 12px;font-size:13px;
      font-family:inherit;color:var(--ia-text);background:var(--ia-input-bg);
      border:0.5px solid var(--ia-border);border-radius:var(--ia-r-md)}

    /* table -> ledger rows. No labels: a 3x2 grid over
       the same <td>s, with status carried by a stripe on the row. Desktop
       markup, data attributes and the sort JS are all untouched. */
    .h-table-wrap{overflow:visible}
    .h-table, .h-table tbody{display:block;width:auto}
    .h-table thead{display:none}

    .h-table tbody tr:last-child td{border-bottom:0}
    .h-table tbody tr{
      /* 3 columns so sale # and items share row 2
         instead of stacking into a third line. */
      display:grid;grid-template-columns:auto 1fr auto;
      column-gap:8px;row-gap:2px;align-items:baseline;
      padding:9px 2px 9px 11px;
      border-bottom:.5px solid var(--ia-border);
      border-left:3px solid rgba(255,255,255,.10)
    }
    /* status, as a stripe — same palette as the chips it replaces */
    .h-table tbody tr[data-status="paid"]{border-left-color:var(--ia-good)}
    .h-table tbody tr[data-status="partial"],
    .h-table tbody tr[data-status="unpaid"]{border-left-color:var(--ia-warn)}
    .h-table tbody tr[data-status="refunded"]{border-left-color:var(--ia-bad)}
    .h-table tbody tr[data-status="quote"]{border-left-color:var(--ia-tint)}

    .h-table tbody td{display:block;padding:0;border:0;text-align:left;min-width:0}
    .h-table tbody td::before{content:none}          /* labels off */

    .h-table tbody td[data-label="Customer"]{
      grid-column:1 / 3;grid-row:1;font-size:13.5px;font-weight:600;
      overflow:hidden;text-overflow:ellipsis;white-space:nowrap
    }
    .h-table tbody td[data-label="Total"]{
      grid-column:3;grid-row:1;text-align:right;
      font-size:14.5px;font-weight:650;letter-spacing:-.01em
    }
    .h-table tbody td[data-label="Sale #"]{
      grid-column:1;grid-row:2;font-size:11.5px;color:var(--ia-text-dim);
      overflow:hidden;text-overflow:ellipsis;white-space:nowrap
    }
    .h-table tbody td[data-label="Date"]{
      grid-column:3;grid-row:2;text-align:right;font-size:11px;
      color:var(--ia-text-dim)
    }
    .h-table tbody td[data-label="Items"]{
      grid-column:2;grid-row:2;font-size:11.5px;color:var(--ia-text-dim);
      overflow:hidden;text-overflow:ellipsis;white-space:nowrap
    }

    /* location sits inline after the item count rather than on its own line */
    .h-table tbody td[data-label="Items"] .h-meta{display:inline;font-size:11.5px}
    .h-table tbody td[data-label="Items"] .h-meta::before{content:" \00b7 "}
    /* items now sits beside the sale number, so it needs its own leading dot
       (the blanket td::before above turns labels off). */
    .h-table tbody td[data-label="Items"]::before{content:"\00b7 ";color:var(--ia-text-dim)}

    /* carried elsewhere on this row, or too long to scan */
    .h-table tbody td[data-label="Status"],
    .h-table tbody td[data-label="Tx group"],
    .h-table tbody td[data-label="Staff"],
    .h-table tbody td[data-label="Customer"] .h-meta{display:none}

    .h-table tbody td.h-empty-search{grid-column:1 / -1;text-align:center}
  }
</style>
@endpush

@section('content')

<x-tenant.sale-detail-modal />

<div class="ia-page-head">
  <div class="ia-page-head-left">
    <h1 class="ia-page-title">Transaction History</h1>
    <p class="ia-page-subtitle">Every cart, sale, refund, draft, and quote.</p>
  </div>
</div>

<div class="reg-tabs-bar">
  <div class="reg-tabs-scroll">
  @include('tenant.register._tabs', ['regTab' => 'history'])
  </div>
</div>

@if(! $anySales)
  <div class="h-empty">
    <h3>No transactions yet</h3>
  </div>
@else
  @php
    // links keep the other filters and go back to page 1
    $hUrl = fn (array $over) => route('tenant.register.history.index', array_filter(array_merge(
        ['status' => implode(',', $hStatus), 'q' => $hQ, 'sort' => $hSort, 'dir' => $hDir], $over
    ), fn ($v) => $v !== null && $v !== ''));
    $hChip = function (string $f) use ($hStatus, $hUrl) {
        $next = in_array($f, $hStatus, true) ? array_diff($hStatus, [$f]) : array_merge($hStatus, [$f]);
        return $hUrl(['status' => implode(',', $next)]);
    };
    $hSortUrl = fn (string $key) => $hUrl(['sort' => $key, 'dir' => $hSort === $key ? ($hDir === 'asc' ? 'desc' : 'asc') : ($key === 'date' || $key === 'total' ? 'desc' : 'asc')]);
    $hArrow = fn (string $key) => $hSort === $key ? ($hDir === 'asc' ? '↑' : '↓') : '↕';
  @endphp
  <div class="h-filters" id="hFilters">
    <a href="{{ $hUrl(['status' => null]) }}" class="h-chip {{ $hStatus ? '' : 'active' }}" data-h-nav>All</a>
    @foreach(['draft' => 'Drafts', 'quote' => 'Quotes', 'unpaid' => 'Unpaid', 'paid' => 'Paid', 'partial' => 'Partial', 'refunded' => 'Refunded'] as $f => $label)
      <a href="{{ $hChip($f) }}" class="h-chip {{ in_array($f, $hStatus, true) ? 'active' : '' }}" data-filter="{{ $f }}" data-h-nav>{{ $label }}</a>
    @endforeach
  </div>

  {{-- the cards have no column headers to click --}}
  <div class="h-sortbar" id="hSortbar">
    <select id="hSortSelect" aria-label="Sort transactions">
      @foreach(['date:desc' => 'Newest first', 'date:asc' => 'Oldest first', 'total:desc' => 'Largest total', 'total:asc' => 'Smallest total', 'sale_number:asc' => 'Sale #', 'customer:asc' => 'Customer', 'status:asc' => 'Status'] as $v => $label)
        <option value="{{ $v }}" data-url="{{ $hUrl(['sort' => explode(':', $v)[0], 'dir' => explode(':', $v)[1]]) }}" @selected($v === $hSort . ':' . $hDir)>{{ $label }}</option>
      @endforeach
    </select>
  </div>

  <div class="h-toolbar">
    <div class="h-count" id="hCount">
      @if($rows->total())
        {{ number_format($rows->firstItem()) }}–{{ number_format($rows->lastItem()) }} of {{ number_format($rows->total()) }}
      @else
        0 of 0
      @endif
    </div>
    <input type="text" class="h-search" id="hSearch" value="{{ $hQ }}" placeholder="Search sale #, customer name, or email…" autocomplete="off"
           data-url="{{ route('tenant.register.history.index') }}">
  </div>

  <div class="h-table-wrap" id="hTableWrap">
    <table class="h-table">
      <thead>
        <tr>
          <th class="sortable {{ $hSort === 'sale_number' ? 'sort-active' : '' }}"><a href="{{ $hSortUrl('sale_number') }}" data-h-nav>Sale #<span class="sort-arrow">{{ $hArrow('sale_number') }}</span></a></th>
          <th class="sortable {{ $hSort === 'status' ? 'sort-active' : '' }}"><a href="{{ $hSortUrl('status') }}" data-h-nav>Status<span class="sort-arrow">{{ $hArrow('status') }}</span></a></th>
          <th class="sortable {{ $hSort === 'customer' ? 'sort-active' : '' }}"><a href="{{ $hSortUrl('customer') }}" data-h-nav>Customer<span class="sort-arrow">{{ $hArrow('customer') }}</span></a></th>
          <th>Items</th>
          <th class="sortable {{ $hSort === 'total' ? 'sort-active' : '' }}" style="text-align:right"><a href="{{ $hSortUrl('total') }}" data-h-nav>Total<span class="sort-arrow">{{ $hArrow('total') }}</span></a></th>
          <th>Tx group</th>
          <th class="sortable {{ $hSort === 'date' ? 'sort-active' : '' }}"><a href="{{ $hSortUrl('date') }}" data-h-nav>Date<span class="sort-arrow">{{ $hArrow('date') }}</span></a></th>
          <th>Staff</th>
        </tr>
      </thead>
      <tbody id="hTbody">
        @forelse($rows as $r)
          <tr data-id="{{ $r['id'] }}"
              data-status="{{ $r['payment_status'] }}"
              data-sale-number="{{ $r['sale_number'] ?? '' }}"
              data-customer="{{ strtolower($r['customer'] ?? '') }}"
              data-email="{{ strtolower($r['customer_email'] ?? '') }}"
              data-total="{{ $r['total_cents'] }}"
              data-date="{{ $r['paid_at'] ?? $r['updated_at'] }}">
            <td data-label="Sale #">
              @if($r['sale_number'])
                <span class="h-sale-num">{{ $r['sale_number'] }}</span>
              @else
                <span class="h-sale-num muted">—</span>
              @endif
            </td>
            <td data-label="Status">
              <span class="h-status {{ $r['payment_status'] }}">{{ $r['payment_status'] }}</span>
            </td>
            <td data-label="Customer">
              {{ $r['customer'] ?? '—' }}
              @if($r['customer_email'])
                <div class="h-meta">{{ $r['customer_email'] }}</div>
              @endif
            </td>
            <td data-label="Items">
              {{ $r['item_count'] }} {{ $r['item_count'] === 1 ? 'item' : 'items' }}
              @if($r['location_name'])
                <div class="h-meta">{{ $r['location_name'] }}</div>
              @endif
            </td>
            <td data-label="Total" class="h-total {{ $r['is_refund'] ? 'refund' : '' }}">
              {{ $r['is_refund'] ? '-' : '' }}${{ number_format($r['total_cents'] / 100, 2) }}
            </td>
            <td data-label="Tx group">
              @if($r['transaction_id'])
                <span class="h-tx-group linked" title="{{ $r['transaction_id'] }}">
                  {{ substr($r['transaction_id'], -6) }}
                </span>
              @else
                <span class="h-tx-group">—</span>
              @endif
              @if($r['refund_of_sale_number'])
                <div class="h-meta">refund of {{ $r['refund_of_sale_number'] }}</div>
              @endif
            </td>
            @php
              $dateRaw = $r['paid_at'] ?? $r['updated_at'];
              // MARKER-HISTORY-TENANT-DATE: paid_at/updated_at are UTC instants; show the shop's local date
              $dateObj = $dateRaw ? tlocal_carbon($dateRaw) : null;
            @endphp
            <td data-label="Date" class="h-meta" title="{{ $dateObj?->format('M j, Y g:i A') ?? '' }}">
              {{ $dateObj?->format('Y-m-d') ?? '—' }}
            </td>
            <td data-label="Staff" class="h-meta">{{ $r['started_by'] ?? '—' }}</td>
          </tr>
        @empty
          <tr class="empty-search-row"><td colspan="8" class="h-empty-search">No transactions match{{ $hQ !== '' ? ' "' . $hQ . '"' : '' }}{{ $hStatus ? ' with those filters' : '' }}. <a href="{{ route('tenant.register.history.index') }}" data-h-nav>Show everything</a></td></tr>
        @endforelse
      </tbody>
    </table>
  </div>

  <div id="hPager">{{ $rows->links() }}</div>
@endif

@endsection

@push('scripts')
<script>
// MARKER-HISTORY-SERVER: chips, sort, search and pages ask the server and
// swap the list in place (the URL follows, so Back and reload keep the view).
(function () {
  const PARTS = ['hFilters', 'hSortbar', 'hCount', 'hTableWrap', 'hPager'];
  let seq = 0;
  function go(url, push) {
    const mine = ++seq;
    document.getElementById('hTableWrap')?.classList.add('is-loading');
    fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then(r => r.text())
      .then(html => {
        if (mine !== seq) return;
        const doc = new DOMParser().parseFromString(html, 'text/html');
        PARTS.forEach(id => {
          const now = document.getElementById(id), next = doc.getElementById(id);
          if (now && next) now.replaceWith(next);
        });
        history[push ? 'pushState' : 'replaceState'](null, '', url);
      })
      .catch(() => { window.iaSay && iaSay('Could not load transactions. Try again.'); })
      .finally(() => { document.getElementById('hTableWrap')?.classList.remove('is-loading'); });
  }
  document.addEventListener('click', e => {
    const a = e.target.closest('#hFilters a, #hTableWrap a[data-h-nav], #hPager a');
    if (a && !e.metaKey && !e.ctrlKey) {
      e.preventDefault(); go(a.href, true);
      if (a.closest('#hPager')) document.getElementById('hFilters')?.scrollIntoView({ block: 'start', behavior: 'smooth' });
      return;
    }
    const row = e.target.closest('#hTbody tr[data-id]');
    if (row && typeof window.openSaleModal === 'function') window.openSaleModal(row.dataset.id);
  });
  document.addEventListener('change', e => {
    if (e.target.id !== 'hSortSelect') return;
    const opt = e.target.selectedOptions[0];
    if (opt && opt.dataset.url) go(opt.dataset.url, true);
  });
  const search = document.getElementById('hSearch');
  let t;
  search?.addEventListener('input', () => {
    clearTimeout(t);
    t = setTimeout(() => {
      const u = new URL(location.href);
      const v = search.value.trim();
      if (v) u.searchParams.set('q', v); else u.searchParams.delete('q');
      u.searchParams.delete('page');
      go(u.toString(), false);
    }, 300);
  });
  window.addEventListener('popstate', () => go(location.href, false));
})();
</script>
@endpush
