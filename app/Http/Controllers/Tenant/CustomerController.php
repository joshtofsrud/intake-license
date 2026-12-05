<?php
// MARKER-TZ-LOCAL: stamps shown in the shop's time zone, not UTC

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\TenantCustomer;
use App\Models\Tenant\TenantCustomerNote;
use App\Models\Tenant\TenantAppointment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $tenant = tenant();

        if ($request->has('detail') && ($request->expectsJson() || $request->ajax())) {
            return $this->jsonDetail($tenant, $request->input('detail'));
        }

        $search        = $request->input('s', '');
        $createdAfter  = $request->input('created_after', '');
        // When the dashboard's "new customers" tile links here, default sort
        // to newest-first so the new arrivals are immediately visible.
        $defaultSort   = $createdAfter ? 'added_desc' : 'name_asc';
        $sort          = $request->input('sort', $defaultSort);
        $page          = max(1, (int) $request->input('page', 1));
        $perPage       = 25;

        $q = TenantCustomer::where('tenant_id', $tenant->id)->notErased();
        if ($createdAfter) {
            try {
                $q->where('created_at', '>=', \Carbon\Carbon::parse($createdAfter)->startOfDay());
            } catch (\Throwable $e) {
                $createdAfter = ''; // bad date, ignore silently
            }
        }

        if ($search) {
            // MARKER-NAME-SEARCH: full names too; a tag name is a thing people search for.
            \App\Support\CustomerMatch::apply($q, $search, ['email', 'phone'],
                fn ($w, $like) => $w->orWhereHas('tags', fn ($t) => $t->where('tenant_customer_tags.name', 'like', $like)));
        }

        // ?tag={id}, where a chip on the record links to.
        $tagId     = (string) $request->input('tag', '');
        $tagFilter = null;
        if ($tagId !== '') {
            $tagFilter = \App\Models\Tenant\TenantCustomerTag::where('tenant_id', $tenant->id)
                ->where('id', $tagId)->first();
            if ($tagFilter) {
                $q->whereHas('tags', fn ($t) => $t->where('tenant_customer_tags.id', $tagFilter->id));
            } else {
                $tagId = ''; // stale link; show everyone rather than nobody
            }
        }

        // VIPs-only filter is a sort option for UX simplicity. When
        // selected, filter to is_vip=true and order by name ascending.
        if ($sort === 'vips_only') {
            $q->where('is_vip', true);
        }

        // same pseudo-sort pattern. A portal account
        // is exactly "has set a password".
        if ($sort === 'has_account') {
            $q->whereNotNull('password');
        }
        if ($sort === 'no_account') {
            $q->whereNull('password');
        }

        // same pattern as VIPs. Also the practical route to
        // finding records where a business was typed into a person's name.
        if ($sort === 'businesses_only') {
            $q->where('customer_type', \App\Models\Tenant\TenantCustomer::TYPE_BUSINESS);
        }

        // "Last service" means finished work, whatever the finished status is called
        // (completed, plus the older shipped/closed). It used to look for
        // 'completed' only, which left the column blank for most customers.
        $done    = \App\Support\AppointmentStatus::doneStatuses();
        $doneIn  = implode(',', array_fill(0, count($done), '?'));
        // by customer id, or by email for older work orders that carry no id
        $lastServiceSql = "GREATEST(
            COALESCE((SELECT MAX(a.appointment_date) FROM tenant_appointments a
                       WHERE a.tenant_id = ? AND a.customer_id = tenant_customers.id AND a.status IN ($doneIn)), '0000-00-00'),
            COALESCE((SELECT MAX(a.appointment_date) FROM tenant_appointments a
                       WHERE a.tenant_id = ? AND a.customer_id IS NULL AND tenant_customers.email IS NOT NULL
                         AND a.customer_email = tenant_customers.email AND a.status IN ($doneIn)), '0000-00-00'))";
        $lastServiceBind = array_merge([$tenant->id], $done, [$tenant->id], $done);
        $spendSql = "(SELECT COALESCE(SUM(p.amount_cents), 0) FROM tenant_sale_payments p
                       JOIN tenant_sales s ON s.id = p.sale_id
                      WHERE p.tenant_id = ? AND s.customer_id = tenant_customers.id)";

        // Sort. Spend and last service are ordered in the query, across the whole
        // list; they used to be re-sorted after the page was fetched, which only
        // shuffled the 25 customers already on screen.
        switch ($sort) {
            case 'spend_desc':
                $q->orderByRaw("$spendSql DESC", [$tenant->id])->orderBy('last_name')->orderBy('first_name');
                break;
            case 'spend_asc':
                $q->orderByRaw("$spendSql ASC", [$tenant->id])->orderBy('last_name')->orderBy('first_name');
                break;
            case 'last_service':
                $q->orderByRaw("$lastServiceSql DESC", $lastServiceBind)->orderBy('last_name')->orderBy('first_name');
                break;
            case 'name_desc':
                $q->orderByDesc('last_name')->orderByDesc('first_name');
                break;
            case 'added_desc':
                $q->orderByDesc('created_at');
                break;
            case 'added_asc':
                $q->orderBy('created_at');
                break;
            default: // name_asc
                $q->orderBy('last_name')->orderBy('first_name');
                break;
        }

        $total   = $q->count();
        $customers = $q->offset(($page - 1) * $perPage)
                       ->limit($perPage)
                       ->get();

        $stats = [];
        if ($customers->isNotEmpty()) {
            $ids    = $customers->pluck('id')->all();
            $emails = $customers->pluck('email')->filter()->values()->all();

            $lastById = TenantAppointment::where('tenant_id', $tenant->id)
                ->whereIn('customer_id', $ids)->whereIn('status', $done)
                ->selectRaw('customer_id, MAX(appointment_date) AS d')
                ->groupBy('customer_id')->pluck('d', 'customer_id');
            $lastByEmail = empty($emails) ? collect() : TenantAppointment::where('tenant_id', $tenant->id)
                ->whereNull('customer_id')->whereIn('customer_email', $emails)->whereIn('status', $done)
                ->selectRaw('customer_email, MAX(appointment_date) AS d')
                ->groupBy('customer_email')->pluck('d', 'customer_email');

            // lifetime spend from the sale payment ledger,
            // keyed by the sale's customer_id (payments received).
            $spendByCustomer = \App\Models\Tenant\TenantSalePayment::where('tenant_sale_payments.tenant_id', $tenant->id)
                ->join('tenant_sales as ts', 'ts.id', '=', 'tenant_sale_payments.sale_id')
                ->whereIn('ts.customer_id', $ids)
                ->selectRaw('ts.customer_id as customer_id, SUM(tenant_sale_payments.amount_cents) as total_spend_cents')
                ->groupBy('ts.customer_id')
                ->pluck('total_spend_cents', 'customer_id');

            foreach ($customers as $c) {
                $a = $lastById[$c->id] ?? null;
                $b = $c->email ? ($lastByEmail[$c->email] ?? null) : null;
                $stats[$c->id] = (object) [
                    'last_service_date' => max($a, $b) ?: null,
                    'total_spend_cents' => (int) ($spendByCustomer[$c->id] ?? 0),
                ];
            }
        }

        $totalPages = max(1, ceil($total / $perPage));

        return view('tenant.customers.index', compact(
            'tagFilter',
            'customers', 'stats', 'total', 'page', 'totalPages', 'search', 'sort', 'createdAfter'
        ));
    }

    /**
     * Lightweight customer search endpoint for typeahead pickers throughout
     * the admin (class registration, future POS, etc). Returns JSON with up
     * to 12 matches across name, email, phone — narrow result set so we don't
     * ship 5000 rows over the wire.
     *
     * Empty query returns the 12 most-recent customers as a "default browse"
     * convenience for clicking through without typing.
     */
    /**
     * flip one customer's marketing consent.
     * OFF always works: someone asking to stop is never gated on a setting.
     * ON needs the onboarding window open, otherwise consent would be set
     * with nothing recorded about why.
     */
    public function toggleMarketing(Request $request, string $id)
    {
        $tenant   = tenant();
        $customer = \App\Models\Tenant\TenantCustomer::where('tenant_id', $tenant->id)->findOrFail($id);
        $on       = $request->boolean('on');
        $consent  = app(\App\Services\Tenant\ConsentService::class);

        if (! $on) {
            $consent->optOut($customer);
            return response()->json(['success' => true, 'on' => false]);
        }

        if (! $tenant->consentCleanupOpen()) {
            return response()->json([
                'success' => false,
                'message' => 'Turning consent on needs an attestation. Ask Intake to open a consent cleanup window, or use the bulk attestation flow.',
            ], 422);
        }

        $consent->cleanupOptIn($customer, auth('tenant')->user(), $request->ip());

        return response()->json(['success' => true, 'on' => true]);
    }

    /**
     * what would removing this customer actually do?
     * Answered BEFORE the confirm, because the two outcomes are different
     * enough that a generic "are you sure" would be misleading.
     */
    public function removalPreview(Request $request, string $id)
    {
        $tenant   = tenant();
        $customer = \App\Models\Tenant\TenantCustomer::where('tenant_id', $tenant->id)->findOrFail($id);

        $links = $this->customerLinkCounts($customer->id);
        $total = array_sum($links);

        return response()->json([
            'success' => true,
            'name'    => $customer->fullName(),
            'links'   => array_filter($links),
            'total'   => $total,
            'mode'    => $total === 0 ? 'delete' : 'erase',
        ]);
    }

    /**
     * delegated. The master-admin cleanup page removes
     * customers too, and two copies of these rules would eventually disagree.
     */
    private function customerLinkCounts(string $customerId): array
    {
        return app(\App\Services\Tenant\CustomerRemovalService::class)->linkCounts($customerId);
    }

    /**
     * delete outright when nothing references the
     * customer; otherwise erase the personal data and hide the row, because
     * deleting it would break sales and bookings that must stay intact.
     */
    public function remove(Request $request, string $id)
    {
        $tenant = tenant();

        if (! $tenant->customerAdminOpen()) {
            return response()->json([
                'success' => false,
                'message' => 'Customer admin mode is closed. Ask Intake to open a window.',
            ], 422);
        }

        $customer = \App\Models\Tenant\TenantCustomer::where('tenant_id', $tenant->id)->findOrFail($id);
        $by       = auth('tenant')->user();

        // same service the master-admin sweep uses.
        $result = app(\App\Services\Tenant\CustomerRemovalService::class)
            ->remove($customer, $by?->id, 'shop');

        return response()->json([
            'success' => true,
            'mode'    => $result['mode'],
            'links'   => $result['links'],
        ]);
    }

    public function search(Request $request)
    {
        $tenant = tenant();
        $q      = trim((string) $request->input('q', ''));
        $limit  = 12;

        $query = TenantCustomer::where('tenant_id', $tenant->id)->notErased();

        if ($q !== '') {
            // MARKER-NAME-SEARCH: full names too. Searching "Spokane Public" has
            // to find the business, and its contacts are searchable too.
            \App\Support\CustomerMatch::apply($query, $q, ['email', 'phone', 'business_name'],
                fn ($qb, $like) => $qb->orWhereExists(function ($sub) use ($like) {
                    $sub->selectRaw('1')
                        ->from('tenant_customer_contacts as tcc')
                        ->whereColumn('tcc.customer_id', 'tenant_customers.id')
                        ->where(function ($w) use ($like) {
                            $w->where('tcc.name', 'like', $like)
                              ->orWhere('tcc.email', 'like', $like)
                              ->orWhere('tcc.phone', 'like', $like);
                        });
                }));
            // Name match wins over partial — order by best match heuristically
            $query->orderByRaw("
                CASE
                    WHEN business_name LIKE ? THEN 0
                    WHEN first_name LIKE ? OR last_name LIKE ? THEN 0
                    WHEN email LIKE ? THEN 1
                    ELSE 2
                END
            ", ["{$q}%", "{$q}%", "{$q}%", "{$q}%"]);
        } else {
            $query->orderByDesc('created_at');
        }

        $rows = $query->limit($limit)
            ->get([
                'id', 'first_name', 'last_name', 'email', 'phone',
                'customer_type', 'business_name', 'tax_exempt',
                'tax_exempt_certificate', 'po_required', 'payment_terms',
            ])
            ->map(fn($c) => [
                'id'         => $c->id,
                'first_name' => $c->first_name,
                'last_name'  => $c->last_name,
                'email'      => $c->email,
                'phone'      => $c->phone,
                // the register renders `name`/`label`, so
                // a business must present as its business name here or it will
                // show a person's name on the ticket.
                'name'       => $c->fullName(),
                'label'      => $c->fullName(),
                'is_business'=> $c->isBusiness(),
                'tax_exempt' => (bool) $c->tax_exempt,
                'tax_exempt_certificate' => $c->tax_exempt_certificate,
                'po_required'=> (bool) $c->po_required,
                'terms_label'=> $c->termsLabel(),
            ]);

        return response()->json(['customers' => $rows]);
    }

    public function show(Request $request, string $id)
    {
        if ($request->expectsJson() || $request->ajax()) {
            return $this->jsonDetail(tenant(), $id);
        }

        $tenant = tenant();
        $customer = TenantCustomer::where('tenant_id', $tenant->id)
            ->where('id', $id)
            ->firstOrFail();

        $appointments = \App\Models\Tenant\TenantAppointment::where('tenant_id', $tenant->id)
            ->where('customer_id', $customer->id)
            ->orderByDesc('appointment_date')
            ->with('items')
            ->get();

        // Note: $customer->notes is a fillable string column on TenantCustomer.
        // The relationship is on notes() — call explicitly to get the collection.
        $notes       = $customer->notes()->orderByDesc('created_at')->get();
        // lifetime spend from the sale payment ledger
        // (payments received, attributed via the sale's customer), not appt totals.
        $totalSpend  = (int) \App\Models\Tenant\TenantSalePayment::where('tenant_sale_payments.tenant_id', $tenant->id)
            ->join('tenant_sales as ts', 'ts.id', '=', 'tenant_sale_payments.sale_id')
            ->where('ts.customer_id', $customer->id)
            ->sum('tenant_sale_payments.amount_cents');
        $lastService = $appointments->whereIn('status', \App\Support\AppointmentStatus::doneStatuses())->max('appointment_date');
        $updateUrl   = route('tenant.customers.update', $customer->id);

        // Unified activity timeline. Service merges appointments, sales,
        // class registrations, and pack/membership grants into a single
        // chronological feed grouped by month.
        // MARKER-POS-SALES-HISTORY: spend in the shop's Connected POS, shown on its own line
        $posSpend        = \App\Services\Tenant\CustomerTimelineService::posSpendCents($tenant->id, $customer->id);
        $timelineService = app(\App\Services\Tenant\CustomerTimelineService::class);
        $timelineEvents  = $timelineService->buildForCustomer($tenant->id, $customer->id);
        $timelineMonths  = $timelineService->groupByMonth($timelineEvents);
        $timelineCount   = $timelineEvents->count();

        // Memberships & packs — only loaded when the tenant has classes enabled.
        // Saves a query for non-class tenants and prevents UI clutter.
        $customerMemberships = collect();
        $customerPacks       = collect();
        $membershipProducts  = collect();
        $packProducts        = collect();
        if ($tenant->classes_active) {
            $customerMemberships = \App\Models\Tenant\TenantCustomerMembership::where('tenant_id', $tenant->id)
                ->where('customer_id', $customer->id)
                ->with('product:id,name,type,monthly_limit,price_cents')
                ->orderByDesc('created_at')
                ->get();
            $customerPacks = \App\Models\Tenant\TenantCustomerPack::where('tenant_id', $tenant->id)
                ->where('customer_id', $customer->id)
                ->with('product:id,name,credit_count,expiry_days,price_cents')
                ->orderByDesc('created_at')
                ->get();
            $membershipProducts = \App\Models\Tenant\TenantClassMembershipProduct::where('tenant_id', $tenant->id)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'type', 'monthly_limit', 'price_cents']);
            $packProducts = \App\Models\Tenant\TenantClassPackProduct::where('tenant_id', $tenant->id)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'credit_count', 'expiry_days', 'price_cents']);
        }

        // load customer assets when multi_asset is on
        $customerActiveAssets   = collect();
        $customerArchivedAssets = collect();
        if ($tenant->multi_asset_enabled) {
            $allAssets = \App\Models\Tenant\TenantCustomerAsset::where('tenant_id', $tenant->id)
                ->where('customer_id', $customer->id)
                ->orderBy('created_at')
                ->get();
            $customerActiveAssets   = $allAssets->whereNull('archived_at')->values();
            $customerArchivedAssets = $allAssets->whereNotNull('archived_at')->values();
        }

        // Special orders for this customer (added by patch 88, Stage 5)
        $specialOrdersOpen = \App\Models\Tenant\TenantSpecialOrder::where('tenant_id', $tenant->id)
            ->where('customer_id', $id)
            ->whereIn('status', \App\Models\Tenant\TenantSpecialOrder::STATUSES_OPEN)
            ->with(['vendor', 'item', 'appointment'])
            ->orderBy('expected_arrival_date')
            ->get();
        $specialOrdersClosed = \App\Models\Tenant\TenantSpecialOrder::where('tenant_id', $tenant->id)
            ->where('customer_id', $id)
            ->whereIn('status', \App\Models\Tenant\TenantSpecialOrder::STATUSES_CLOSED)
            ->where('updated_at', '>=', now()->subDays(90))
            ->with(['vendor', 'item'])
            ->orderByDesc('updated_at')
            ->limit(10)
            ->get();
        $soVendors = \App\Models\Tenant\TenantVendor::where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        // the panel reads contacts and the primary;
        // load them once rather than per row.
        if ($customer->isBusiness()) {
            $customer->load('contacts', 'primaryContact');
        }

        // this customer's tags, and every tag the shop
        // has, for the picker.
        $customerTags = $customer->tags()->orderBy('name')->get();
        $allTags = \App\Models\Tenant\TenantCustomerTag::where('tenant_id', $tenant->id)
            ->orderBy('name')->get();

        return view('tenant.customers.show', compact(
            'customerTags', 'allTags',
            'customer', 'appointments', 'notes',
            'totalSpend', 'posSpend', 'lastService', 'updateUrl',
            'customerMemberships', 'customerPacks',
            'membershipProducts', 'packProducts',
            'timelineMonths', 'timelineCount', 'specialOrdersOpen', 'specialOrdersClosed', 'soVendors',
            'customerActiveAssets', 'customerArchivedAssets'));
    }

    /**
     * add a tag to one customer. Existing tag by id, or
     * a new one by name; matching is case-insensitive so "Newsletter" never
     * becomes a second "newsletter".
     */
    public function addTag(Request $request, string $id)
    {
        $tenant   = tenant();
        $customer = TenantCustomer::where('tenant_id', $tenant->id)->findOrFail($id);

        $v = $request->validate([
            'tag_id'   => ['nullable', 'uuid'],
            'tag_name' => ['nullable', 'string', 'max:60'],
        ]);

        $tag = null;
        if (! empty($v['tag_id'])) {
            $tag = \App\Models\Tenant\TenantCustomerTag::where('tenant_id', $tenant->id)
                ->where('id', $v['tag_id'])->first();
        } elseif (trim((string) ($v['tag_name'] ?? '')) !== '') {
            $tag = \App\Models\Tenant\TenantCustomerTag::findOrCreateFor(
                $tenant->id, trim($v['tag_name']), auth('tenant')->id()
            );
        }

        if (! $tag) {
            return back()->with('error', 'Pick a tag or type a new one.');
        }

        \Illuminate\Support\Facades\DB::table('tenant_customer_tag_pivot')->insertOrIgnore([
            'id'          => (string) \Illuminate\Support\Str::uuid(),
            'tenant_id'   => $tenant->id,
            'tag_id'      => $tag->id,
            'customer_id' => $customer->id,
            'created_at'  => now(),
        ]);

        debug_log()->audit('customer.tag_added', 'Tagged ' . $customer->fullName() . ' ' . $tag->name, [
            'customer_id' => $customer->id, 'tag_id' => $tag->id,
        ]);

        return back()->with('success', 'Tagged ' . $tag->name . '.');
    }

    /** take a tag off one customer. */
    public function removeTag(Request $request, string $id, string $tagId)
    {
        $tenant   = tenant();
        $customer = TenantCustomer::where('tenant_id', $tenant->id)->findOrFail($id);

        \Illuminate\Support\Facades\DB::table('tenant_customer_tag_pivot')
            ->where('tenant_id', $tenant->id)
            ->where('customer_id', $customer->id)
            ->where('tag_id', $tagId)->delete();

        debug_log()->audit('customer.tag_removed', 'Untagged ' . $customer->fullName(), [
            'customer_id' => $customer->id, 'tag_id' => $tagId,
        ]);

        return back()->with('success', 'Tag removed.');
    }

    public function store(Request $request)
    {
        $tenant = tenant();

        if ($request->has('update')) {
            return $this->handleUpdate($tenant, $request->input('update'), $request);
        }

        $data   = $this->validated($request);
        $data['tenant_id'] = $tenant->id;

        $existing = TenantCustomer::where('tenant_id', $tenant->id)
            ->where('email', $data['email'])
            ->first();

        if ($existing) {
            $existing->update($data);
            $customer = $existing;
        } else {
            $customer = TenantCustomer::create($data);
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'id' => $customer->id]);
        }

        return redirect()->route('tenant.customers.index')
            ->with('success', 'Customer saved.');
    }

    public function update(Request $request, string $id)
    {
        return $this->handleUpdate(tenant(), $id, $request);
    }

    private function jsonDetail($tenant, string $id)
    {
        $customer = TenantCustomer::where('tenant_id', $tenant->id)->where('id', $id)->firstOrFail();

        $notes = TenantCustomerNote::where('customer_id', $customer->id)->orderByDesc('created_at')->get();

        $appointments = TenantAppointment::where('tenant_id', $tenant->id)
            ->where('customer_id', $customer->id) // stable id, not the mutable email snapshot
            ->orderByDesc('appointment_date')->orderByDesc('created_at')->get();

        // lifetime spend from the sale payment ledger.
        $totalSpend = (int) \App\Models\Tenant\TenantSalePayment::where('tenant_sale_payments.tenant_id', $tenant->id)
            ->join('tenant_sales as ts', 'ts.id', '=', 'tenant_sale_payments.sale_id')
            ->where('ts.customer_id', $customer->id)
            ->sum('tenant_sale_payments.amount_cents');
        $lastService = $appointments->whereIn('status', \App\Support\AppointmentStatus::doneStatuses())->max('appointment_date');
        $totalAppts = $appointments->count();

        return response()->json([
            'ok' => true,
            'customer' => [
                'id' => $customer->id, 'first_name' => $customer->first_name, 'last_name' => $customer->last_name,
                'name' => $customer->fullName(), 'email' => $customer->email,
                'phone' => $customer->phone, 'address_line1' => $customer->address_line1,
                'city' => $customer->city, 'state' => $customer->state, 'postcode' => $customer->postcode,
                'country' => $customer->country, 'created_at' => tlocal($customer->created_at, 'M j, Y'),
                'total_spend' => format_money($totalSpend),
                'last_service' => $lastService ? \Carbon\Carbon::parse($lastService)->format('M j, Y') : null,
                'total_appts' => $totalAppts,
            ],
            'appointments' => $appointments->take(10)->map(fn($a) => [
                'id' => $a->id, 'ito' => $a->ra_number, 'date' => $a->appointment_date->format('M j, Y'),
                'status' => ucwords(str_replace('_', ' ', $a->status)), 'status_key' => $a->status,
                'payment' => ucfirst($a->payment_status), 'payment_key' => $a->payment_status,
                'total' => format_money($a->total_cents),
            ]),
            'notes' => $notes->map(fn($n) => [
                'id' => $n->id, 'note' => $n->note, 'author' => $n->user?->name ?? 'Staff',
                'created_at' => tlocal($n->created_at, 'M j, g:i a'),
            ]),
        ]);
    }

    private function handleUpdate($tenant, string $id, Request $request)
    {
        $customer = TenantCustomer::where('tenant_id', $tenant->id)->where('id', $id)->firstOrFail();
        $op = $request->input('op');

        if ($op === 'update_info') {
            // capture the pre-edit email; it's the legacy join
            // key for appointment snapshots created before id-linking.
            $oldEmail = $customer->email;
            $data = $this->validated($request, $customer->email);
            $customer->update($data);

            // Propagate the corrected identity onto this customer's appointment
            // snapshots so every snapshot-reading surface (calendar tiles, tags,
            // the drawer fallback) shows current data. Matched by the stable
            // customer_id, plus the old email to catch any pre-id-link rows.
            TenantAppointment::where('tenant_id', $tenant->id)
                ->where(function ($q) use ($customer, $oldEmail) {
                    $q->where('customer_id', $customer->id)
                      ->orWhere('customer_email', $oldEmail);
                })
                ->update([
                    'customer_first_name' => $customer->first_name,
                    'customer_last_name'  => $customer->last_name,
                    'customer_email'      => $customer->email,
                    'customer_phone'      => $customer->phone,
                ]);

            return response()->json(['ok' => true]);
        }
        if ($op === 'toggle_vip') {
            // Toggle is_vip flag. Returns the new state so the UI can render
            // the updated star + badge without a full page reload.
            $customer->is_vip = !$customer->is_vip;
            $customer->save();
            return response()->json(['ok' => true, 'is_vip' => $customer->is_vip]);
        }
        if ($op === 'add_note') {
            $note = mb_substr(trim($request->input('note', '')), 0, 200);
            if (!$note) return response()->json(['ok' => false, 'message' => 'Note is required.'], 422);
            $n = TenantCustomerNote::create(['tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'user_id' => Auth::guard('tenant')->id(), 'note' => $note, 'created_at' => now()]);
            $user = Auth::guard('tenant')->user();
            return response()->json(['ok' => true, 'id' => $n->id, 'note' => $n->note, 'author' => $user->name, 'created_at' => tlocal($n->created_at, 'M j, g:i a')]);
        }
        if ($op === 'delete_note') {
            TenantCustomerNote::where('customer_id', $customer->id)->where('id', $request->input('note_id'))->delete();
            return response()->json(['ok' => true]);
        }
        return response()->json(['ok' => false, 'message' => 'Unknown operation.'], 422);
    }

    /**
     * people at a business customer. Kept on this
     * controller rather than a new one: they are part of the customer record,
     * and every action already runs through this controller's tenant scoping.
     */
    public function storeContact(Request $request, string $customerId)
    {
        $tenant   = tenant();
        $customer = TenantCustomer::where('tenant_id', $tenant->id)->where('id', $customerId)->firstOrFail();

        $data = $request->validate([
            'name'       => ['required', 'string', 'max:120'],
            'role'       => ['nullable', 'string', 'max:64'],
            'email'      => ['nullable', 'email', 'max:191'],
            'phone'      => ['nullable', 'string', 'max:32'],
            'is_primary' => ['nullable'],
        ]);

        $contact = \App\Models\Tenant\TenantCustomerContact::create([
            'tenant_id'   => $tenant->id,
            'customer_id' => $customer->id,
            'name'        => $data['name'],
            'role'        => $data['role'] ?? null,
            'email'       => $data['email'] ?? null,
            'phone'       => \App\Support\PhoneNumber::normalize($data['phone'] ?? null),
            'is_primary'  => false,
        ]);

        // The first contact is primary by definition — otherwise a business
        // would have contacts but no one the app could actually reach.
        $isFirst = $customer->contacts()->count() === 1;
        if ($isFirst || $request->boolean('is_primary')) {
            $contact->makePrimary();
        }

        return back()->with('flash', ['type' => 'success', 'message' => 'Contact added.']);
    }

    public function updateContact(Request $request, string $customerId, string $contactId)
    {
        $tenant = tenant();
        TenantCustomer::where('tenant_id', $tenant->id)->where('id', $customerId)->firstOrFail();

        $contact = \App\Models\Tenant\TenantCustomerContact::where('tenant_id', $tenant->id)
            ->where('customer_id', $customerId)
            ->where('id', $contactId)
            ->firstOrFail();

        if ($request->input('op') === 'make_primary') {
            $contact->makePrimary();
            return back()->with('flash', ['type' => 'success', 'message' => 'Primary contact updated.']);
        }

        $data = $request->validate([
            'name'  => ['required', 'string', 'max:120'],
            'role'  => ['nullable', 'string', 'max:64'],
            'email' => ['nullable', 'email', 'max:191'],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);

        $contact->update([
            'name'  => $data['name'],
            'role'  => $data['role'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => \App\Support\PhoneNumber::normalize($data['phone'] ?? null),
        ]);

        return back()->with('flash', ['type' => 'success', 'message' => 'Contact updated.']);
    }

    public function destroyContact(Request $request, string $customerId, string $contactId)
    {
        $tenant = tenant();
        $customer = TenantCustomer::where('tenant_id', $tenant->id)->where('id', $customerId)->firstOrFail();

        $contact = \App\Models\Tenant\TenantCustomerContact::where('tenant_id', $tenant->id)
            ->where('customer_id', $customerId)
            ->where('id', $contactId)
            ->firstOrFail();

        $wasPrimary = (bool) $contact->is_primary;
        $contact->delete();

        // never leave a business with contacts but no
        // primary: promote the next one rather than silently losing the
        // address the app uses.
        if ($wasPrimary) {
            $next = $customer->contacts()->first();
            if ($next) {
                $next->makePrimary();
            }
        }

        return back()->with('flash', ['type' => 'success', 'message' => 'Contact removed.']);
    }

    private function validated(Request $request, ?string $existingEmail = null): array
    {
        $emailRules = $existingEmail ? ['nullable','email','max:191'] : ['required','email','max:191'];

        // a business is identified by its business name,
        // so the person's name stops being required there (the contact people
        // live in tenant_customer_contacts). Individuals are unchanged.
        $isBusiness = $request->input('customer_type') === \App\Models\Tenant\TenantCustomer::TYPE_BUSINESS;
        $nameRule   = $isBusiness ? ['nullable', 'string', 'max:100'] : ['required', 'string', 'max:100'];

        $request->validate([
            'customer_type'          => ['nullable', 'in:individual,business'],
            'business_name'          => [$isBusiness ? 'required' : 'nullable', 'string', 'max:191'],
            'tax_exempt_certificate' => ['nullable', 'string', 'max:64'],
            'payment_terms'          => ['nullable', 'in:' . implode(',', \App\Models\Tenant\TenantCustomer::PAYMENT_TERMS)],
            'first_name' => $nameRule, 'last_name' => $nameRule,
            'email' => $emailRules, 'phone' => ['nullable', 'string', 'max:32'],
            'address_line1' => ['nullable', 'string', 'max:191'], 'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:64'], 'postcode' => ['nullable', 'string', 'max:20'],
            'country' => ['nullable', 'string', 'max:2'],
        ]);
        $payload = array_filter([
            'first_name' => $request->input('first_name'), 'last_name' => $request->input('last_name'),
            'email' => $request->input('email') ?? $existingEmail, 'phone' => \App\Support\PhoneNumber::normalize($request->input('phone')),
            'address_line1' => $request->input('address_line1'), 'city' => $request->input('city'),
            'state' => $request->input('state'), 'postcode' => $request->input('postcode'),
            'country' => strtoupper($request->input('country', 'US')),
        ], fn($v) => $v !== null && $v !== '');

        // only touch the business fields when the form
        // actually submitted a customer_type. Several edit forms post a subset
        // of fields; without this guard, saving a phone number from one of
        // them would flip a business back to individual and wipe its tax
        // exemption. Absent means "leave as-is", not "individual".
        if (! $request->has('customer_type')) {
            return $payload;
        }

        // Added AFTER the array_filter above: it strips empty values, which
        // would silently discard a false boolean and make "not tax exempt"
        // unsavable once it had ever been true.
        $payload['customer_type'] = $isBusiness
            ? \App\Models\Tenant\TenantCustomer::TYPE_BUSINESS
            : \App\Models\Tenant\TenantCustomer::TYPE_INDIVIDUAL;
        $payload['business_name'] = $isBusiness ? $request->input('business_name') : null;

        if ($isBusiness) {
            $payload['tax_exempt']             = $request->boolean('tax_exempt');
            $payload['tax_exempt_certificate'] = $request->boolean('tax_exempt')
                ? $request->input('tax_exempt_certificate')
                : null;
            $payload['po_required']            = $request->boolean('po_required');
            $payload['payment_terms']          = $request->input('payment_terms') ?: null;
        } else {
            // Switching a record back to individual clears the business-only
            // fields rather than leaving stale exemptions applying to sales.
            $payload['tax_exempt']             = false;
            $payload['tax_exempt_certificate'] = null;
            $payload['po_required']            = false;
            $payload['payment_terms']          = null;
        }

        return $payload;
    }

    /**
     * email the customer a link to set (or reset) their
     * portal password. Staff never see or choose the password; this issues the
     * same token the customer-facing reset flow already validates.
     */
    public function sendAccountLink(Request $request, string $id)
    {
        abort_unless(auth('tenant')->user()?->can('customers.account_manage'), 403);

        $tenant   = tenant();
        $customer = TenantCustomer::where('tenant_id', $tenant->id)
            ->where('id', $id)->firstOrFail();

        if (blank($customer->email)) {
            return back()->with('error', 'This customer has no email address on file.');
        }

        $isInvite = $customer->password === null;

        $token = \Illuminate\Support\Str::random(64);
        $customer->update([
            'password_reset_token'   => \Illuminate\Support\Facades\Hash::make($token),
            'password_reset_sent_at' => now(),
        ]);

        $ledger = \App\Services\EmailLedger::begin(
            $tenant->id, 'other', $customer->email,
            $isInvite ? 'customer_account_invite' : 'customer_password_reset'
        );
        try {
            \Illuminate\Support\Facades\Mail::to($customer->email)->send(
                $isInvite
                    ? new \App\Mail\CustomerAccountInvite($customer, $token, $tenant)
                    : new \App\Mail\CustomerPasswordReset($customer, $token, $tenant)
            );
            \App\Services\EmailLedger::markSent($ledger);
        } catch (\Throwable $e) {
            \App\Services\EmailLedger::void($ledger);
            \Illuminate\Support\Facades\Log::warning('customer account link send failed', [
                'customer_id' => $customer->id, 'error' => $e->getMessage(),
            ]);
            return back()->with('error', 'The email could not be sent — check your email settings and try again.');
        }

        return back()->with('success', $isInvite
            ? 'Account invite sent to ' . $customer->email . '.'
            : 'Password reset link sent to ' . $customer->email . '.');
    }
}
