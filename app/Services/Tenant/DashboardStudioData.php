<?php

namespace App\Services\Tenant;

use App\Models\Tenant;
use App\Models\Tenant\TenantAppointment;
use App\Models\Tenant\TenantCapacityRule;
use App\Services\BookingService;
use App\Support\AppointmentStatus;
use App\Support\Dashboard\BlockAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * MARKER-DASH-STUDIO: the figures the Studio dashboard draws, in one pass.
 *
 * Four tiles (bookings, sales, work orders, online), the right rail (a month
 * of how busy each day is, and today's run of work) and the queue of jobs in
 * the shop. Each part is only worked out for people whose role can open the
 * area it comes from, and appointments follow the location picked in the
 * sidebar when the shop has more than one.
 *
 * Time-slot shops get a timeline with a "Next up"; drop-off (capacity) shops
 * have no times, so their rail says how full today is and lists the drop-offs,
 * with the oldest one not started as "Next up".
 */
class DashboardStudioData
{
    private Carbon $now;
    private string $tz;
    private ?string $loc;
    private string $mode;

    public function __construct(private readonly Tenant $tenant, private readonly BlockAccess $see)
    {
        $this->tz   = $tenant->timezone();
        $this->now  = Carbon::now($this->tz);
        $this->mode = ($tenant->booking_mode ?? 'drop_off') === 'time_slots' ? 'slots' : 'capacity';
        // the sidebar's location, when the shop has more than one; jobs with no location show everywhere
        $sessionLoc = session('current_location_id');
        $this->loc  = ($sessionLoc && $tenant->multi_location_enabled) ? (string) $sessionLoc : null;
    }

    public function build(): array
    {
        $schedule = $this->see->can('schedule');
        $money    = $this->see->can('reports');
        $todayAppts = $schedule ? $this->todayAppointments() : collect();

        $tiles = [];
        if ($schedule) {
            $tiles[] = $this->bookingsTile($todayAppts);
        }
        if ($money) {
            $tiles[] = $this->salesTile();
        }
        $queue = $schedule ? $this->queue() : null;
        if ($schedule) {
            $tiles[] = $this->jobsTile($queue);
        }
        if ($money) {
            $tiles[] = $this->onlineTile();
        }
        // MARKER-SITE-HEALTH: two more tiles, each only once it has something to show
        if ($this->see->can('pages')) {
            foreach ([\App\Support\SiteHealthView::dashTile($this->tenant), \App\Support\SiteHealthView::reviewsTile($this->tenant)] as $extra) {
                if ($extra) {
                    $tiles[] = $extra;
                }
            }
        }

        return [
            'mode'   => $this->mode,
            'assetS' => $this->tenant->asset_label_singular ?: 'item',
            'assetP' => $this->tenant->asset_label_plural ?: 'items',
            'tiles'  => $tiles,
            'rail'   => $schedule ? $this->rail($todayAppts) : null,
            'queue'  => $queue,
            'summary'=> $this->summary($todayAppts, $queue),
            'date'   => $this->now->format('l, F j'),
            // MARKER-UNIFIED-ADMIN: the Special orders block
            'special'=> $this->see->can('special_orders') ? $this->specialOrders() : null,
        ];
    }

    // --------------------------------------------------------- special orders

    /**
     * Open special orders, the ones that need someone first: late from the
     * vendor, then on the bench waiting to be handed over, then still to be
     * ordered, then on their way (soonest first). Five rows; `open` is how
     * many are open in all, for the link to the full list.
     */
    private function specialOrders(): array
    {
        $today = $this->now->toDateString();
        $q = \App\Models\Tenant\TenantSpecialOrder::where('tenant_id', $this->tenant->id)
            ->whereIn('status', \App\Models\Tenant\TenantSpecialOrder::STATUSES_OPEN);
        if ($this->loc) {
            $q->where(fn ($w) => $w->where('location_id', $this->loc)->orWhereNull('location_id'));
        }
        $open = (clone $q)->count();

        $rows = $q->with(['customer', 'appointment:id,ra_number'])
            ->orderByRaw("CASE
                WHEN status = 'ordered' AND expected_arrival_date IS NOT NULL AND expected_arrival_date < ? THEN 0
                WHEN status = 'arrived' THEN 1
                WHEN status = 'needed' THEN 2
                ELSE 3 END", [$today])
            ->orderByRaw('expected_arrival_date IS NULL')
            ->orderBy('expected_arrival_date')
            ->orderBy('created_at')
            ->limit(5)
            ->get()
            ->map(function ($so) use ($today) {
                $due = $so->expected_arrival_date;
                if ($so->status === 'arrived') {
                    [$label, $tone] = ['Arrived', 'good'];
                } elseif ($so->status === 'needed') {
                    [$label, $tone] = ['To order', 'warn'];
                } elseif ($due && $due->toDateString() < $today) {
                    $days = max(1, (int) $due->copy()->startOfDay()->diffInDays(Carbon::parse($today, $due->getTimezone())->startOfDay()));
                    [$label, $tone] = ['Overdue ' . $days . ' ' . ($days === 1 ? 'day' : 'days'), 'bad'];
                } elseif ($due) {
                    [$label, $tone] = ['Due ' . $due->format('M j'), 'info'];
                } else {
                    [$label, $tone] = ['On order', 'info'];
                }
                $who = $so->customer ? $so->customer->fullName() : '';
                $ref = $so->appointment?->ra_number ?: $so->so_number;

                return [
                    'name'  => ($so->quantity > 1 ? $so->quantity . ' × ' : '') . $so->item_name_snapshot,
                    'sub'   => trim($who . ($who && $ref ? ' · ' : '') . ($ref ?: '')) ?: 'Shop stock',
                    'label' => $label,
                    'tone'  => $tone,
                    'url'   => route('tenant.special-orders.show', $so->id),
                ];
            })->all();

        return ['open' => $open, 'rows' => $rows];
    }

    // ------------------------------------------------------------------ tiles

    private function bookingsTile(Collection $appts): array
    {
        $notStarted = AppointmentStatus::notStartedStatuses();
        $toCome = $appts->filter(function ($a) use ($notStarted) {
            if (! in_array($a->status, $notStarted, true)) return false;
            if ($this->mode === 'capacity' || ! $a->appointment_time) return true;
            return $this->at($a)->gte($this->now);
        })->count();

        $tile = [
            'key' => 'bookings', 'title' => 'Bookings today', 'tone' => 1,
            'value' => $appts->count(), 'pre' => '',
            'sub' => $appts->isEmpty() ? 'Nothing booked yet' : ($toCome ? $toCome . ' still to ' . ($this->mode === 'capacity' ? 'drop off' : 'arrive') : 'everyone is in'),
            'link' => route('tenant.calendar.index'),
            'say'  => 'Opening the calendar',
        ];

        if ($this->mode === 'slots') {
            // bookings by hour across the shop's open hours today (or the hours that have bookings)
            [$open, $close] = $this->hoursToday();
            $byHour = [];
            foreach ($appts as $a) {
                if (! $a->appointment_time) continue;
                $h = (int) substr((string) $a->appointment_time, 0, 2);
                $byHour[$h] = ($byHour[$h] ?? 0) + 1;
                $open = min($open, $h); $close = max($close, $h + 1);
            }
            $max = max(1, $byHour ? max($byHour) : 1);
            $bars = [];
            for ($h = $open; $h < $close; $h++) {
                $bars[] = ['h' => ($byHour[$h] ?? 0) / $max, 'n' => $byHour[$h] ?? 0, 'now' => $h === (int) $this->now->format('G'), 'label' => $this->hourLabel($h)];
            }
            $tile['chart'] = ['type' => 'bars', 'bars' => $bars, 'axis' => [$this->hourLabel($open), $this->hourLabel((int) floor(($open + $close) / 2)), $this->hourLabel($close)]];
        } else {
            ['used' => $used, 'max' => $max, 'closed' => $closed] = $this->todayLoad($appts);
            $tile['chart'] = ['type' => 'meter', 'used' => $used, 'max' => $max,
                'label' => ($closed ? 'Closed today in your hours' : ($max ? $used . ' of ' . $max . ' spots taken' : $used . ' booked · no daily limit set'))
                    // MARKER-CAPACITY-SPOTS: say why the spots and the bookings differ
                    . ($max && $used !== $appts->count() ? ' · ' . $appts->count() . ' ' . Str::plural('booking', $appts->count()) : '')];
        }

        return $tile;
    }

    private function salesTile(): array
    {
        $dayStart = $this->now->copy()->startOfDay();
        $cur  = $this->paymentsByHour($dayStart);
        $prev = $this->paymentsByHour($dayStart->copy()->subWeek());
        $nowH = (int) $this->now->format('G');
        $sumTo = fn (array $by, int $h) => array_sum(array_filter($by, fn ($k) => $k <= $h, ARRAY_FILTER_USE_KEY));
        $today = $sumTo($cur, 23);
        $lastAtThisTime = $sumTo($prev, $nowH);

        // running totals through the day; this week's line stops at the current hour
        [$open, $close] = $this->hoursToday();
        $open = min($open, $cur ? min(array_keys($cur)) : $open);
        $close = max($close, $nowH + 1);
        $curPts = []; $prevPts = [];
        for ($h = $open; $h < $close; $h++) {
            $prevPts[] = $sumTo($prev, $h);
            if ($h <= $nowH) $curPts[] = $sumTo($cur, $h);
        }
        $pct = $lastAtThisTime > 0 ? (int) round(($today - $lastAtThisTime) / $lastAtThisTime * 100) : null;
        $fmtMoney = fn (int $c) => '$' . number_format($c / 100, ($c % 100 && $c < 10000) ? 2 : 0);

        return [
            'key' => 'sales', 'title' => 'Sales today', 'tone' => 2,
            'value' => (int) round($today / 100), 'pre' => '$',
            'sub' => $pct === null ? ($today ? 'nothing by now last ' . $this->now->format('l') : 'no payments yet today')
                : ($pct > 300 ? 'up from ' . $fmtMoney((int) $lastAtThisTime) . ' by now last ' . $this->now->format('l')   // MARKER-BIG-PCT
                : (($pct >= 0 ? '+' : '−') . abs($pct) . '% vs last ' . $this->now->format('l'))),
            'link' => route('tenant.reports.money'),
            'say'  => 'Opening Reports › Money',
            'chart' => ['type' => 'spark', 'cur' => $curPts, 'prev' => $prevPts, 'slots' => max(2, $close - $open), 'axis' => ['Open', 'Now']],
        ];
    }

    private function jobsTile(?array $queue): array
    {
        $c = $queue['counts'] ?? ['waiting' => 0, 'active' => 0, 'ready' => 0];
        $total = array_sum($c);

        return [
            'key' => 'jobs', 'title' => 'Open now', 'tone' => 3,
            'value' => $total, 'pre' => '',
            'sub' => $total ? ($total === 1 ? 'appointment open' : 'appointments open') : 'nothing open — all caught up',
            'link' => route('tenant.appointments.index'),
            'say'  => 'Opening appointments',
            'chart' => ['type' => 'stack', 'parts' => [
                ['label' => 'Waiting', 'n' => $c['waiting']],
                ['label' => 'In progress', 'n' => $c['active']],
                ['label' => 'Ready', 'n' => $c['ready']],
            ]],
        ];
    }

    private function onlineTile(): array
    {
        $from = $this->now->copy()->startOfDay()->utc();
        $to   = $this->now->copy()->utc();
        $tid  = $this->tenant->id;
        $visitors = 0; $booked = 0;
        try {
            $row = DB::table('tenant_funnel_events')->where('tenant_id', $tid)->whereBetween('created_at', [$from, $to])
                ->selectRaw("COUNT(DISTINCT session_id) as v, COUNT(DISTINCT CASE WHEN event_type = 'booking_completed' THEN session_id END) as b")
                ->first();
            $visitors = (int) ($row->v ?? 0); $booked = (int) ($row->b ?? 0);
        } catch (\Throwable $e) {
            report($e);
        }
        $orders = null;
        if ($this->tenant->online_store_enabled) {
            $orders = (int) DB::table('tenant_orders')->where('tenant_id', $tid)->whereBetween('created_at', [$from, $to])->count();
        }
        // MARKER-STUDIO-ONLINE-PCT: one decimal under 10%, so 0.2% doesn't read as 0%
        $raw = $visitors > 0 ? $booked / $visitors * 100 : 0;
        $pct = $raw > 0 && $raw < 10 ? round($raw, 1) : (int) round($raw);

        return [
            'key' => 'online', 'title' => 'Online today', 'tone' => 4,
            'value' => $visitors, 'pre' => '',
            'sub' => $visitors
                ? Str::plural('visitor', $visitors) . ' · ' . $booked . ' booked' . ($orders !== null ? ' · ' . $orders . ' ' . Str::plural('order', $orders) : '')
                : 'no visitors yet today',
            'link' => route('tenant.reports.traffic'),
            'say'  => 'Opening Reports › Traffic',
            'chart' => ['type' => 'ring', 'pct' => min(100, $pct), 'label' => $visitors ? 'visit to booking' : 'share your booking link to start'],
        ];
    }

    // ------------------------------------------------------------------- rail

    private function rail(Collection $appts): array
    {
        $first = $this->now->copy()->startOfMonth();
        $last  = $this->now->copy()->endOfMonth();
        $q = TenantAppointment::where('tenant_id', $this->tenant->id)
            ->whereBetween('appointment_date', [$first->toDateString(), $last->toDateString()])
            ->whereNotIn('status', AppointmentStatus::terminalStatuses());
        $this->scopeLoc($q);
        $counts = $q->selectRaw('DATE(appointment_date) as d, COUNT(*) as n, COALESCE(SUM(slot_weight), 0) as w')
            ->groupByRaw('DATE(appointment_date)')->get()->keyBy('d');

        $caps = $this->mode === 'capacity' ? collect($this->dayLoad($first->toDateString(), (int) $last->format('j')))->keyBy('date') : collect();
        $peak = max(1, (int) ($counts->max('n') ?? 1));
        $days = [];
        for ($d = $first->copy(); $d->lte($last); $d->addDay()) {
            $k = $d->toDateString();
            $n = (int) ($counts[$k]->n ?? 0);
            $cap = $caps[$k] ?? null;
            $fill = $this->mode === 'capacity' && $cap && $cap['max'] ? min(1, ($cap['used'] ?? 0) / $cap['max']) : $n / $peak;
            $days[] = ['d' => (int) $d->format('j'), 'date' => $k, 'n' => $n, 'fill' => round($fill, 2),
                'closed' => $cap ? $cap['state'] === 'closed' : false, 'today' => $k === $this->now->toDateString(),
                'url' => route('tenant.calendar.index', ['date' => $k])];
        }

        $rail = [
            'month' => $this->now->format('F Y'),
            'lead'  => (int) $first->format('N') - 1, // Monday-first blanks
            'days'  => $days,
            'strip' => $this->strip(),
        ];

        if ($this->mode === 'slots') {
            $rail['timeline'] = $this->timeline($appts);
        } else {
            $rail['capacity'] = $this->todayLoad($appts);
            $rail['dropoffs'] = $this->dropoffs($appts);
        }

        return $rail;
    }

    private function timeline(Collection $appts): array
    {
        $rows = [];
        $nextId = null;
        foreach ($appts as $a) {
            if (! $a->appointment_time) continue;
            $at = $this->at($a);
            $done = AppointmentStatus::isDone($a->status);
            $active = in_array($a->status, AppointmentStatus::inProgressStatuses(), true);
            if ($nextId === null && ! $done && ! $active && $at->gte($this->now)) $nextId = $a->id;
            $rows[] = ['t' => $at, 'id' => $a->id, 'time' => $at->format('g:i A'), 'title' => $this->serviceSummary($a),
                'who' => $this->who($a), 'state' => $done ? 'done' : ($active ? 'active' : 'todo'),
                'assets' => $this->assets($a), 'url' => route('tenant.appointments.show', $a->id)];
        }
        // pickups and drop-offs on the route, between the appointments
        foreach ($this->routeStops() as $r) {
            $rows[] = $r;
        }
        usort($rows, fn ($x, $y) => $x['t'] <=> $y['t']);
        foreach ($rows as &$r) {
            if ($r['id'] === $nextId) $r['state'] = 'next';
            unset($r['t']);
        }
        unset($r);
        $left = count(array_filter($rows, fn ($r) => $r['state'] !== 'done'));

        return ['rows' => $rows, 'left' => $left, 'nextId' => $nextId];
    }

    /**
     * Pickups and drop-offs on the route for today, for both kinds of shop.
     * Each row carries its own time ('t' is used for ordering and removed by the caller).
     */
    private function routeStops(): array  // MARKER-STUDIO-ROUTE-STOPS
    {
        $rows = [];
        try {
            foreach ((new TenantDeliveryService($this->tenant))->forDay($this->now) as $dl) {
                $at = Carbon::parse($dl->scheduled_at, 'UTC')->setTimezone($this->tz);
                $rows[] = ['t' => $at, 'id' => 'dl-' . $dl->id, 'time' => $at->format('g:i A'),
                    'title' => ($dl->type === 'pickup' ? 'Pickup' : 'Drop-off'), 'who' => trim(($dl->customer?->first_name ?? '') . ' ' . ($dl->customer?->last_name ?? '')) ?: 'On the route',
                    'state' => $at->lt($this->now) ? 'done' : 'todo', 'status' => $at->lt($this->now) ? 'Done' : 'Scheduled',
                    'assets' => [], 'url' => route('tenant.calendar.index'), 'route' => true];
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $rows;
    }

    private function dropoffs(Collection $appts): array
    {
        $notStarted = AppointmentStatus::notStartedStatuses();
        $rows = [];
        $next = null;
        foreach ($appts->sortBy('created_at') as $a) {
            $done = AppointmentStatus::isDone($a->status);
            $active = in_array($a->status, AppointmentStatus::inProgressStatuses(), true);
            if ($next === null && in_array($a->status, $notStarted, true)) $next = $a->id;
            $rows[] = ['id' => $a->id, 'title' => $this->serviceSummary($a), 'who' => $this->who($a),
                'state' => $done ? 'done' : ($active ? 'active' : 'todo'), 'status' => AppointmentStatus::label($a->status),
                'assets' => $this->assets($a), 'url' => route('tenant.appointments.show', $a->id)];
        }
        // drop-offs have no time to sort by, so they were in booking order, with finished jobs
        // mixed in among the ones still to come: work being done first, then what's next and
        // still to come, then what's finished (booking order within each)
        $rank = ['active' => 0, 'todo' => 2, 'done' => 3];
        foreach ($rows as $i => &$r) { $r['_o'] = (($r['id'] === $next) ? 1 : $rank[$r['state']]) * 10000 + $i; }
        unset($r);
        usort($rows, fn ($x, $y) => $x['_o'] <=> $y['_o']);
        foreach ($rows as &$r) { unset($r['_o']); }
        unset($r);
        // route pickups and drop-offs follow the shop's own jobs, in time order
        $stops = $this->routeStops();
        usort($stops, fn ($x, $y) => $x['t'] <=> $y['t']);
        foreach ($stops as $st) {
            unset($st['t']);
            $rows[] = $st;
        }
        foreach ($rows as &$r) {
            if ($r['id'] === $next) $r['state'] = 'next';
        }
        unset($r);

        return ['rows' => $rows, 'left' => count(array_filter($rows, fn ($r) => $r['state'] !== 'done')), 'nextId' => $next];
    }

    // ------------------------------------------------------------------ queue

    /** Jobs in the shop: due or past and not started, in progress, or done and waiting to be collected. Oldest first. */
    private function queue(): array
    {
        $today = $this->now->toDateString();
        $q = TenantAppointment::where('tenant_id', $this->tenant->id)
            ->where(function ($w) use ($today) {
                $w->where(fn ($x) => $x->whereIn('status', AppointmentStatus::notStartedStatuses())->whereDate('appointment_date', '<=', $today))
                  ->orWhereIn('status', AppointmentStatus::inProgressStatuses())
                  ->orWhere(fn ($x) => $x->whereIn('status', AppointmentStatus::doneStatuses())->whereIn('payment_status', ['unpaid', 'partial']));
            });
        $this->scopeLoc($q);
        $all = $q->with(['customer', 'items', 'assets'])
            ->orderBy('appointment_date')->orderByRaw('appointment_time IS NULL, appointment_time')->orderBy('created_at')
            ->limit(200)->get();

        $counts = ['waiting' => 0, 'active' => 0, 'ready' => 0];
        $rows = [];
        foreach ($all as $a) {
            $g = AppointmentStatus::isDone($a->status) ? 'ready' : (in_array($a->status, AppointmentStatus::inProgressStatuses(), true) ? 'active' : 'waiting');
            $counts[$g]++;
            if (count($rows) >= 60) continue;
            $since = Carbon::parse($a->appointment_date->toDateString() . ' ' . ($a->appointment_time ?: '00:00:00'), $this->tz);
            $rows[] = [
                'id' => $a->id, 'group' => $g,
                'groupLabel' => ['waiting' => 'Waiting', 'active' => 'In progress', 'ready' => 'Ready'][$g],
                'who' => $this->who($a), 'initials' => $this->initials($a),
                'number' => $a->ra_number ?: Str::upper(Str::substr($a->id, 0, 6)),
                'title' => $this->serviceSummary($a),
                'age' => $this->age($since),
                'late' => $g === 'waiting' && $a->appointment_date->toDateString() < $today,
                'assets' => $this->assets($a),
                'notes' => Str::limit(trim((string) $a->staff_notes), 220),
                'total' => (int) $a->total_cents, 'due' => max(0, (int) $a->total_cents - (int) $a->paid_cents),
                'pay' => $a->payment_status,
                'url' => route('tenant.appointments.show', $a->id),
                'customerUrl' => $a->customer_id && $this->see->can('customers') ? route('tenant.customers.show', $a->customer_id) : null,
                'phone' => $a->customer_phone ?: ($a->customer->phone ?? null),
                // MARKER-MESSAGE-COMPOSER: Text opens the inbox composer when the shop has it
                'msg' => \App\Support\MessageTarget::forCustomer($a->customer, ['aboutType' => 'appointment', 'aboutId' => $a->id, 'aboutLabel' => 'work order ' . ($a->ra_number ?: '')]),
            ];
        }

        return ['rows' => $rows, 'counts' => $counts, 'more' => max(0, $all->count() - count($rows))];
    }

    private function summary(Collection $appts, ?array $queue): string
    {
        $bits = [];
        if ($this->see->can('schedule')) {
            $bits[] = $appts->count() ? $appts->count() . ' ' . Str::plural('booking', $appts->count()) : 'nothing booked today';
            $ready = $queue['counts']['ready'] ?? 0;
            if ($ready) $bits[] = $ready . ' ready for pickup';
        }
        if ($this->tenant->online_store_enabled && $this->see->can('orders')) {
            try {
                $toPack = (int) DB::table('tenant_orders')->where('tenant_id', $this->tenant->id)->whereIn('status', ['paid', 'processing'])->count();
                if ($toPack) $bits[] = $toPack . ' ' . Str::plural('order', $toPack) . ' to pack';
            } catch (\Throwable $e) {
            }
        }

        return implode(', ', $bits) . ($bits ? '.' : '');
    }

    // ---------------------------------------------------------------- helpers

    private function todayAppointments(): Collection
    {
        $q = TenantAppointment::where('tenant_id', $this->tenant->id)
            ->whereDate('appointment_date', $this->now->toDateString())
            ->whereNotIn('status', AppointmentStatus::terminalStatuses());
        $this->scopeLoc($q);

        return $q->orderByRaw('appointment_time IS NULL, appointment_time ASC')->orderBy('created_at')
            ->with(['customer', 'items', 'assets'])->get();
    }

    /**
     * MARKER-STUDIO-SMALL: the phone's row of days. It reaches back about 90 days (to a
     * Monday) and runs as far ahead as the shop takes bookings (Settings: how far ahead
     * customers can book; the picked location's own setting when it has one), never less
     * than four weeks. A past day that still has an appointment not finished or cancelled
     * is flagged 'open' with how many, so the row can mark it red.
     * Shaded the same way as the month: against each day's limit for drop-off shops,
     * against the busiest day in the row for time-slot shops.
     */
    private function strip(): array
    {
        $window = (int) ($this->tenant->booking_window_days ?? 60);
        if ($this->loc) {
            $own = \App\Models\Tenant\TenantLocation::where('tenant_id', $this->tenant->id)->whereKey($this->loc)->value('booking_window_days_override');
            $window = $own !== null ? (int) $own : $window;
        }
        $first = $this->now->copy()->startOfDay()->subDays(90)->startOfWeek(Carbon::MONDAY);
        $last  = $this->now->copy()->startOfDay()->addDays(max(28, min(366, $window)));
        $today = $this->now->toDateString();

        $q = TenantAppointment::where('tenant_id', $this->tenant->id)
            ->whereBetween('appointment_date', [$first->toDateString(), $last->toDateString()])
            ->whereNotIn('status', AppointmentStatus::terminalStatuses());
        $this->scopeLoc($q);
        $counts = $q->selectRaw('DATE(appointment_date) as d, COUNT(*) as n')->groupByRaw('DATE(appointment_date)')->get()->keyBy('d');
        // past days with something still open: booked for that day, and neither finished nor cancelled
        $oq = TenantAppointment::where('tenant_id', $this->tenant->id)
            ->where('appointment_date', '>=', $first->toDateString())->where('appointment_date', '<', $today)
            ->whereNotIn('status', array_values(array_unique(array_merge(AppointmentStatus::terminalStatuses(), AppointmentStatus::doneStatuses()))));
        $this->scopeLoc($oq);
        $open = $oq->selectRaw('DATE(appointment_date) as d, COUNT(*) as n')->groupByRaw('DATE(appointment_date)')->pluck('n', 'd');
        // day limits only matter from today on; the past is what happened
        $caps = $this->mode === 'capacity' ? collect($this->dayLoad($today, (int) $this->now->copy()->startOfDay()->diffInDays($last) + 1))->keyBy('date') : collect();
        $peak = max(1, (int) ($counts->max('n') ?? 1));

        $days = [];
        for ($d = $first->copy(); $d->lte($last); $d->addDay()) {
            $k = $d->toDateString();
            $n = (int) ($counts[$k]->n ?? 0);
            $cap = $caps[$k] ?? null;
            $fill = $this->mode === 'capacity' && $cap && $cap['max'] ? min(1, ($cap['used'] ?? 0) / $cap['max']) : $n / $peak;
            $days[] = ['d' => (int) $d->format('j'), 'date' => $k, 'n' => $n, 'fill' => round($fill, 2),
                'dow' => $d->format('D'), 'mon' => $d->format('M'), 'month' => $d->format('F Y'), 'monday' => $d->dayOfWeekIso === 1,
                'past' => $k < $today, 'open' => (int) ($open[$k] ?? 0),
                'closed' => $cap ? $cap['state'] === 'closed' : false, 'today' => $k === $this->now->toDateString(),
                'url' => route('tenant.calendar.index', ['date' => $k])];
        }

        return $days;
    }

    private function scopeLoc($q): void
    {
        if ($this->loc) {
            $q->where(fn ($w) => $w->where('location_id', $this->loc)->orWhereNull('location_id'));
        }
    }

    private function at(TenantAppointment $a): Carbon
    {
        return Carbon::parse($a->appointment_date->toDateString() . ' ' . $a->appointment_time, $this->tz);
    }

    private function who(TenantAppointment $a): string
    {
        $n = trim(($a->customer->first_name ?? $a->customer_first_name ?? '') . ' ' . ($a->customer->last_name ?? $a->customer_last_name ?? ''));

        return $n !== '' ? $n : 'Walk-in';
    }

    private function initials(TenantAppointment $a): string
    {
        $w = preg_split('/\s+/', $this->who($a));

        return Str::upper(Str::substr($w[0] ?? '', 0, 1) . Str::substr($w[1] ?? '', 0, 1)) ?: '·';
    }

    private function serviceSummary(TenantAppointment $a): string
    {
        $names = $a->items->pluck('item_name_snapshot')->filter()->values();
        if ($names->isEmpty()) return 'Appointment';

        return $names[0] . ($names->count() > 1 ? ' +' . ($names->count() - 1) : '');
    }

    /**
     * Each asset on a multi-asset booking, with its services and when they run.
     * Times come from the services' durations laid end to end from the start
     * time; assets have no start times of their own. Fewer than two: none.
     */
    private function assets(TenantAppointment $a): array
    {
        return \App\Support\AssetSummary::for($a, $this->tz);
    }

    private function age(Carbon $since): string
    {
        $m = max(0, (int) $since->diffInMinutes($this->now, false));
        if ($m < 60) return $m . 'm';
        if ($m < 60 * 24) return floor($m / 60) . 'h';

        return floor($m / 1440) . 'd';
    }

    private function hourLabel(int $h): string
    {
        $h = max(0, min(24, $h));

        return ((($h + 11) % 12) + 1) . ($h < 12 || $h === 24 ? 'a' : 'p');
    }

    /** Today's opening hours as whole hours, from the shop's hours (8–6 when none are set). */
    private function hoursToday(): array
    {
        $rules = TenantCapacityRule::where('tenant_id', $this->tenant->id)
            ->where(fn ($w) => $w->where(fn ($x) => $x->where('rule_type', 'default')->where('day_of_week', $this->now->dayOfWeek))
                ->orWhere(fn ($x) => $x->where('rule_type', 'override')->whereDate('specific_date', $this->now->toDateString())))
            ->get();
        $r = $rules->firstWhere('rule_type', 'override') ?? $rules->first();
        if (! $r || $r->is_closed || ! $r->open_time || ! $r->close_time) return [8, 18];

        return [(int) substr((string) $r->open_time, 0, 2), (int) ceil(((int) substr((string) $r->close_time, 0, 2)) + ((int) substr((string) $r->close_time, 3, 2)) / 60)];
    }

    /** Payments recorded on a day, by local hour (cents). Refunds are recorded negative, so they come off. */
    private function paymentsByHour(Carbon $dayStart): array
    {
        $from = $dayStart->copy()->utc();
        $to = $dayStart->copy()->endOfDay()->utc();
        $offset = $dayStart->format('P');
        $rows = DB::table('tenant_sale_payments')->where('tenant_id', $this->tenant->id)->whereBetween('recorded_at', [$from, $to])
            ->selectRaw("HOUR(CONVERT_TZ(recorded_at, '+00:00', ?)) as h, SUM(amount_cents) as c", [$offset])
            ->groupByRaw('h')->get();   // by alias: a bound expression doesn't match under ONLY_FULL_GROUP_BY
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->h] = (int) $r->c;
        }

        return $out;
    }

    /**
     * Today's spots for the bookings tile and the rail. The day-load only counts
     * spots against a daily limit on an open day, so on a closed day, or with no
     * limit set, it said "0 booked" beside a tile showing 8 bookings. Without a
     * limit the bookings are the count; a closed day says it's closed.
     */
    private function todayLoad(Collection $appts): array
    {
        $load   = $this->dayLoad($this->now->toDateString(), 1)[0] ?? null;
        $max    = $load['max'] ?? null;
        $closed = ($load['state'] ?? 'closed') === 'closed';

        return [
            'used'   => $max ? (int) ($load['used'] ?? 0) : $appts->count(),
            'max'    => $closed ? null : $max,
            'closed' => $closed,
        ];
    }

    private function dayLoad(string $start, int $days): array
    {
        try {
            return app(BookingService::class)->dayLoad($this->tenant, $start, $days);
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }
}
