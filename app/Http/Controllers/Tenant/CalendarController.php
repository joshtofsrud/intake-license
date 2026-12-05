<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\TenantAppointment;
use App\Models\Tenant\TenantCalendarBreak;
use App\Models\Tenant\TenantCapacityRule;
use App\Models\Tenant\TenantResource;
use App\Models\Tenant\TenantWalkinHold;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CalendarController extends Controller
{
    /**
     * Calendar index — routes to day/week/month based on ?view= query param.
     * Default: day. Each view loads its own data shape via a private helper
     * and renders a shared shell that includes the appropriate grid partial.
     *
     * Resource filtering and tenant-local "today" math are shared across
     * all three views via the helpers below.
     */
    public function index(Request $request)
    {
        $tenant = tenant();
        $mode   = $tenant->booking_mode ?? 'drop_off';

        // Month view exists only for time-slot mode in v1; drop-off has day + week.
        $allowedViews = $mode === 'time_slots'
            ? ['day', 'week', 'month']
            : ['day', 'week'];

        // remember the last Day/Week/Month choice. If ?view=
        // is given explicitly, honor it and persist it in a 1-year cookie. If
        // not (e.g. arriving from the nav), fall back to the remembered view,
        // then to 'day'.
        $remembered = $request->cookie('calendar_view');
        $explicit   = $request->query('view');
        $view = $explicit ?: ($remembered ?: 'day');
        if (!in_array($view, $allowedViews, true)) {
            $view = 'day';
        }
        if ($explicit && in_array($explicit, $allowedViews, true)) {
            \Illuminate\Support\Facades\Cookie::queue('calendar_view', $explicit, 60 * 24 * 365);
        }

        if ($mode === 'drop_off') {
            return match ($view) {
                'week'  => $this->dropOffWeekView($request),
                default => $this->dropOffDayView($request),
            };
        }

        return match ($view) {
            'week'  => $this->weekView($request),
            'month' => $this->monthView($request),
            default => $this->dayView($request),
        };
    }

    /* ============================================================
     * Drop-off mode — day view
     * Per-resource swimlanes within a single day. No time axis.
     * Appointments stack within their resource column, ordered by
     * stack_order (manual drag) then RA number (newest last).
     * ============================================================ */
    protected function dropOffDayView(Request $request)
    {
        $tenant = tenant();
        $date   = $this->resolveDate($request->query('date'), $tenant);

        // MARKER-RESOURCE-TYPES: pools lead, so unclaimed work is seen first
        $resources = \App\Models\Tenant\TenantResource::where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->orderByRaw("type = 'pool' DESC")
            ->orderBy('sort_order')
            ->get(['id', 'name', 'subtitle', 'color_hex', 'max_appointments_per_day', 'type', 'metadata']);

        // Active appointments for the day, all resources at once.
        $appointments = \App\Models\Tenant\TenantAppointment::where('tenant_id', $tenant->id)
            ->where('appointment_date', $date->toDateString())
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->orderBy('ra_number')
            ->with(['items:id,appointment_id,appointment_asset_id,item_name_snapshot,duration_minutes_snapshot,duration_minutes_override', 'assets:id,appointment_id,asset_name_snapshot,identifier_snapshot,sort_order']) // MARKER-MULTI-ASSET-COUNT
            ->get([
                'id', 'ra_number', 'resource_id', 'status',
                'customer_first_name', 'customer_last_name',
                'receiving_method_snapshot', 'slot_weight',
                // the "2 items" popover reads the time to list each item's times
                'appointment_date', 'appointment_time',
            ])
            ->groupBy('resource_id');

        // MARKER-RESOURCE-TYPES: appointments with no column used to be drawn
        // nowhere. They show in the shop's pool, or in an Unassigned column.
        $unassigned = $appointments->get('', collect());
        if ($unassigned->isNotEmpty()) {
            $appointments->forget('');
            $home = $this->unassignedHome($resources);
            $appointments->put($home->id, $appointments->get($home->id, collect())->concat($unassigned)->values());
        }

        return view('tenant.calendar.dropoff', [
            'mode'         => 'drop_off',
            'view'         => 'day',
            'date'         => $date,
            'resources'    => $resources,
            'appointments' => $appointments,
        ]);
    }

    /* ============================================================
     * Drop-off mode — week view
     * Resources as rows, days as columns. Each cell stacks the
     * appointments for that resource on that day.
     * ============================================================ */
    protected function dropOffWeekView(Request $request)
    {
        $tenant = tenant();
        $anchor = $this->resolveDate($request->query('date'), $tenant);

        // Sunday-anchored week (matches existing weekView convention).
        $weekStart = $anchor->copy()->startOfWeek(Carbon::SUNDAY);
        $weekEnd   = $weekStart->copy()->addDays(6);

        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $days[] = $weekStart->copy()->addDays($i);
        }

        // MARKER-RESOURCE-TYPES: pools lead, so unclaimed work is seen first
        $resources = \App\Models\Tenant\TenantResource::where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->orderByRaw("type = 'pool' DESC")
            ->orderBy('sort_order')
            ->get(['id', 'name', 'subtitle', 'color_hex', 'max_appointments_per_day', 'type', 'metadata']);

        $appointments = \App\Models\Tenant\TenantAppointment::where('tenant_id', $tenant->id)
            ->whereBetween('appointment_date', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->orderBy('appointment_date')
            ->orderBy('ra_number')
            ->get([
                'id', 'ra_number', 'resource_id', 'status',
                'customer_first_name', 'customer_last_name',
                'receiving_method_snapshot', 'slot_weight',
                // the "2 items" popover reads the time to list each item's times
                'appointment_date', 'appointment_time',
            ]);

        // Group by (date, resource) tuple key so the Blade can render cell-by-cell.
        // MARKER-RESOURCE-TYPES: no column → the shop's pool (or an Unassigned
        // row). The 'unassigned' key used to match no row, so these never showed.
        $home = $appointments->contains(fn ($a) => $a->resource_id === null)
            ? $this->unassignedHome($resources) : null;
        $byCell = [];
        foreach ($appointments as $appt) {
            $key = $appt->appointment_date->format('Y-m-d') . '|' . ($appt->resource_id ?? $home->id);
            $byCell[$key][] = $appt;
        }

        return view('tenant.calendar.dropoff-week', [
            'mode'         => 'drop_off',
            'view'         => 'week',
            'weekStart'    => $weekStart,
            'weekEnd'      => $weekEnd,
            'days'         => $days,
            'resources'    => $resources,
            'byCell'       => $byCell,
        ]);
    }

    /**
     * MARKER-RESOURCE-TYPES: where appointments with no column are drawn —
     * the pool that catches unassigned drop-offs, else the first pool, else
     * an "Unassigned" row put in front of the others (it takes no drops).
     */
    protected function unassignedHome(\Illuminate\Support\Collection $resources): \App\Models\Tenant\TenantResource
    {
        $home = $resources->first(fn ($r) => $r->catchesUnassigned())
            ?? $resources->first(fn ($r) => $r->isPool());
        if ($home) {
            return $home;
        }
        $row = new \App\Models\Tenant\TenantResource([
            'name' => 'Unassigned', 'subtitle' => 'Drag to a column to assign',
            'color_hex' => '#64748B', 'type' => 'pool',
        ]);
        $row->id = 'unassigned';
        $resources->prepend($row);
        return $row;
    }

    /**
     * MARKER-RESOURCE-TYPES: Claim — move a ticket out of a pool (or out of
     * Unassigned) into the signed-in person's own column.
     */
    public function claim(Request $request)
    {
        $tenant = tenant();
        $request->validate(['appointment_id' => ['required', 'string', 'uuid']]);
        $me = \Illuminate\Support\Facades\Auth::guard('tenant')->user();

        $appt = \App\Models\Tenant\TenantAppointment::where('tenant_id', $tenant->id)
            ->where('id', $request->input('appointment_id'))->firstOrFail();

        $pool = $appt->resource_id
            ? \App\Models\Tenant\TenantResource::where('tenant_id', $tenant->id)->find($appt->resource_id)
            : null;
        if ($appt->resource_id && (! $pool || ! $pool->isPool())) {
            $who = $pool?->name ?? 'someone';
            return response()->json(['ok' => false, 'message' => "Already claimed by {$who}."], 409);
        }
        if ($pool && $pool->claimPolicy() === 'managers' && ! $me?->isManager()) {
            return response()->json(['ok' => false, 'message' => "Only managers and owners can claim from {$pool->name}."], 403);
        }

        $mine = \App\Models\Tenant\TenantResource::where('tenant_id', $tenant->id)
            ->where('staff_user_id', $me?->id)->where('is_active', true)->first();
        if (! $mine) {
            return response()->json([
                'ok' => false,
                'message' => "You're not on the calendar yet. Switch your Calendar on in Team, then claim.",
                'action_url' => route('tenant.team.index'),
            ], 422);
        }

        $appt->update(['resource_id' => $mine->id]);

        return response()->json(['ok' => true, 'message' => "{$appt->ra_number} claimed by {$mine->name}."]);
    }

    /* ============================================================
     * Drop-off reschedule endpoint
     * Accepts: appointment_id, new_date (YYYY-MM-DD), new_resource_id
     * Updates the appointment row with appropriate validation.
     * Used by drag-between-days and drag-between-resources.
     * ============================================================ */
    public function dropOffReschedule(Request $request)
    {
        $tenant = tenant();
        $request->validate([
            'appointment_id'  => ['required', 'string', 'uuid'],
            'new_date'        => ['required', 'date'],
            'new_resource_id' => ['nullable', 'string', 'uuid'],
        ]);

        $appt = \App\Models\Tenant\TenantAppointment::where('tenant_id', $tenant->id)
            ->where('id', $request->input('appointment_id'))
            ->firstOrFail();

        $newResourceId = $request->input('new_resource_id');
        if ($newResourceId) {
            $resourceOk = \App\Models\Tenant\TenantResource::where('tenant_id', $tenant->id)
                ->where('id', $newResourceId)
                ->where('is_active', true)
                ->exists();
            if (!$resourceOk) {
                return response()->json(['success' => false, 'message' => 'Invalid resource.'], 422);
            }
        }

        $appt->update([
            'appointment_date' => $request->input('new_date'),
            'resource_id'      => $newResourceId ?? $appt->resource_id,
        ]);

        return response()->json([
            'success'    => true,
            'date'       => $appt->appointment_date->format('Y-m-d'),
            'resource_id'=> $appt->resource_id,
        ]);
    }

    /* ============================================================
     * Day view — high-fidelity time-axis grid with resource columns
     * ============================================================ */
    protected function dayView(Request $request)
    {
        $tenant = tenant();
        $tz     = $tenant->timezone();

        $date = $this->resolveDate($request->query('date'), $tenant);
        $dateStr = $date->toDateString();

        $prevDate = $date->copy()->subDay()->toDateString();
        $nextDate = $date->copy()->addDay()->toDateString();
        $todayStr = $tenant->localToday()->toDateString();
        $isToday  = $dateStr === $todayStr;

        [$allResources, $resources, $visibleIds, $myResource, $filterMode]
            = $this->resolveResources($tenant, $request);

        $rule = TenantCapacityRule::where('tenant_id', $tenant->id)
            ->where('rule_type', 'default')
            ->where('day_of_week', $date->dayOfWeek)
            ->first();

        $hasRule  = $rule && $rule->open_time && $rule->close_time;
        $rawOpen  = $hasRule ? $this->timeToMinutes($rule->open_time)  : 9 * 60;
        $rawClose = $hasRule ? $this->timeToMinutes($rule->close_time) : 17 * 60;
        $slotMin  = max((int) ($rule->slot_interval_minutes ?? 30), 15);

        $appointments = TenantAppointment::query()
            ->where('tenant_id', $tenant->id)
            ->where('appointment_date', $dateStr)
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->whereNotNull('appointment_time')
            ->whereIn('resource_id', $visibleIds)
            ->with(['items:id,appointment_id,appointment_asset_id,item_name_snapshot,duration_minutes_snapshot,duration_minutes_override,prep_before_minutes_snapshot,cleanup_after_minutes_snapshot', 'assets:id,appointment_id,asset_name_snapshot,identifier_snapshot,sort_order']) // MARKER-MULTI-ASSET-COUNT
            ->orderBy('appointment_time')
            ->get([
                'id', 'resource_id', 'customer_first_name', 'customer_last_name',
                'appointment_time', 'appointment_end_time', 'total_duration_minutes',
                'status', 'total_cents', 'needs_time_review', 'appointment_date',
            ]);

        // Render bounds extend beyond the capacity rule's open/close hours so
        // adjacent context (early-morning prep, post-close wrap-up, classes
        // running outside business hours) is visible. The bounds:
        //   1. Always show ±60 min around open/close as buffer.
        //   2. Stretch further to include any appointments that fall outside.
        //   3. Clamped to [0, 1440] so we never render past midnight either way.
        $bufferMin = 60;
        $earliestApptMin = $rawOpen;
        $latestApptMin   = $rawClose;
        foreach ($appointments as $a) {
            $startMin = $this->timeToMinutes($a->appointment_time);
            if ($startMin === null) { continue; }
            $endMin = $a->appointment_end_time
                ? $this->timeToMinutes($a->appointment_end_time)
                : $startMin + (int) ($a->total_duration_minutes ?? 60);
            $earliestApptMin = min($earliestApptMin, $startMin);
            $latestApptMin   = max($latestApptMin, $endMin);
        }

        $openMin  = max(0,    min($rawOpen,  $earliestApptMin) - $bufferMin);
        $closeMin = min(1440, max($rawClose, $latestApptMin)   + $bufferMin);

        $breakWindows = $this->collectBreakWindows($tenant->id, $date);
        $holdWindows  = $this->collectHoldWindows($tenant->id, $date);

        // Customer prefill — when the calendar is opened from the customer
        // detail page via "+ New appointment", auto-open the QuickBook modal
        // with the customer pre-selected. Falls back to no prefill on bad ids.
        $prefillCustomer = null;
        $customerIdParam = $request->query('customer_id');
        if ($customerIdParam) {
            $c = \App\Models\Tenant\TenantCustomer::where('tenant_id', $tenant->id)
                ->where('id', $customerIdParam)
                ->first(['id', 'first_name', 'last_name', 'email', 'phone']);
            if ($c) {
                $prefillCustomer = [
                    'id'         => $c->id,
                    'first_name' => $c->first_name,
                    'last_name'  => $c->last_name,
                    'email'      => $c->email,
                    'phone'      => $c->phone,
                ];
            }
        }

                // days holding an appointment staff added over
        // the limit, with the real numbers so the banner can say 7 of 6.
        $overCapacityDays = [];
        $overDates = \App\Models\Tenant\TenantAppointment::where('tenant_id', tenant()->id)
            ->where('override_capacity', true)
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->where('appointment_date', '>=', now(tenant()->timezone())->toDateString())
            ->distinct()->pluck('appointment_date')->all();
        if ($overDates) {
            $svc = app(\App\Services\BookingService::class);
            foreach ($overDates as $d) {
                $ds = $d instanceof \Carbon\Carbon ? $d->toDateString() : (string) $d;
                $row = $svc->dayLoad(tenant(), $ds, 1)[0] ?? null;
                if ($row && $row['max'] !== null && $row['used'] > $row['max']) {
                    $overCapacityDays[$ds] = ['used' => $row['used'], 'max' => $row['max']];
                }
            }
        }

return view('tenant.calendar.index', [
            'overCapacityDays' => $overCapacityDays,
            'viewMode'      => 'day',
            'date'          => $date,
            'dateStr'       => $dateStr,
            'prevDate'      => $prevDate,
            'nextDate'      => $nextDate,
            'todayStr'      => $todayStr,
            'isToday'       => $isToday,
            'resources'     => $resources,
            'allResources'  => $allResources,
            'myResource'    => $myResource,
            'filterMode'    => $filterMode,
            'hasRule'       => $hasRule,
            'openMin'       => $openMin,
            'closeMin'      => $closeMin,
            'slotMin'       => $slotMin,
            'appointments'  => $appointments,
            'breakWindows'  => $breakWindows,
            'holdWindows'   => $holdWindows,
            'prefillCustomer' => $prefillCustomer,
        ]);
    }

    /* ============================================================
     * Week view — per-resource swimlanes, 7 day-columns Sun–Sat
     * Compact-list rendering. No continuous time axis; appointments
     * stack inside their day-cell ordered by appointment_time.
     * ============================================================ */
    protected function weekView(Request $request)
    {
        $tenant = tenant();

        // Sunday-anchored week containing the requested date.
        $anchor      = $this->resolveDate($request->query('date'), $tenant);
        $weekStart   = $anchor->copy()->startOfWeek(Carbon::SUNDAY);
        $weekEnd     = $weekStart->copy()->addDays(6);
        $weekStartStr = $weekStart->toDateString();
        $weekEndStr   = $weekEnd->toDateString();

        // Build the seven days for the header row.
        $days = [];
        $todayStr = $tenant->localToday()->toDateString();
        for ($i = 0; $i < 7; $i++) {
            $d = $weekStart->copy()->addDays($i);
            $ds = $d->toDateString();
            $days[] = [
                'date'     => $d,
                'dateStr'  => $ds,
                'short'    => $d->format('D'),       // Sun, Mon
                'num'      => $d->format('j'),       // 1–31
                'isToday'  => $ds === $todayStr,
                'isWeekend'=> in_array($d->dayOfWeek, [0, 6], true),
            ];
        }

        $prevDate = $weekStart->copy()->subWeek()->toDateString();
        $nextDate = $weekStart->copy()->addWeek()->toDateString();

        [$allResources, $resources, $visibleIds, $myResource, $filterMode]
            = $this->resolveResources($tenant, $request);

        // Pull all active appointments in the week range, scoped + ordered.
        // We hydrate items so the per-cell rendering can show service name.
        $appointments = TenantAppointment::query()
            ->where('tenant_id', $tenant->id)
            ->whereBetween('appointment_date', [$weekStartStr, $weekEndStr])
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->whereNotNull('appointment_time')
            ->whereIn('resource_id', $visibleIds)
            ->with(['items:id,appointment_id,appointment_asset_id,item_name_snapshot,duration_minutes_snapshot,duration_minutes_override', 'assets:id,appointment_id,asset_name_snapshot,identifier_snapshot,sort_order']) // MARKER-MULTI-ASSET-COUNT
            ->orderBy('appointment_date')
            ->orderBy('appointment_time')
            ->get([
                'id', 'resource_id', 'customer_first_name', 'customer_last_name',
                'appointment_date', 'appointment_time', 'total_duration_minutes',
                'status', 'needs_time_review',
            ]);

        // Group: resource_id => date => collection of appointments.
        // The Blade renders one row per resource, then iterates $days for cells.
        $byResourceDate = [];
        foreach ($appointments as $a) {
            $rid = $a->resource_id;
            $ds  = is_string($a->appointment_date)
                ? $a->appointment_date
                : $a->appointment_date->toDateString();
            $byResourceDate[$rid][$ds][] = $a;
        }

        return view('tenant.calendar.index', [
            'viewMode'        => 'week',
            'weekStart'       => $weekStart,
            'weekEnd'         => $weekEnd,
            'weekStartStr'    => $weekStartStr,
            'weekEndStr'      => $weekEndStr,
            'days'            => $days,
            'prevDate'        => $prevDate,
            'nextDate'        => $nextDate,
            'todayStr'        => $todayStr,
            'resources'       => $resources,
            'allResources'    => $allResources,
            'myResource'      => $myResource,
            'filterMode'      => $filterMode,
            'byResourceDate'  => $byResourceDate,
        ]);
    }

    /* ============================================================
     * Month view — 6×7 density grid. Always 6 weeks so layout is stable.
     * Up to 4 stacked color-coded bars per cell, "+N more" overflow.
     * Hover bar = tooltip; click cell = drill to day view.
     * ============================================================ */
    protected function monthView(Request $request)
    {
        $tenant = tenant();

        $anchor    = $this->resolveDate($request->query('date'), $tenant);
        $monthStart = $anchor->copy()->startOfMonth();
        $monthEnd   = $anchor->copy()->endOfMonth();

        // Grid: always 6 weeks (42 cells), Sunday-anchored. Spillover
        // before/after gets greyed out. Stable layout = no jump on month flip.
        $gridStart = $monthStart->copy()->startOfWeek(Carbon::SUNDAY);
        $gridEnd   = $gridStart->copy()->addDays(41);

        $todayStr = $tenant->localToday()->toDateString();
        $cells = [];
        for ($i = 0; $i < 42; $i++) {
            $d  = $gridStart->copy()->addDays($i);
            $ds = $d->toDateString();
            $cells[] = [
                'date'         => $d,
                'dateStr'      => $ds,
                'num'          => $d->format('j'),
                'inMonth'      => $d->month === $anchor->month,
                'isToday'      => $ds === $todayStr,
                'dayOfWeek'    => $d->dayOfWeek,
            ];
        }

        $prevDate = $monthStart->copy()->subMonthNoOverflow()->toDateString();
        $nextDate = $monthStart->copy()->addMonthNoOverflow()->toDateString();

        [$allResources, $resources, $visibleIds, $myResource, $filterMode]
            = $this->resolveResources($tenant, $request);

        // Pull all active appointments in the visible 6-week window.
        // Even spillover days render their bars — feels weird for the cell
        // to be empty when you can see the appt is there, just outside the month.
        $appointments = TenantAppointment::query()
            ->where('tenant_id', $tenant->id)
            ->whereBetween('appointment_date', [$gridStart->toDateString(), $gridEnd->toDateString()])
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->whereNotNull('appointment_time')
            ->whereIn('resource_id', $visibleIds)
            ->with(['items:id,appointment_id,item_name_snapshot'])
            ->orderBy('appointment_date')
            ->orderBy('appointment_time')
            ->get([
                'id', 'resource_id', 'customer_first_name', 'customer_last_name',
                'appointment_date', 'appointment_time', 'status',
            ]);

        // Group: date => collection. Resource is preserved on each appt so the
        // bar color matches its resource. Up to 4 visible per cell.
        $byDate = [];
        foreach ($appointments as $a) {
            $ds = is_string($a->appointment_date)
                ? $a->appointment_date
                : $a->appointment_date->toDateString();
            $byDate[$ds][] = $a;
        }

        // Resource color lookup — keep small, used by the bar renderer.
        $resourceColors = $allResources->pluck('color_hex', 'id')->all();
        $resourceNames  = $allResources->pluck('name', 'id')->all();

        return view('tenant.calendar.index', [
            'viewMode'       => 'month',
            'monthAnchor'    => $anchor,
            'monthLabel'     => $anchor->format('F Y'),
            'cells'          => $cells,
            'prevDate'       => $prevDate,
            'nextDate'       => $nextDate,
            'todayStr'       => $todayStr,
            'resources'      => $resources,
            'allResources'   => $allResources,
            'myResource'     => $myResource,
            'filterMode'     => $filterMode,
            'byDate'         => $byDate,
            'resourceColors' => $resourceColors,
            'resourceNames'  => $resourceNames,
        ]);
    }

    /* ============================================================
     * Helpers — shared across all three views
     * ============================================================ */

    /**
     * Parse a YYYY-MM-DD string (or null) into a Carbon date in tenant TZ.
     * Falls back to "today" on any parse error or empty input.
     */
    protected function resolveDate(?string $param, $tenant): Carbon
    {
        $tz = $tenant->timezone();
        try {
            return $param
                ? Carbon::parse($param, $tz)->startOfDay()
                : $tenant->localToday();
        } catch (\Throwable $e) {
            return $tenant->localToday();
        }
    }

    /**
     * Resolve which resources to show based on the ?resources= query param.
     * Returns: [allResources, visibleResources, visibleIds, myResource, filterMode].
     *
     * - "all" or absent  → every active resource (default — users can narrow
     *                      via the chips, and their selection is persisted to
     *                      localStorage on the client and replayed on next visit)
     * - "uuid1,uuid2"    → just those (intersected with active)
     * - empty result     → falls back to all
     *
     * `myResource` is still surfaced (for "highlight my appointments" UI hooks
     * elsewhere) but no longer drives the default filter — the user starts
     * with everyone visible and clicks names to narrow.
     */
    protected function resolveResources($tenant, Request $request): array
    {
        $allResources = TenantResource::query()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $userId = Auth::guard('tenant')->id();
        $myResource = $userId
            ? $allResources->firstWhere('staff_user_id', $userId)
            : null;

        $filterParam = trim((string) $request->query('resources', ''));
        if ($filterParam === '' || $filterParam === 'all') {
            $visibleIds = $allResources->pluck('id')->all();
            $filterMode = 'all';
        } else {
            $requestedIds = array_filter(array_map('trim', explode(',', $filterParam)));
            $visibleIds = $allResources->whereIn('id', $requestedIds)->pluck('id')->all();
            if (empty($visibleIds)) {
                $visibleIds = $allResources->pluck('id')->all();
                $filterMode = 'all';
            } else {
                $filterMode = 'custom';
            }
        }

        $resources = $allResources->whereIn('id', $visibleIds)->values();

        return [$allResources, $resources, $visibleIds, $myResource, $filterMode];
    }

    protected function timeToMinutes(string $hms): int
    {
        $parts = explode(':', $hms);
        return ((int) ($parts[0] ?? 0)) * 60 + ((int) ($parts[1] ?? 0));
    }

    protected function collectBreakWindows(string $tenantId, Carbon $date): array
    {
        $records = TenantCalendarBreak::where('tenant_id', $tenantId)
            ->where(function ($q) use ($date) {
                $q->where(function ($q2) use ($date) {
                    // starts_at is UTC; bound by the
                    // tenant day's UTC range instead of whereDate.
                    [$dS, $dE] = tenant_day_utc_range($date);
                    $q2->where('is_recurring', false)
                       ->where('starts_at', '>=', $dS)
                       ->where('starts_at', '<',  $dE);
                })->orWhere(function ($q2) use ($date) {
                    $q2->where('is_recurring', true)
                       ->where('starts_at', '<=', $date->copy()->endOfDay())
                       ->where(function ($q3) use ($date) {
                           $q3->whereNull('recurrence_until')
                              ->orWhere('recurrence_until', '>=', $date->toDateString());
                       });
                });
            })
            ->get(['id','resource_id','label','starts_at','ends_at','is_recurring','recurrence_type','recurrence_config']);

        return $this->expandWindows($records, $date, 'label');
    }

    protected function collectHoldWindows(string $tenantId, Carbon $date): array
    {
        $now = now();
        $records = TenantWalkinHold::where('tenant_id', $tenantId)
            ->whereNull('converted_at')
            ->where(function ($q) use ($now) {
                $q->whereNull('auto_release_at')->orWhere('auto_release_at', '>', $now);
            })
            ->where(function ($q) use ($date) {
                $q->where(function ($q2) use ($date) {
                    // starts_at is UTC; bound by the
                    // tenant day's UTC range instead of whereDate.
                    [$dS, $dE] = tenant_day_utc_range($date);
                    $q2->where('is_recurring', false)
                       ->where('starts_at', '>=', $dS)
                       ->where('starts_at', '<',  $dE);
                })->orWhere(function ($q2) use ($date) {
                    $q2->where('is_recurring', true)
                       ->where('starts_at', '<=', $date->copy()->endOfDay())
                       ->where(function ($q3) use ($date) {
                           $q3->whereNull('recurrence_until')
                              ->orWhere('recurrence_until', '>=', $date->toDateString());
                       });
                });
            })
            ->get(['id','resource_id','starts_at','ends_at','is_recurring','recurrence_type','recurrence_config','notes']);

        return $this->expandWindows($records, $date, 'notes');
    }

    protected function expandWindows($records, Carbon $target, string $labelField): array
    {
        $windows = [];
        foreach ($records as $r) {
            if (!$r->is_recurring) {
                $start = Carbon::parse($r->starts_at);
                $end   = Carbon::parse($r->ends_at);
                $windows[] = [
                    'id'           => $r->id,
                    'resource_id'  => $r->resource_id,
                    'starts_min'   => $start->hour * 60 + $start->minute,
                    'ends_min'     => $end->hour * 60 + $end->minute,
                    'label'        => $r->{$labelField} ?? '',
                    'is_recurring' => false,
                ];
                continue;
            }

            if (!$this->recurrenceAppliesOnDate($r->recurrence_type, $r->recurrence_config, $target)) {
                continue;
            }

            $origStart = Carbon::parse($r->starts_at);
            $origEnd   = Carbon::parse($r->ends_at);
            $windows[] = [
                'id'           => $r->id,
                'resource_id'  => $r->resource_id,
                'starts_min'   => $origStart->hour * 60 + $origStart->minute,
                'ends_min'     => $origEnd->hour * 60 + $origEnd->minute,
                'label'        => $r->{$labelField} ?? '',
                'is_recurring' => true,
            ];
        }
        return $windows;
    }

    protected function recurrenceAppliesOnDate(?string $type, $config, Carbon $target): bool
    {
        if ($type === 'daily') return true;

        if ($type === 'weekly') {
            $days = is_array($config) ? ($config['days'] ?? []) : [];
            if (!is_array($days) || empty($days)) return false;
            $targetDow = strtolower(substr($target->format('D'), 0, 3));
            $normalized = array_map(fn($d) => strtolower(substr((string) $d, 0, 3)), $days);
            return in_array($targetDow, $normalized, true);
        }

        if ($type === 'monthly') {
            $dayOfMonth = is_array($config) ? (int) ($config['day_of_month'] ?? 0) : 0;
            if ($dayOfMonth < 1 || $dayOfMonth > 31) return false;
            return (int) $target->format('j') === $dayOfMonth;
        }

        return false;
    }
}
