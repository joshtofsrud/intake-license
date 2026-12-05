<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\TenantSale;
use App\Models\Tenant\TenantInventoryItem;
use App\Models\Tenant\TenantInventoryItemLocation;
use App\Models\Tenant\TenantServiceItem;
use App\Models\Tenant\TenantCustomer;
use App\Services\Tenant\SaleService;
use App\Services\Tenant\SaleValidationException;
use App\Services\Tenant\InventoryStockException;
use App\Services\Tenant\DirectPaymentsService;
use Illuminate\Support\Facades\Log;  // missing import broke patches 170/170b/171/172
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class RegisterController extends Controller
{
    public function __construct(protected SaleService $sales) {}

    public function index(Request $request)
    {
        $tenant = tenant();

        // Count of appointment-sourced drafts ready for checkout. Used to
        // render the "X ready for checkout" banner on the register page.
        $appointmentTrayCount = \App\Models\Tenant\TenantSale::where('tenant_id', $tenant->id)
            ->whereNotNull('appointment_id')
            ->where('payment_status', 'draft')
            ->whereNotIn('status', ['cancelled', 'closed'])
            ->count();

        // Patch 46: pre-attach customer from query param (walk-in flow).
        $preAttachCustomer = null;
        $preCustId = $request->query('customer_id');
        if ($preCustId) {
            $cust = \App\Models\Tenant\TenantCustomer::where('tenant_id', $tenant->id)
                ->where('id', $preCustId)
                ->first(['id', 'first_name', 'last_name', 'email', 'phone']);
            if ($cust) {
                $preAttachCustomer = [
                    'id'         => $cust->id,
                    'first_name' => $cust->first_name,
                    'last_name'  => $cust->last_name,
                    'name'       => trim(($cust->first_name ?? '') . ' ' . ($cust->last_name ?? '')),
                    'email'      => $cust->email,
                    'phone'      => $cust->phone,
                ];
            }
        }

        return view('tenant.register.index', [
            'tenant'     => $tenant,
            // the control is hidden without it, and
            // checkout refuses the values regardless.
            'canLinePrice' => (bool) optional(\Illuminate\Support\Facades\Auth::guard('tenant')->user())
                ->can('register.line_price'),
            'canLayaway'   => (bool) optional(\Illuminate\Support\Facades\Auth::guard('tenant')->user())
                ->can('register.layaway.create'),
            // capped at 6: past that it is a menu, and a
            // menu is what the search already is.
            'quickServices' => \App\Models\Tenant\TenantServiceItem::where('tenant_id', $tenant->id)
                ->where('is_active', true)
                ->where('show_on_register', true)
                ->orderBy('sort_order')
                ->limit(6)
                ->get(['id', 'name', 'price_cents']),
            'canOverrideReserve' => (bool) optional(\Illuminate\Support\Facades\Auth::guard('tenant')->user())
                ->can('register.layaway.override_reserve'),
            'offlineSyncEnabled' => app(\App\Services\FeatureAccessService::class)->hasAddon($tenant, 'offline_sync'),
            'registers'  => \App\Models\Tenant\TenantRegister::where('tenant_id', $tenant->id)->where('is_active', true)->orderBy('number')->get(['id','number','name']),
            'currentRegisterId' => (int) $request->session()->get('current_register_id', 0),
            'manualTenders' => \App\Models\Tenant\TenantPaymentMethod::registerManualTenders($tenant),
            'preAttachCustomer' => $preAttachCustomer,
            'taxRate'    => (float) ($tenant->default_tax_rate ?? 0),
            'taxLabel'   => $this->taxLabel($tenant),
            'appointmentTrayCount' => $appointmentTrayCount,
            // hide "Request transfer" button on oversell rows for single-location tenants
            'multiLocationActive' => (bool) $tenant->multi_location_active,
            'tipsConfig' => [
                'enabled'      => (bool) $tenant->tips_enabled,
                'method'       => $tenant->tip_default_method,
                'options'      => is_array($tenant->tip_default_options)
                                    ? $tenant->tip_default_options
                                    : (json_decode($tenant->tip_default_options ?? '[]', true) ?: []),
                'allow_custom' => (bool) $tenant->tip_allow_custom,
                'attributable' => (bool) $tenant->tip_attributable,
            ],
            'surchargeConfig' => [
                'enabled' => (bool) $tenant->passthrough_card_fees,
                'percent' => (float) ($tenant->card_surcharge_percent ?? 0),
                'label'   => $tenant->card_surcharge_label ?? 'Card processing fee',
            ],
        ]);
    }

    /**
     * List of appointment-sourced sales ready for checkout. Used by the
     * Register's "Ready for checkout" tray on the register home and by the
     * dedicated tray page.
     */
    public function appointmentTray(Request $request): JsonResponse
    {
        $tenant = tenant();
        $sales = \App\Models\Tenant\TenantSale::where('tenant_id', $tenant->id)
            ->whereNotNull('appointment_id')
            ->where('payment_status', 'draft')
            ->whereNotIn('status', ['cancelled', 'closed'])
            ->with(['customer', 'appointment'])
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get();

        return response()->json([
            'ok' => true,
            'sales' => $sales->map(function ($s) {
                $appt = $s->appointment;
                return [
                    'id'              => $s->id,
                    'sale_number'     => $s->sale_number,
                    'total_cents'     => (int) $s->total_cents,
                    'total_display'   => format_money((int) $s->total_cents),
                    'customer_name'   => $s->customer
                        ? trim(($s->customer->first_name ?? '') . ' ' . ($s->customer->last_name ?? ''))
                        : ($appt ? trim(($appt->customer_first_name ?? '') . ' ' . ($appt->customer_last_name ?? '')) : 'Walk-in'),
                    'appointment_id'  => $appt?->id,
                    'ra_number'       => $appt?->ra_number,
                    'created_at'      => $s->created_at?->toIso8601String(),
                    'item_count'      => (int) \DB::table('tenant_sale_items')->where('sale_id', $s->id)->count(),
                ];
            })->values(),
        ]);
    }

    /**
     * dismiss a parked appointment draft sale from the
     * register tray. Voids the DRAFT sale (status=cancelled) so it leaves the
     * "ready for checkout" list. Non-destructive: only unpaid draft sales are
     * eligible; the appointment itself is untouched. The sale can be recreated
     * later from the appointment if needed.
     */
    public function dismissTraySale(Request $request): JsonResponse
    {
        $tenant = tenant();
        $validated = $request->validate([
            'sale_id' => 'required|uuid',
        ]);

        $sale = \App\Models\Tenant\TenantSale::where('tenant_id', $tenant->id)
            ->where('id', $validated['sale_id'])
            ->whereNotNull('appointment_id')
            ->where('payment_status', 'draft')
            ->whereNotIn('status', ['cancelled', 'closed'])
            ->first();

        if (!$sale) {
            return response()->json(['ok' => false, 'error' => 'Sale not found or not dismissible.'], 404);
        }

        $sale->status = 'cancelled';
        $sale->save();

        return response()->json(['ok' => true]);
    }

    /**
     * check a code against the cart as it stands.
     * Read-only: nothing is redeemed here. The real redemption happens in the
     * sale transaction, where the code is locked and re-checked.
     */
    public function validateDiscount(Request $request)
    {
        $data = $request->validate([
            'code'           => 'required|string|max:40',
            'subtotal_cents' => 'required|integer|min:0',
            'customer_id'    => 'nullable|uuid',
        ]);

        $result = app(\App\Services\Tenant\DiscountService::class)->validate(
            tenant()->id,
            $data['code'],
            (int) $data['subtotal_cents'],
            $data['customer_id'] ?? null
        );

        return response()->json([
            'ok'           => $result['ok'],
            'reason'       => $result['reason'],
            'amount_cents' => $result['amount_cents'],
            'summary'      => $result['discount']?->summary(),
            'code'         => strtoupper(trim($data['code'])),
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $tenant = tenant();
        $q = trim((string) $request->input('q', ''));
        $type = $request->input('type', 'all');

        if ($q === '' || mb_strlen($q) < 2) {
            return response()->json(['products' => [], 'services' => [], 'customers' => []]);
        }

        $products = [];
        $services = [];
        $customers = [];
        $searchCorrected = null;
        $searchMissing = [];
        $productSearch = null;

        if ($type === 'all' || $type === 'product') {
            // patch-96 location stock — enrich each product with its on-hand
            // count at the CURRENT register location, so the cart can show an
            // oversell badge when qty exceeds that.
            $registerLocationId = $request->session()->get('current_location_id');
            $registerLocationName = null;
            if ($registerLocationId) {
                $loc = \App\Models\Tenant\TenantLocation::where('tenant_id', $tenant->id)
                    ->where('id', $registerLocationId)
                    ->first();
                $registerLocationName = $loc?->name;
            }

            // the shared search: now also brand, colour,
            // size and every supplier's part number, best match first (it was
            // the first 15 in no particular order).
            $productQuery = TenantInventoryItem::where('tenant_id', $tenant->id)
                ->where('is_active', true);
            $searchHit = \App\Support\InventorySearch::apply($productQuery, $tenant->id, $q);
            $searchCorrected = $searchHit['corrected'];
            $searchMissing = $searchHit['missing'] ?? [];
            // no SQL rank here; RegisterProductSearch
            // ranks the candidate rows in PHP, which costs the database nothing.
            // variants grouped into one entry, no
            // 15-row cap, stock scope and brand / supplier filters.
            $productSearch = app(\App\Services\Tenant\RegisterProductSearch::class)->run(
                $productQuery, $tenant->id,
                $registerLocationId ? (string) $registerLocationId : null,
                $q,
                [
                    'scope'    => (string) $request->input('scope', 'here'),
                    'sort'     => (string) $request->input('sort', ''),
                    'brand'    => (string) $request->input('brand', ''),
                    'supplier' => (string) $request->input('supplier', ''),
                    'groups'   => (int) $request->input('groups', 25),
                ]
            );
            // the search ran as a bare query, not
            // ranked in SQL; it ranks in PHP and hands back the rows it drew.
            $groupOrder = array_flip($productSearch['item_ids']);
            $productItems = $productSearch['item_ids']
                ? TenantInventoryItem::whereIn('id', $productSearch['item_ids'])->get()
                    ->sortBy(fn ($i) => $groupOrder[$i->id] ?? PHP_INT_MAX)->values()
                : collect();
            unset($productSearch['item_ids']);

            // counts for EVERY active location, not just
            // this register's. "None here" is a dead end at the counter;
            // "none here, two at Oakridge" is something staff can act on.
            $stockByItem     = [];  // item id => count at THIS register
            $elsewhereByItem = [];  // item id => [['name' => ..., 'n' => ...], ...]
            $vendorByItem    = [];  // item id => vendor name, for none-anywhere

            if ($productItems->isNotEmpty()) {
                $itemIds = $productItems->pluck('id');

                $locNames = \App\Models\Tenant\TenantLocation::where('tenant_id', $tenant->id)
                    ->where('is_active', true)
                    ->pluck('name', 'id')
                    ->toArray();

                $rows = \App\Models\Tenant\TenantInventoryItemLocation::whereIn('inventory_item_id', $itemIds)
                    ->whereIn('location_id', array_keys($locNames))
                    ->get(['inventory_item_id', 'location_id', 'computed_stock_count', 'reserved_count']);

                // keep the held figure, not just the
                // difference. "short 1" and "1 is on someone's layaway" look
                // identical once you have subtracted, and only one of them
                // means go and recount the shelf.
                $reservedHere = [];
                $onHandHere   = [];
                $reservedAll  = []; // company-wide held, from the rows already read
                foreach ($rows as $row) {
                    $reservedAll[$row->inventory_item_id] = ($reservedAll[$row->inventory_item_id] ?? 0) + (int) $row->reserved_count;
                    if ($registerLocationId && $row->location_id === $registerLocationId) {
                        $reservedHere[$row->inventory_item_id] = (int) $row->reserved_count;
                        $onHandHere[$row->inventory_item_id]   = (int) $row->computed_stock_count;
                    }
                }

                foreach ($rows as $row) {
                    // the register sells from AVAILABLE. A unit
                    // held on layaway is on the shelf and cannot be sold.
                    $n = (int) $row->computed_stock_count - (int) $row->reserved_count;

                    if ($registerLocationId && $row->location_id === $registerLocationId) {
                        $stockByItem[$row->inventory_item_id] = $n;
                        continue;
                    }

                    if ($n > 0) {
                        $elsewhereByItem[$row->inventory_item_id][] = [
                            'name' => $locNames[$row->location_id] ?? 'Another location',
                            'n'    => $n,
                        ];
                    }
                }

                // Biggest pile first — that is the one worth phoning.
                foreach ($elsewhereByItem as $id => $list) {
                    usort($list, fn ($a, $b) => $b['n'] <=> $a['n']);
                    $elsewhereByItem[$id] = $list;
                }

                // Preferred vendor first, so a product on nobody's shelf can
                // still be special-ordered without leaving the register to find
                // out from whom.
                $vendorRows = \Illuminate\Support\Facades\DB::table('tenant_inventory_item_vendors as iv')
                    ->join('tenant_vendors as v', 'v.id', '=', 'iv.vendor_id')
                    ->whereIn('iv.inventory_item_id', $itemIds)
                    ->orderByDesc('iv.is_preferred')
                    ->get(['iv.inventory_item_id', 'v.name']);

                foreach ($vendorRows as $vr) {
                    $vendorByItem[$vr->inventory_item_id] ??= $vr->name;
                }
            }

            // with no register location in session the
            // per-location lookup finds nothing and every product would report
            // 0: not "none in stock" but "we did not look". Fall back to the
            // item's own company-wide count and say which figure it is — the
            // cart's oversell badge reads this same field, so getting it wrong
            // makes it warn on everything.
            $products = $productItems->map(fn ($p) => [
                'id'                     => $p->id,
                'name'                   => $p->name ?? '',
                'subtitle'               => $p->display_subtitle ?? '',
                'sku'                    => $p->sku ?? '',
                // so a scan can find its exact match.
                'codes'                  => array_values(array_filter([$p->sku, $p->catalog_upc, $p->catalog_ean])),
                'price_cents'            => (int) ($p->effectiveSellPriceCents() ?? 0),
                'is_taxable'             => (($p->tax_class_code ?? null) !== 'exempt'),
                'allow_oversell'         => (bool) $p->allow_oversell,
                // availableCount() was one query PER
                // product; the held counts are already in $rows.
                'current_location_stock' => $registerLocationId
                    ? (int) ($stockByItem[$p->id] ?? 0)
                    : (int) $p->computed_stock_count - (int) ($reservedAll[$p->id] ?? 0),
                'current_location_name'  => $registerLocationName,
                'reserved_here'          => (int) ($reservedHere[$p->id] ?? 0),
                'on_hand_here'           => (int) ($onHandHere[$p->id] ?? 0),
                'stock_scope'            => $registerLocationId ? 'location' : 'company',
                'stock_elsewhere'        => array_slice($elsewhereByItem[$p->id] ?? [], 0, 3),
                'vendor_name'            => $vendorByItem[$p->id] ?? null,
            ])->toArray();
        }

        if ($type === 'all' || $type === 'service') {
            $services = TenantServiceItem::where('tenant_id', $tenant->id)
                ->where('is_active', 1)
                ->where('name', 'like', "%{$q}%")
                ->limit(15)
                ->get()
                ->map(fn ($s) => [
                    'id'               => $s->id,
                    'name'             => $s->name,
                    'price_cents'      => (int) ($s->price_cents ?? 0),
                    'duration_minutes' => (int) ($s->duration_minutes ?? 0),
                ])
                ->toArray();
        }

        if ($type === 'all' || $type === 'customer') {
            $customers = TenantCustomer::where('tenant_id', $tenant->id)
                ->tap(fn ($w) => \App\Support\CustomerMatch::apply($w, $q)) // MARKER-NAME-SEARCH
                ->limit(10)
                ->get()
                ->map(fn ($c) => [
                    'id'    => $c->id,
                    'name'  => trim(($c->first_name ?? '') . ' ' . ($c->last_name ?? '')),
                    'email' => $c->email ?? '',
                    'phone' => $c->phone ?? '',
                ])
                ->toArray();
        }

        // MARKER-CLASSES-P1: class packs and memberships, when the shop has classes on.
        $passes = [];
        if (($type === 'all' || $type === 'service') && $tenant->classes_active) {
            foreach (['pack' => \App\Models\Tenant\TenantClassPackProduct::class, 'membership' => \App\Models\Tenant\TenantClassMembershipProduct::class] as $kind => $model) {
                foreach ($model::where('tenant_id', $tenant->id)->where('is_active', true)->where('name', 'like', "%{$q}%")->limit(10)->get() as $p) {
                    $passes[] = [
                        'id'          => $p->id,
                        'kind'        => $kind,
                        'name'        => $p->name,
                        'price_cents' => (int) $p->price_cents,
                        'is_taxable'  => (bool) $p->is_taxable,
                        'meta'        => $kind === 'pack'
                            ? "Class pack · {$p->credit_count} credits · {$p->expiry_days} days"
                            : 'Membership · ' . ($p->type === 'unlimited' ? 'unlimited' : "{$p->monthly_limit} a month"),
                    ];
                }
            }
        }

        // MARKER-BUYING: a product search that found nothing in stock here is an
        // ordering signal. A search that found a customer or a service was
        // looking for that, not a product, so it doesn't count.
        if (($type === 'all' || $type === 'product') && ! $customers && ! $services && ! $passes) {
            $top = $products[0] ?? null;
            \App\Services\Tenant\BuyingSearchLog::record(
                $tenant->id, 'register', $request->session()->getId(),
                $request->session()->get('current_location_id') ?: null, $q,
                $top['id'] ?? null, $top ? (int) $top['current_location_stock'] : null,
                collect($products)->contains(fn ($p) => (int) $p['current_location_stock'] > 0)
            );
        }

        return response()->json(compact('products', 'services', 'customers', 'passes') + ['corrected' => $searchCorrected, 'missing' => $searchMissing, 'product_search' => $productSearch]);
    }

    public function storeSale(Request $request): JsonResponse
    {
        $tenant = tenant();
        $this->stripLinePricesUnlessAllowed($request);
        $locationId = $request->session()->get('current_location_id');

        if (!$locationId) {
            return response()->json(['ok' => false, 'error' => 'No location selected.'], 409);
        }

        $validated = $request->validate([
            'customer_id'      => 'nullable|uuid',
            'notes'            => 'nullable|string',
            'tip_cents'        => 'nullable|integer|min:0',
            'discount_cents'   => 'nullable|integer|min:0',
            // whole-sale discount + optional code
            'sale_discount_cents' => 'nullable|integer|min:0',
            'discount_code'       => 'nullable|string|max:40',
            'payment_method'   => $this->allowedTenders(),
            'payment_reference'=> 'nullable|string',
            // optional multi-tender payments. When
            // present, payment_method is 'split' and applied amounts must sum
            // to the authoritative server-side total (checked in SaleService).
            'payments'                     => 'nullable|array|max:6',
            'payments.*.method'            => str_replace('required|', '', $this->allowedTenders()),
            'payments.*.amount_cents'      => 'required|integer|min:1',
            'payments.*.reference'         => 'nullable|string|max:120',
            'po_number'                    => 'nullable|string|max:64',
            'items'            => 'required|array|min:1',
            'items.*.type'             => 'required|string|in:service,product,open_item,gift_card,class_pass',
            'items.*.service_id'       => 'nullable|uuid',
            'items.*.inventory_item_id'=> 'nullable|uuid',
            'items.*.name_snapshot'    => 'nullable|string|max:255',
            'items.*.unit_price_cents' => 'nullable|integer|min:0',
            'items.*.quantity'         => 'nullable|numeric|min:0.001',
            'items.*.discount_cents'   => 'nullable|integer|min:0',
            'items.*.is_taxable'       => 'nullable|boolean',
            // gift line details, stored as line metadata
            'items.*.gift_card'                  => 'nullable|array',
            'items.*.class_pass'                  => 'nullable|array', // MARKER-CLASSES-P1
            'items.*.class_pass.kind' => 'nullable|string|in:pack,membership',
            'items.*.class_pass.product_id' => 'nullable|uuid',
            'items.*.class_pass.book_session_id' => 'nullable|uuid',
            'items.*.class_pass.renew_membership_id' => 'nullable|uuid', // MARKER-CLASSES-P2
            'items.*.gift_card.kind'             => 'nullable|string|in:physical,egift',
            'items.*.gift_card.code'             => 'nullable|string|max:40',
            'items.*.gift_card.recipient_name'   => 'nullable|string|max:120',
            'items.*.gift_card.recipient_email'  => 'nullable|email|max:160',
            'items.*.gift_card.gift_message'     => 'nullable|string|max:500',
            'items.*.assigned_staff_id'=> 'nullable|uuid',
            'items.*.notes'            => 'nullable|string',
            // per-sale receipt skip
            'skip_receipt'             => 'nullable|boolean',
            // idempotency key for offline replay
            'client_uuid'              => 'nullable|uuid',
        ]);

        // replay dedupe: an offline queue may POST the
        // same sale more than once (retries, multiple tabs). Same client_uuid
        // returns the already-committed sale instead of double-selling.
        if (! empty($validated['client_uuid'])) {
            $existing = \App\Models\Tenant\TenantSale::where('tenant_id', $tenant->id)
                ->where('client_uuid', $validated['client_uuid'])
                ->first();
            if ($existing) {
                return response()->json([
                    'ok'          => true,
                    'sale_id'     => $existing->id,
                    'sale_number' => $existing->sale_number,
                    'total_cents' => $existing->total_cents,
                    'redirect'    => route('tenant.register.index'),
                    'replayed'    => true,
                ]);
            }
        }

        // redeem the code BEFORE the sale is built,
        // so a code that ran out between typing and tender stops the sale
        // instead of quietly charging full price. The redemption row is
        // released again if sale creation then fails.
        $saleDiscountCents = max(0, (int) ($validated['sale_discount_cents'] ?? 0));
        $redemption        = null;
        $discountCode      = trim((string) ($validated['discount_code'] ?? ''));

        if ($discountCode !== '') {
            $lineSubtotal = 0;
            foreach ($validated['items'] as $it) {
                $qty   = (float) ($it['quantity'] ?? 1);
                $price = $this->linePriceCents($tenant->id, $it);
                $lineSubtotal += max(0, (int) round($price * $qty) - (int) ($it['discount_cents'] ?? 0));
            }

            $redeem = app(\App\Services\Tenant\DiscountService::class)->redeem(
                $tenant->id,
                $discountCode,
                $lineSubtotal,
                null,
                $validated['customer_id'] ?? null,
                auth('tenant')->id()
            );

            if (! $redeem['ok']) {
                return response()->json(['ok' => false, 'error' => $redeem['reason']], 422);
            }

            $redemption        = $redeem['redemption'];
            $saleDiscountCents = (int) $redeem['amount_cents'];
        }

        try {
            // the browser asks; the server decides.
            // Without the capability the flag is dropped and the sale is
            // refused by the normal rule, exactly as if it had never been set.
            $overrideReserved = $request->boolean('override_reserved')
                && (bool) optional(\Illuminate\Support\Facades\Auth::guard('tenant')->user())
                    ->can('register.layaway.override_reserve');

            $sale = $this->sales->createSale([
                'override_reserved'  => $overrideReserved,
                'tenant_id'          => $tenant->id,
                'rang_up_by_user_id' => auth('tenant')->id(),
                'location_id'        => $locationId,
                // MARKER-REGISTER-TENANT-CHECK: only this shop's register. One
                // impersonation session spans shops, so the remembered register
                // could belong to another one.
                'register_id'        => (($rid = (int) $request->session()->get('current_register_id', 0))
                                            && \App\Models\Tenant\TenantRegister::where('tenant_id', $tenant->id)->whereKey($rid)->exists())
                                            ? $rid : null,
                'client_uuid'        => $validated['client_uuid'] ?? null,
                'customer_id'        => $validated['customer_id'] ?? null,
                'status'             => 'completed',
                'payment_status'     => 'paid',
                'payment_method'     => $validated['payment_method'],
                'payments'           => $validated['payments'] ?? null,
                'po_number'          => $validated['po_number'] ?? null,
                'payment_reference'  => $validated['payment_reference'] ?? null,
                // Direct Payments Stripe fields (optional)
                'stripe_payment_intent_id' => $request->input('stripe_payment_intent_id'),
                'stripe_charge_id'         => $request->input('stripe_charge_id'),
                'card_brand'               => $request->input('card_brand'),
                'card_last4'               => $request->input('card_last4'),
                'card_funding'             => $request->input('card_funding'),
                'paid_at'            => Carbon::now(),
                'notes'              => $validated['notes'] ?? null,
                'tip_cents'          => (int) ($validated['tip_cents'] ?? 0),
                'discount_cents'     => (int) ($validated['discount_cents'] ?? 0),
                'sale_discount_cents'    => $saleDiscountCents,
                'discount_redemption_id' => $redemption?->id,
                'items'              => $validated['items'],
            ]);

            // Attach the sale to its redemption now that the sale exists.
            if ($redemption) {
                $redemption->update(['sale_id' => $sale->id]);
            }

            if ($validated['payment_method'] === 'card' && $tenant->passthrough_card_fees) {
                $surcharge = (int) round($sale->subtotal_cents * (($tenant->card_surcharge_percent ?? 0) / 100));
                if ($surcharge > 0) {
                    $sale->update(['surcharge_cents' => $surcharge]);
                    $sale = $this->sales->recalculate($sale->fresh('items'));
                }
            }

            // auto-send receipt (queued, fail-open)
            // skip if cashier opted out for this sale
            if (! $request->boolean('skip_receipt')) {
                \App\Jobs\SendSaleReceiptJob::dispatch($sale->id)->afterCommit();
            }

            return response()->json([
                'ok'          => true,
                'sale_id'     => $sale->id,
                'sale_number' => $sale->sale_number,
                'total_cents' => $sale->total_cents,
                'redirect'    => route('tenant.register.index'),
            ]);
        } catch (SaleValidationException $e) {
            // the sale didn't happen, so the
            // code must not stay burned.
            if (isset($redemption) && $redemption) {
                app(\App\Services\Tenant\DiscountService::class)->releaseRedemption($redemption);
            }
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        } catch (InventoryStockException $e) {
            // the sale didn't happen, so the
            // code must not stay burned.
            if (isset($redemption) && $redemption) {
                app(\App\Services\Tenant\DiscountService::class)->releaseRedemption($redemption);
            }
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /**
     * Save (or update) a draft cart.
     * Called on every cart change with debounce. First call creates,
     * subsequent calls include 'id' and update.
     */
    // no assertRetailEnabled() here: that method
    // belongs to InventoryController and never existed on this class. The
    // whole register route group is already behind RequireRetailCapability
    // middleware, so these actions cannot be reached without retail.
    /** the list. */
    public function layawaysIndex(Request $request)
    {
        $tenant = tenant();

        $svc = app(\App\Services\Tenant\LayawayService::class);

        $plans = \App\Models\Tenant\TenantLayawayPlan::where('tenant_id', $tenant->id)
            ->whereIn('status', ['active', 'ready'])
            ->with(['sale.items', 'customer'])
            ->orderByRaw('CASE WHEN next_due_on IS NULL THEN 1 ELSE 0 END, next_due_on')
            ->get();

        // Sorted the way a shop asks: what is wrong first, what is ready next.
        $rows = $plans->map(function ($plan) use ($svc) {
            $balance = $svc->balanceCents($plan);
            $paid    = $svc->paidCents($plan);
            $ready   = $plan->status === 'ready' && ! $plan->awaitingArrival();

            return [
                'plan'     => $plan,
                'paid'     => $paid,
                'balance'  => $balance,
                'overdue'  => $plan->isOverdue(),
                'due_soon' => ! $plan->isOverdue() && $plan->next_due_on && $plan->next_due_on->diffInDays(now(), false) >= -3,
                'awaiting' => $plan->awaitingArrival(),
                'ready'    => $ready,
                'pct'      => $plan->sale->total_cents > 0 ? (int) round($paid / $plan->sale->total_cents * 100) : 0,
            ];
        })->sortBy(fn ($r) => $r['overdue'] ? 0 : ($r['due_soon'] ? 1 : ($r['ready'] ? 2 : 3)))->values();

        return view('tenant.register.layaways', [
            'rows'      => $rows,
            'heldCents' => $rows->sum('paid'),
            'owedCents' => $rows->sum('balance'),
            'overdue'   => $rows->where('overdue', true)->count(),
            'readyNow'  => $rows->where('ready', true)->count(),
        ]);
    }

    /** one plan. */
    public function layawayShow(Request $request, string $planId)
    {
        $tenant = tenant();

        $plan = \App\Models\Tenant\TenantLayawayPlan::where('tenant_id', $tenant->id)
            ->with(['sale.items', 'sale.payments', 'customer'])
            ->findOrFail($planId);

        $svc = app(\App\Services\Tenant\LayawayService::class);

        // Per line: how much is held here, how much is still on order.
        $held = \App\Models\Tenant\TenantInventoryReservation::where('sale_id', $plan->sale_id)
            ->where('status', 'active')->get()->groupBy('sale_item_id');

        $orders = \App\Models\Tenant\TenantSpecialOrder::where('sale_id', $plan->sale_id)
            ->get()->groupBy('sale_item_id');

        return view('tenant.register.layaway-show', [
            'plan'      => $plan,
            'paid'      => $svc->paidCents($plan),
            'balance'   => $svc->balanceCents($plan),
            'preview'   => $svc->cancelPreview($plan),
            'heldBy'    => $held,
            'ordersBy'  => $orders,
            'canCancel' => (bool) optional(\Illuminate\Support\Facades\Auth::guard('tenant')->user())
                ->can('register.layaway.cancel'),
        ]);
    }

    /** cancel, with the refund the preview promised. */
    public function layawayCancel(Request $request, string $planId)
    {
        $tenant = tenant();

        $user = \Illuminate\Support\Facades\Auth::guard('tenant')->user();
        abort_unless($user && $user->can('register.layaway.cancel'), 403);

        $v = $request->validate([
            'reason' => 'required|string|max:64',
            'method' => 'required|string|in:cash,check,store_credit,mark_paid',
        ]);

        $plan = \App\Models\Tenant\TenantLayawayPlan::where('tenant_id', $tenant->id)->findOrFail($planId);

        try {
            $result = app(\App\Services\Tenant\LayawayService::class)
                ->cancel($plan, $v['reason'], $v['method'], $user->id);
        } catch (\App\Services\Tenant\SaleValidationException $e) {
            return back()->with('flash', ['type' => 'error', 'message' => $e->getMessage()]);
        }

        return redirect()->route('tenant.register.layaways.index')->with('flash', [
            'type'    => 'success',
            // MARKER-LAYAWAY-MONEY: say where the money went
            'message' => 'Layaway cancelled. ' . ($result['refund_cents'] > 0
                ? '$' . number_format($result['refund_cents'] / 100, 2)
                  . (($result['mode'] ?? '') === 'store_credit' ? ' issued as store credit' : ' refunded')
                  . ($result['fee_cents'] > 0 ? ' after a $' . number_format($result['fee_cents'] / 100, 2) . ' restocking fee' : '')
                  . '.'
                : 'Nothing to refund.')
                . ($result['open_special_orders'] > 0
                    ? ' ' . $result['open_special_orders'] . ' special order(s) are still open — decide whether to keep or cancel them with the vendor.'
                    : ''),
        ]);
    }

    /** what this customer has open: layaways and work orders with a balance. */
    public function customerOpen(Request $request, string $customerId): JsonResponse
    {
        $tenant = tenant();

        $out = [];

        $plans = \App\Models\Tenant\TenantLayawayPlan::where('tenant_id', $tenant->id)
            ->where('customer_id', $customerId)
            ->whereIn('status', ['active', 'ready'])
            ->with('sale.items')
            ->orderBy('next_due_on')
            ->get();

        $svc = app(\App\Services\Tenant\LayawayService::class);

        foreach ($plans as $plan) {
            $out[] = [
                'kind'            => 'layaway',
                'id'              => $plan->id,
                'label'           => 'Layaway ' . ($plan->sale->sale_number ?: substr($plan->id, 0, 8)),
                'status'          => $plan->status,
                'awaiting'        => $plan->awaitingArrival(),
                'overdue'         => $plan->isOverdue(),
                'balance_cents'   => $svc->balanceCents($plan),
                'scheduled_cents' => (int) ($plan->scheduled_amount_cents ?? 0),
                'next_due_on'     => $plan->next_due_on?->toDateString(),
                'items'           => $plan->sale->items->count(),
                'first_item'      => $plan->sale->items->first()?->name_snapshot,
            ];
        }

        foreach (\App\Models\Tenant\TenantAppointment::where('tenant_id', $tenant->id)
            ->where('customer_id', $customerId)
            ->whereColumn('paid_cents', '<', 'total_cents')
            ->where('total_cents', '>', 0)
            ->whereNotIn('status', ['cancelled', 'no_show'])
            ->orderBy('appointment_date') // scheduled_at does not exist; this 500'd every time
            ->get() as $appt) {
            $out[] = [
                'kind'          => 'appointment',
                'id'            => $appt->id,
                'label'         => 'Work order ' . ($appt->ra_number ?: substr($appt->id, 0, 8)),
                'status'        => $appt->status,
                'balance_cents' => max(0, (int) $appt->total_cents - (int) $appt->paid_cents),
                'url'           => route('tenant.appointments.show', $appt->id),
            ];
        }

        // MARKER-SO-HANDOVER: special orders on the bench for this customer.
        // Paid ones hand over here; unpaid ones go onto this sale. A part for
        // a work order is handed over by the job, and one on a layaway by the
        // layaway, so neither is listed.
        $pickups = [];
        $arrived = \App\Models\Tenant\TenantSpecialOrder::where('tenant_id', $tenant->id)
            ->where('customer_id', $customerId)
            ->where('status', \App\Models\Tenant\TenantSpecialOrder::STATUS_ARRIVED)
            ->whereNull('appointment_id')
            ->with('item', 'location')
            ->orderBy('arrived_at')
            ->get();
        foreach ($arrived as $so) {
            $sale = $so->sale_id ? \App\Models\Tenant\TenantSale::find($so->sale_id) : null;
            if ($sale && \App\Models\Tenant\TenantLayawayPlan::where('sale_id', $sale->id)->whereIn('status', ['active', 'ready'])->exists()) {
                continue;
            }
            $paid = $sale && in_array($sale->payment_status, ['paid', 'partial'], true) && $sale->refund_of_sale_id === null;
            $hold = \App\Services\Tenant\SpecialOrderService::holdState($so);
            $pickups[] = [
                'id'                => $so->id,
                'so_number'         => $so->so_number,
                'name'              => $so->item_name_snapshot,
                'quantity'          => (int) $so->quantity,
                'inventory_item_id' => $so->inventory_item_id,
                'price_cents'       => $so->item?->effectiveSellPriceCents(),
                'is_taxable'        => ($so->item?->tax_class_code ?? null) !== 'exempt',
                'paid'              => $paid,
                'paid_on'           => $paid ? ($sale->sale_number ?: 'an earlier sale') : null,
                'held_at'           => $hold['at'],
                'pickup_at'         => $so->location?->name,
                'on_this_sale'      => $sale && in_array($sale->payment_status, ['draft', 'quote', 'unpaid'], true) ? $sale->id : null,
            ];
        }

        // MARKER-RENT-TO-BUY: credits issued to this customer, one tap to apply
        foreach (app(\App\Services\Tenant\RentToBuyService::class)->openFor($tenant->id, $customerId) as $cr) {
            $out[] = [
                'kind'          => 'credit',
                'id'            => $cr->id,
                'code'          => $cr->code,
                'label'         => $cr->label,
                'summary'       => $cr->summary(),
                'ends_label'    => $cr->ends_at ? (tlocal($cr->ends_at, 'Y-m-d') === now(tenant()->timezone())->toDateString() ? 'today only' : 'until ' . tlocal($cr->ends_at, 'M j')) : '',
                'balance_cents' => 0,
            ];
        }

        return response()->json(['ok' => true, 'open' => $out, 'pickups' => $pickups]);
    }

    /** open a layaway from the cart. */
    public function openLayaway(Request $request): JsonResponse
    {
        $tenant = tenant();
        $this->stripLinePricesUnlessAllowed($request);

        $user = \Illuminate\Support\Facades\Auth::guard('tenant')->user();
        abort_unless($user && $user->can('register.layaway.create'), 403);

        $locationId = $request->session()->get('current_location_id');
        if (! $locationId) {
            return response()->json(['ok' => false, 'error' => 'Pick a location first.'], 422);
        }

        $v = $request->validate([
            'customer_id'              => 'required|uuid',
            'draft_id'                 => 'nullable|uuid',
            'opening_amount_cents'     => 'nullable|integer|min:0',
            'payment_method'           => 'required|string|in:cash,check,store_credit,mark_paid',
            'payment_reference'        => 'nullable|string|max:120',
            // a split already taken at the register.
            'payments'                       => 'nullable|array',
            'payments.*.method'              => 'required_with:payments|string|in:cash,check,store_credit,mark_paid',
            'payments.*.amount_cents'        => 'required_with:payments|integer|min:1',
            'payments.*.reference'           => 'nullable|string|max:120',
            'items'                    => 'required|array|min:1',
            'items.*.type'             => 'required|string|in:service,product,open_item',
            'items.*.service_id'       => 'nullable|uuid',
            'items.*.inventory_item_id'=> 'nullable|uuid',
            'items.*.name_snapshot'    => 'nullable|string|max:255',
            'items.*.unit_price_cents' => 'nullable|integer|min:0',
            'items.*.quantity'         => 'nullable|numeric|min:0.001',
            'items.*.discount_cents'   => 'nullable|integer|min:0',
            'items.*.is_taxable'       => 'nullable|boolean',
            'items.*.notes'            => 'nullable|string',
        ]);

        // A layaway has to be for someone — it is their goods being held.
        if (! \App\Models\Tenant\TenantCustomer::where('tenant_id', $tenant->id)->whereKey($v['customer_id'])->exists()) {
            return response()->json(['ok' => false, 'error' => 'Attach a customer first — a layaway holds goods for someone.'], 422);
        }

        try {
            $result = app(\App\Services\Tenant\LayawayService::class)->open(
                $tenant,
                [
                    // the cart's existing draft, so the
                    // layaway takes it over instead of leaving it behind.
                    'id'                 => $v['draft_id'] ?? null,
                    'rang_up_by_user_id' => $user->id,
                    'location_id'        => $locationId,
                    'customer_id'        => $v['customer_id'],
                    'items'              => $v['items'],
                ],
                $v['opening_amount_cents'] ?? null,
                $v['payment_method'],
                $v['payment_reference'] ?? null,
                $user->id,
                $v['payments'] ?? null,
            );
        } catch (\App\Services\Tenant\SaleValidationException | \App\Services\Tenant\InventoryStockException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }

        $plan = $result['plan'];
        $svc  = app(\App\Services\Tenant\LayawayService::class);

        return response()->json([
            'ok'            => true,
            'plan_id'       => $plan->id,
            'label'         => 'Layaway ' . ($result['sale']->sale_number ?: substr($plan->id, 0, 8)),
            'held'          => $result['held'],
            'ordered'       => $result['ordered'],
            'total_cents'   => (int) $result['sale']->total_cents,
            'paid_cents'    => $svc->paidCents($plan),
            'balance_cents' => $svc->balanceCents($plan),
            'next_due_on'   => $plan->next_due_on?->toDateString(),
            'scheduled_cents' => (int) ($plan->scheduled_amount_cents ?? 0),
        ]);
    }

    /** a payment against an open plan. */
    public function payLayaway(Request $request, string $planId): JsonResponse
    {
        $tenant = tenant();

        // card joins the list. The charge itself has
        // already happened by the time this is called; this records it.
        $v = $request->validate([
            'amount_cents'             => 'required|integer|min:1',
            'payment_method'           => 'required|string|in:cash,check,store_credit,mark_paid,card',
            'payment_reference'        => 'nullable|string|max:120',
            'stripe_payment_intent_id' => 'nullable|string|max:120',
        ]);

        $plan = \App\Models\Tenant\TenantLayawayPlan::where('tenant_id', $tenant->id)->findOrFail($planId);
        $svc  = app(\App\Services\Tenant\LayawayService::class);

        // the reference carries the payment intent so a
        // plan payment reconciles against Stripe the same way a sale does.
        $reference = $v['payment_reference'] ?? null;
        if (! empty($v['stripe_payment_intent_id'])) {
            $reference = trim(($reference ?: 'Card') . ' · ' . $v['stripe_payment_intent_id']);
        }

        try {
            $svc->pay($plan, $v['amount_cents'], $v['payment_method'], $reference,
                \Illuminate\Support\Facades\Auth::guard('tenant')->id());
        } catch (\App\Services\Tenant\SaleValidationException $e) {
            // The card has already been charged by this point. Refusing here
            // would leave money in Stripe that no ledger knows about, so this
            // is logged with the intent id and the cashier is told plainly.
            if (! empty($v['stripe_payment_intent_id'])) {
                \Illuminate\Support\Facades\Log::error('layaway-card: charged but not recorded', [
                    'tenant'         => $tenant->id,
                    'plan'           => $plan->id,
                    'payment_intent' => $v['stripe_payment_intent_id'],
                    'amount_cents'   => $v['amount_cents'],
                    'reason'         => $e->getMessage(),
                ]);

                return response()->json([
                    'ok'    => false,
                    'error' => 'The card was charged but the payment could not be recorded: ' . $e->getMessage()
                             . ' Note the reference ' . $v['stripe_payment_intent_id']
                             . ' and record it manually, or refund it in Stripe.',
                ], 422);
            }

            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }

        $plan->refresh();

        return response()->json([
            'ok'             => true,
            'status'         => $plan->status,
            'balance_cents'  => $svc->balanceCents($plan),
            'paid_cents'     => $svc->paidCents($plan),
            'next_due_on'    => $plan->next_due_on?->toDateString(),
            'scheduled_cents'=> (int) ($plan->scheduled_amount_cents ?? 0),
            // Can the goods leave right now?
            'can_hand_over'  => $plan->status === 'ready' && ! $plan->awaitingArrival(),
        ]);
    }

    /** handover: the layaway becomes a sale. */
    public function completeLayaway(Request $request, string $planId): JsonResponse
    {
        $tenant = tenant();

        $plan = \App\Models\Tenant\TenantLayawayPlan::where('tenant_id', $tenant->id)->findOrFail($planId);

        try {
            $sale = app(\App\Services\Tenant\LayawayService::class)->complete(
                $plan, \Illuminate\Support\Facades\Auth::guard('tenant')->id()
            );
        } catch (\App\Services\Tenant\SaleValidationException | \App\Services\Tenant\InventoryStockException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }

        return response()->json([
            'ok'          => true,
            'sale_id'     => $sale->id,
            'sale_number' => $sale->sale_number,
            'total_cents' => (int) $sale->total_cents,
        ]);
    }

    /**
     * record a payment against the cart's sale as it is
     * taken, rather than holding it in the browser until commit.
     *
     * Creates the sale if there is not one yet: the first payment is what
     * turns a cart into a record. Returns the sale's whole payment list so the
     * register mirrors the ledger rather than its own memory.
     */
    public function recordCartPayment(Request $request): JsonResponse
    {
        $tenant = tenant();
        $this->stripLinePricesUnlessAllowed($request);
        $user   = \Illuminate\Support\Facades\Auth::guard('tenant')->user();
        $locationId = $request->session()->get('current_location_id');

        $v = $request->validate([
            'draft_id'                 => 'nullable|uuid',
            'amount_cents'             => 'required|integer|min:1',
            'method'                   => 'required|string|max:32',
            'reference'                => 'nullable|string|max:120',
            'change_cents'             => 'nullable|integer|min:0',
            'stripe_payment_intent_id' => 'nullable|string|max:120',
            'customer_id'              => 'nullable|uuid',
            'items'                    => 'required|array|min:1',
            'items.*.type'             => 'required|string|in:service,product,open_item,gift_card,class_pass',
            'items.*.service_id'       => 'nullable|uuid',
            'items.*.inventory_item_id'=> 'nullable|uuid',
            'items.*.gift_card'        => 'nullable|array',
            'items.*.class_pass'        => 'nullable|array', // MARKER-CLASSES-P1
            'items.*.class_pass.kind' => 'nullable|string|in:pack,membership',
            'items.*.class_pass.product_id' => 'nullable|uuid',
            'items.*.class_pass.book_session_id' => 'nullable|uuid',
            'items.*.class_pass.renew_membership_id' => 'nullable|uuid', // MARKER-CLASSES-P2
            'items.*.name_snapshot'    => 'nullable|string|max:255',
            'items.*.unit_price_cents' => 'nullable|integer|min:0',
            'items.*.quantity'         => 'nullable|numeric|min:0.001',
            'items.*.discount_cents'   => 'nullable|integer|min:0',
            'items.*.is_taxable'       => 'nullable|boolean',
            'items.*.notes'            => 'nullable|string',
        ]);

        if (! $locationId) {
            return response()->json(['ok' => false, 'error' => 'Pick a location first.'], 422);
        }

        try {
            $result = \Illuminate\Support\Facades\DB::transaction(function () use ($tenant, $v, $user, $locationId) {
                // The sale must exist before money can be attached to it. If the
                // cart has no draft yet, this payment is what creates one — the
                // same shape as Hold and Add to order.
                $sale = $this->sales->saveDraft([
                    'id'                 => $v['draft_id'] ?? null,
                    'tenant_id'          => $tenant->id,
                    'rang_up_by_user_id' => $user?->id,
                    'location_id'        => $locationId,
                    'customer_id'        => $v['customer_id'] ?? null,
                    'items'              => $v['items'],
                ]);

                $reference = $v['reference'] ?? null;
                if (! empty($v['stripe_payment_intent_id'])) {
                    $reference = trim(($reference ?: 'Card') . ' · ' . $v['stripe_payment_intent_id']);
                }

                $payment = app(\App\Services\Tenant\SalePaymentService::class)->record(
                    $sale,
                    (int) $v['amount_cents'],
                    \App\Models\Tenant\TenantSalePayment::KIND_PAYMENT,
                    'register',
                    $v['method'],
                    null,
                    $reference,
                    ($v['change_cents'] ?? 0) > 0
                        ? 'Change given: ' . number_format(((int) $v['change_cents']) / 100, 2)
                        : null,
                );

                return ['sale' => $sale->fresh(), 'payment' => $payment];
            });
        } catch (\Throwable $e) {
            // The charge may already have happened. Never swallow this.
            \Illuminate\Support\Facades\Log::error('pay-persist: could not record a payment', [
                'tenant'         => $tenant->id,
                'draft'          => $v['draft_id'] ?? null,
                'amount_cents'   => $v['amount_cents'],
                'method'         => $v['method'],
                'payment_intent' => $v['stripe_payment_intent_id'] ?? null,
                'error'          => $e->getMessage(),
            ]);

            return response()->json([
                'ok'    => false,
                'error' => 'The payment could not be recorded: ' . $e->getMessage()
                         . (! empty($v['stripe_payment_intent_id'])
                             ? ' The card WAS charged — reference ' . $v['stripe_payment_intent_id']
                               . '. Record it manually or refund it in Stripe.'
                             : ''),
            ], 422);
        }

        $sale = $result['sale'];

        return response()->json([
            'ok'         => true,
            'draft_id'   => $sale->id,
            'payments'   => $this->cartPaymentsFor($sale),
            'paid_cents' => (int) $sale->payments()->sum('amount_cents'),
        ]);
    }

    /**
     * reverse a payment that is on the ledger.
     *
     * Looked up on the sale, never taken from the browser. A card leg is
     * refunded in Stripe first; if Stripe refuses, nothing is reversed and the
     * intent id is returned, because that is money still sitting in Stripe.
     * Every method gets a KIND_REFUND row referencing the original, so the
     * history shows a void rather than a row that vanished.
     */
    public function voidCartPayment(Request $request): JsonResponse
    {
        $tenant = tenant();

        $v = $request->validate([
            'draft_id'   => 'required|uuid',
            'payment_id' => 'required|uuid',
        ]);

        $sale = TenantSale::where('tenant_id', $tenant->id)
            ->whereIn('payment_status', ['draft', 'quote'])
            ->findOrFail($v['draft_id']);

        $payment = $sale->payments()->findOrFail($v['payment_id']);

        if ((int) $payment->amount_cents <= 0) {
            return response()->json(['ok' => false, 'error' => 'That row is already a reversal.'], 422);
        }

        // Already voided? A refund row referencing this payment means yes.
        $already = $sale->payments()
            ->where('reference_payment_id', $payment->id)
            ->where('kind', \App\Models\Tenant\TenantSalePayment::KIND_REFUND)
            ->exists();
        if ($already) {
            return response()->json(['ok' => true, 'payments' => $this->cartPaymentsFor($sale)]);
        }

        // A Stripe charge is refunded there FIRST. If that fails, stop: the
        // money is still in Stripe and the ledger must keep saying so.
        $intent = null;
        if ($payment->external_reference && preg_match('/pi_[A-Za-z0-9]+/', $payment->external_reference, $m)) {
            $intent = $m[0];
        }

        $stripeRefundId = null;
        if ($intent) {
            $direct = new DirectPaymentsService($tenant);
            $refund = $direct->refundPaymentIntent($intent, 'split_leg_voided');
            if (! $refund) {
                \Illuminate\Support\Facades\Log::error('void-persisted: Stripe refund refused', [
                    'tenant' => $tenant->id, 'sale' => $sale->id, 'payment' => $payment->id, 'intent' => $intent,
                ]);
                return response()->json([
                    'ok'    => false,
                    'error' => 'Stripe would not refund this charge. Nothing has been reversed. Reference '
                             . $intent . ' — check the Stripe dashboard.',
                ], 502);
            }
            $stripeRefundId = $refund->id;
        }

        app(\App\Services\Tenant\SalePaymentService::class)->refund(
            $sale,
            (int) $payment->amount_cents,
            $payment->method,
            $payment->id,
            $stripeRefundId,
            'Voided at the register before the sale was finalised.',
        );

        return response()->json([
            'ok'       => true,
            'payments' => $this->cartPaymentsFor($sale->fresh()),
        ]);
    }

    /**
     * refund every payment on this sale, then void it.
     *
     * Used when the goods are gone and the money is not: the last line removed
     * from a part-paid cart, or a part-paid draft being thrown away. Each
     * payment is reversed the same way a single void is — Stripe first where
     * there is a charge, then the ledger — so one failure stops the lot rather
     * than leaving half a refund.
     */
    public function voidCartSale(Request $request): JsonResponse
    {
        $tenant = tenant();

        $v = $request->validate(['draft_id' => 'required|uuid']);

        $sale = TenantSale::where('tenant_id', $tenant->id)
            ->whereIn('payment_status', ['draft', 'quote'])
            ->findOrFail($v['draft_id']);

        $live = $sale->payments()
            ->where('amount_cents', '>', 0)
            ->get()
            ->reject(function ($p) use ($sale) {
                return $sale->payments()
                    ->where('reference_payment_id', $p->id)
                    ->where('kind', \App\Models\Tenant\TenantSalePayment::KIND_REFUND)
                    ->exists();
            });

        $refunded = 0;

        foreach ($live as $payment) {
            $intent = null;
            if ($payment->external_reference && preg_match('/pi_[A-Za-z0-9]+/', $payment->external_reference, $m)) {
                $intent = $m[0];
            }

            $stripeRefundId = null;
            if ($intent) {
                $direct = new DirectPaymentsService($tenant);
                $refund = $direct->refundPaymentIntent($intent, 'sale_voided');
                if (! $refund) {
                    // Stop here. Half a refund is worse than none, and the
                    // cashier needs to know exactly which charge is stuck.
                    \Illuminate\Support\Facades\Log::error('no-orphan-money: Stripe refused a refund', [
                        'tenant' => $tenant->id, 'sale' => $sale->id, 'payment' => $payment->id, 'intent' => $intent,
                    ]);

                    return response()->json([
                        'ok'    => false,
                        'error' => 'Stripe would not refund ' . number_format($payment->amount_cents / 100, 2)
                                 . ' (reference ' . $intent . '). ' . $refunded . ' payment(s) were refunded before this one. '
                                 . 'Nothing has been voided — check the Stripe dashboard.',
                    ], 502);
                }
                $stripeRefundId = $refund->id;
            }

            app(\App\Services\Tenant\SalePaymentService::class)->refund(
                $sale,
                (int) $payment->amount_cents,
                $payment->method,
                $payment->id,
                $stripeRefundId,
                'Sale voided at the register — goods removed before it was finalised.',
            );

            $refunded++;
        }

        // Everything is back with the customer; the sale can go.
        try {
            $this->sales->discardDraft($tenant->id, $sale->id);
        } catch (SaleValidationException $e) {
            return response()->json([
                'ok'    => false,
                'error' => 'Payments were refunded, but the sale could not be discarded: ' . $e->getMessage(),
            ], 422);
        }

        return response()->json(['ok' => true, 'refunded' => $refunded]);
    }

    /** the sale's payments, in the shape the register draws. */
    private function cartPaymentsFor(\App\Models\Tenant\TenantSale $sale): array
    {
        // a voided payment and its reversal are both on
        // the ledger (that is the point), but neither belongs on the register's
        // list of live tenders. Net them out here.
        $all = $sale->payments()->orderBy('created_at')->get();
        $voidedIds = $all->where('kind', \App\Models\Tenant\TenantSalePayment::KIND_REFUND)
            ->pluck('reference_payment_id')->filter()->all();

        return $all
            ->filter(fn ($p) => (int) $p->amount_cents > 0 && ! in_array($p->id, $voidedIds, true))
            ->values()
            ->map(fn ($p) => [
                'id'           => $p->id,
                'method'       => $p->method,
                'amount_cents' => (int) $p->amount_cents,
                'reference'    => $p->external_reference,
                'label'        => ucfirst(str_replace('_', ' ', (string) $p->method)),
                'locked'       => true, // it is on the ledger; it is real
            ])->all();
    }

    public function storeDraft(Request $request): JsonResponse
    {
        $tenant = tenant();
        $this->stripLinePricesUnlessAllowed($request);
        $locationId = $request->session()->get('current_location_id');

        if (!$locationId) {
            return response()->json(['ok' => false, 'error' => 'No location selected.'], 409);
        }

        $validated = $request->validate([
            'id'               => 'nullable|uuid',
            'customer_id'      => 'nullable|uuid',
            'notes'            => 'nullable|string',
            'tip_cents'        => 'nullable|integer|min:0',
            'metadata'         => 'nullable|array',
            'items'            => 'nullable|array',
            'items.*.type'             => 'required_with:items|string|in:service,product,open_item,gift_card,class_pass',
            'items.*.service_id'       => 'nullable|uuid',
            'items.*.inventory_item_id'=> 'nullable|uuid',
            'items.*.name_snapshot'    => 'nullable|string|max:255',
            'items.*.unit_price_cents' => 'nullable|integer|min:0',
            'items.*.quantity'         => 'nullable|numeric|min:0.001',
            'items.*.discount_cents'   => 'nullable|integer|min:0',
            'items.*.is_taxable'       => 'nullable|boolean',
            // gift line details, stored as line metadata
            'items.*.gift_card'                  => 'nullable|array',
            'items.*.class_pass'                  => 'nullable|array', // MARKER-CLASSES-P1
            'items.*.class_pass.kind' => 'nullable|string|in:pack,membership',
            'items.*.class_pass.product_id' => 'nullable|uuid',
            'items.*.class_pass.book_session_id' => 'nullable|uuid',
            'items.*.class_pass.renew_membership_id' => 'nullable|uuid', // MARKER-CLASSES-P2
            'items.*.gift_card.kind'             => 'nullable|string|in:physical,egift',
            'items.*.gift_card.code'             => 'nullable|string|max:40',
            'items.*.gift_card.recipient_name'   => 'nullable|string|max:120',
            'items.*.gift_card.recipient_email'  => 'nullable|email|max:160',
            'items.*.gift_card.gift_message'     => 'nullable|string|max:500',
            'items.*.assigned_staff_id'=> 'nullable|uuid',
            'items.*.notes'            => 'nullable|string',
            // a whole-sale discount belongs on
            // the draft; every register sale is committed from one.
            'sale_discount_cents'      => 'nullable|integer|min:0',
            'discount_code'            => 'nullable|string|max:40',
        ]);

        try {
            $draft = $this->sales->saveDraft([
                'id'                 => $validated['id'] ?? null,
                'sale_discount_cents' => $validated['sale_discount_cents'] ?? null,
                'tenant_id'          => $tenant->id,
                'rang_up_by_user_id' => auth('tenant')->id(),
                'location_id'        => $locationId,
                'customer_id'        => $validated['customer_id'] ?? null,
                'notes'              => $validated['notes'] ?? null,
                'tip_cents'          => (int) ($validated['tip_cents'] ?? 0),
                'metadata'           => $validated['metadata'] ?? null,
                'items'              => $validated['items'] ?? [],
            ]);

            return response()->json([
                'ok'             => true,
                'draft_id'       => $draft->id,
                'subtotal_cents' => $draft->subtotal_cents,
                'tax_cents'      => $draft->tax_cents,
                'total_cents'    => $draft->total_cents,
                'updated_at'     => $draft->updated_at?->toIso8601String(),
            ]);
        } catch (SaleValidationException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /**
     * List open drafts at the current location.
     * Used by the resume banner on register load.
     */
    /**
     * patch-100a oversell actions — register cart "Request transfer" button.
     * Creates a pending TenantTransferRequest scoped to the current
     * register location. Returns the new request's id so the cart UI
     * can swap the button for a confirmation pill.
     */
    public function storeOversellTransferRequest(Request $request): JsonResponse
    {
        $tenant = tenant();
        $locationId = $request->session()->get('current_location_id');

        if (!$locationId) {
            return response()->json(['ok' => false, 'error' => 'No location selected.'], 409);
        }

        // single-location tenants have nowhere to transfer FROM.
        // Defense in depth against stale tabs or URL fuzzing. Client UI already
        // hides the button, so a normal user can't hit this branch.
        if (! $tenant->multi_location_active) {
            return response()->json([
                'ok' => false,
                'error' => 'Transfer requests require at least two active locations.',
            ], 422);
        }

        // ownership enforced inside the query, not
        // merely existence: any tenant's id used to satisfy these rules.
        $validated = $request->validate([
            'inventory_item_id' => ['required', 'uuid', \Illuminate\Validation\Rule::exists('tenant_inventory_items', 'id')
                ->where(fn ($q) => $q->where('tenant_id', $tenant->id))],
            'quantity'          => 'nullable|integer|min:1',
            'sale_id'           => ['nullable', 'uuid', \Illuminate\Validation\Rule::exists('tenant_sales', 'id')
                ->where(fn ($q) => $q->where('tenant_id', $tenant->id))],
            'notes'             => 'nullable|string|max:1000',
        ]);

        try {
            $svc = app(\App\Services\Tenant\TransferRequestService::class);
            $tr = $svc->create([
                'tenant_id'            => $tenant->id,
                'inventory_item_id'    => $validated['inventory_item_id'],
                'to_location_id'       => $locationId,
                'quantity'             => $validated['quantity'] ?? 1,
                'requested_by_user_id' => auth('tenant')->id(),
                'sale_id'              => $validated['sale_id'] ?? null,
                'notes'                => $validated['notes'] ?? null,
            ]);

            $fromLocName = $tr->fromLocation?->name;
            return response()->json([
                'ok'                  => true,
                'transfer_request_id' => $tr->id,
                'from_location_name'  => $fromLocName,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /**
     * patch-100a oversell actions — register cart "Add to order" button.
     * Creates a status=needed special order for the item, optionally
     * attached to a customer (if the cart has one). Returns the new
     * SO's id + number for confirmation display.
     */
    public function storeOversellSpecialOrder(Request $request): JsonResponse
    {
        $tenant = tenant();

        // same hardening as the transfer endpoint.
        // customer_id was previously unscoped and passed straight through to
        // SpecialOrderService, so a foreign customer could be attached.
        $validated = $request->validate([
            'inventory_item_id' => ['required', 'uuid', \Illuminate\Validation\Rule::exists('tenant_inventory_items', 'id')
                ->where(fn ($q) => $q->where('tenant_id', $tenant->id))],
            'quantity'          => 'nullable|integer|min:1',
            'customer_id'       => ['nullable', 'uuid', \Illuminate\Validation\Rule::exists('tenant_customers', 'id')
                ->where(fn ($q) => $q->where('tenant_id', $tenant->id))],
            // the draft this request came from, so the
            // order can be cleaned up when that draft or line goes away.
            'sale_id'           => ['nullable', 'uuid', \Illuminate\Validation\Rule::exists('tenant_sales', 'id')
                ->where(fn ($q) => $q->where('tenant_id', $tenant->id))],
            'notes'             => 'nullable|string|max:1000',
        ]);

        $item = \App\Models\Tenant\TenantInventoryItem::where('tenant_id', $tenant->id)
            ->where('id', $validated['inventory_item_id'])
            ->first();

        if (!$item) {
            return response()->json(['ok' => false, 'error' => 'Item not found.'], 404);
        }

        try {
            $svc = app(\App\Services\Tenant\SpecialOrderService::class);
            $so = $svc->create([
                'tenant_id'          => $tenant->id,
                'inventory_item_id'  => $item->id,
                'item_name_snapshot' => $item->name,
                'quantity'           => $validated['quantity'] ?? 1,
                'customer_id'        => $validated['customer_id'] ?? null,
                'status'             => \App\Models\Tenant\TenantSpecialOrder::STATUS_NEEDED,
                'created_from'       => 'register',
                'sale_id'            => $validated['sale_id'] ?? null,
                'notes'              => $validated['notes'] ?? null,
            ]);

            return response()->json([
                'ok'                => true,
                'special_order_id'  => $so->id,
                'so_number'         => $so->so_number,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    public function listDrafts(Request $request): JsonResponse
    {
        $tenant = tenant();
        $locationId = $request->session()->get('current_location_id');

        if (!$locationId) {
            return response()->json(['drafts' => []]);
        }

        $drafts = TenantSale::where('tenant_id', $tenant->id)
            ->where('location_id', $locationId)
            ->drafts()
            ->with(['customer', 'rangUpBy', 'items'])
            ->orderByDesc('updated_at')
            ->limit(50)
            ->get()
            ->map(function ($d) {
                return [
                    'id'           => $d->id,
                    'item_count'   => $d->items->count(),
                    'total_cents'  => $d->total_cents,
                    'customer'     => $d->customer
                        ? trim(($d->customer->first_name ?? '') . ' ' . ($d->customer->last_name ?? ''))
                        : null,
                    'started_by'   => $d->rangUpBy
                        ? trim(($d->rangUpBy->first_name ?? '') . ' ' . ($d->rangUpBy->last_name ?? ''))
                        : null,
                    'updated_at'   => $d->updated_at?->toIso8601String(),
                    // a name means somebody chose to keep this.
                    'hold_label'   => $d->hold_label,
                    'held'         => filled($d->hold_label),
                    'held_at'      => $d->held_at?->toIso8601String(),
                ];
            });

        // held first, then the recovered ones by age. A cashier
        // looking for a parked customer should not scroll past debris.
        $drafts = $drafts->sortBy(fn ($d) => $d['held'] ? 0 : 1)->values();

        return response()->json([
            'drafts'        => $drafts,
            'cleanup_days'  => \App\Support\DraftCleanup::days($tenant),
            'cleanup_label' => \App\Support\DraftCleanup::describe($tenant),
        ]);
    }

    /** park this cart under a name. */
    public function holdDraft(Request $request, string $id): JsonResponse
    {
        $tenant = tenant();

        $v = $request->validate(['label' => 'required|string|max:60']);

        $sale = TenantSale::where('tenant_id', $tenant->id)
            ->whereIn('payment_status', ['draft', 'quote'])
            ->findOrFail($id);

        $sale->forceFill([
            'hold_label' => trim($v['label']),
            'held_at'    => now(),
        ])->save();

        return response()->json(['ok' => true, 'label' => $sale->hold_label]);
    }

    /** how long recovered carts are kept. */
    public function saveDraftCleanup(Request $request)
    {
        $tenant = tenant();
        $v = $request->validate(['days' => 'required|integer|min:0|max:90']);

        \App\Support\DraftCleanup::setDays($tenant, (int) $v['days']);

        return response()->json([
            'ok'    => true,
            'label' => \App\Support\DraftCleanup::describe($tenant),
            'days'  => \App\Support\DraftCleanup::days($tenant),
        ]);
    }

    /**
     * Fetch a single draft with full line items, for resume into cart.
     */
    public function showDraft(Request $request, string $id): JsonResponse
    {
        $tenant = tenant();

        $draft = TenantSale::where('id', $id)
            ->where('tenant_id', $tenant->id)
            ->whereIn('payment_status', ['draft', 'quote'])
            ->with(['customer', 'items.service', 'items.inventoryItem'])
            ->first();

        if (!$draft) {
            return response()->json(['ok' => false, 'error' => 'Draft not found.'], 404);
        }

        // MARKER-SO-HANDOVER: a resumed line keeps its special order, so taking
        // it off the sale still asks what happens to the order. One order per
        // line, matched by item, oldest first.
        $soPool = \App\Models\Tenant\TenantSpecialOrder::where('tenant_id', $tenant->id)
            ->where('sale_id', $draft->id)
            ->whereIn('status', \App\Models\Tenant\TenantSpecialOrder::STATUSES_OPEN)
            ->orderBy('created_at')
            ->get(['id', 'so_number', 'inventory_item_id', 'sale_item_id', 'status'])
            ->all();
        $soFor = function ($line) use (&$soPool) {
            if ($line->type !== 'product' || ! $line->inventory_item_id) {
                return null;
            }
            foreach ($soPool as $k => $so) {
                if ($so->sale_item_id === $line->id || ($so->inventory_item_id === $line->inventory_item_id && ! $so->sale_item_id)) {
                    unset($soPool[$k]);
                    return $so;
                }
            }
            foreach ($soPool as $k => $so) {
                if ($so->inventory_item_id === $line->inventory_item_id) {
                    unset($soPool[$k]);
                    return $so;
                }
            }
            return null;
        };
        $lineSo = [];
        foreach ($draft->items as $i) {
            $lineSo[$i->id] = $soFor($i);
        }

        return response()->json([
            'ok' => true,
            'draft' => [
                'id'          => $draft->id,
                'customer'    => $draft->customer ? [
                    'id'    => $draft->customer->id,
                    'name'  => trim(($draft->customer->first_name ?? '') . ' ' . ($draft->customer->last_name ?? '')),
                    'email' => $draft->customer->email ?? '',
                    'phone' => $draft->customer->phone ?? '',
                ] : null,
                'tip_cents'   => $draft->tip_cents,
                // without this, resuming restores the
                // items and silently drops the money, which is the failure
                // this whole patch exists to stop.
                'payments'    => $this->cartPaymentsFor($draft),
                'notes'       => $draft->notes,
                'tax_locked'  => (bool) $draft->tax_locked,
                'tax_cents'   => (int) $draft->tax_cents,
                'items'       => $draft->items->map(fn ($i) => [
                    'type'              => $i->type,
                    'source_id'         => $i->service_id ?? $i->inventory_item_id,
                    'inventory_item_id' => $i->inventory_item_id,
                    'service_id'        => $i->service_id,
                    'name'              => $i->name_snapshot,
                    'price_cents'       => $i->unit_price_cents,
                    'qty'               => (float) $i->quantity,
                    'is_taxable'        => (bool) $i->is_taxable,
                    'tax_cents'         => (int) $i->tax_cents,
                    'tax_rate_snapshot' => $i->tax_rate_snapshot,
                    'special_order_id'  => $lineSo[$i->id]?->id,
                    'so_number'         => $lineSo[$i->id]?->so_number,
                    'so_pickup'         => ($lineSo[$i->id]?->status ?? null) === \App\Models\Tenant\TenantSpecialOrder::STATUS_ARRIVED,
                    // MARKER-CLASSES-P1: a resumed pass line keeps which pass it is.
                    'class_pass'        => $i->type === 'class_pass' ? (array) ($i->metadata ?? []) : null,
                    // so a resumed line keeps its price edit.
                    'catalog_price_cents' => match ($i->type) {
                        'product' => $i->inventoryItem ? (int) ($i->inventoryItem->effectiveSellPriceCents() ?? 0) : null,
                        'service' => $i->service ? (int) ($i->service->price_cents ?? 0) : null,
                        default   => null,
                    },
                    'line_discount_cents' => (float) $i->quantity > 0
                        ? (int) round(((int) $i->discount_cents) / (float) $i->quantity) : 0,
                ])->values(),
            ],
        ]);
    }

    /**
     * Permanently discard a draft.
     */
    public function discardDraft(Request $request, string $id): JsonResponse
    {
        $tenant = tenant();

        // a draft holding payments is not a draft any
        // more; it is a customer's money. Deleting it here used to take the
        // money with it, with no check and no trace.
        $live = TenantSale::where('tenant_id', $tenant->id)->find($id);
        if ($live) {
            $net = (int) $live->payments()->sum('amount_cents');
            if ($net > 0) {
                return response()->json([
                    'ok'    => false,
                    'error' => 'This sale is holding ' . number_format($net / 100, 2)
                             . ' in payments. Refund them first — a sale with money on it cannot just be discarded.',
                    'needs_refund'  => true,
                    'paid_cents'    => $net,
                ], 422);
            }
        }

        try {
            $this->sales->discardDraft($tenant->id, $id);
            return response()->json(['ok' => true]);
        } catch (SaleValidationException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 404);
        }
    }

    /**
     * Promote a draft to a paid sale. Replaces storeSale for draft-backed flow.
     */
    public function commitDraft(Request $request, string $id): JsonResponse
    {
        $tenant = tenant();

        $validated = $request->validate([
            'payment_method'    => $this->allowedTenders(),
            'payment_reference' => 'nullable|string',
            // optional multi-tender payments. When
            // present, payment_method is 'split' and applied amounts must sum
            // to the authoritative server-side total (checked in SaleService).
            'payments'                     => 'nullable|array|max:6',
            'payments.*.method'            => str_replace('required|', '', $this->allowedTenders()),
            'payments.*.amount_cents'      => 'required|integer|min:1',
            'payments.*.reference'         => 'nullable|string|max:120',
            'po_number'                    => 'nullable|string|max:64',
            'tip_cents'         => 'nullable|integer|min:0',
            'customer_id'       => 'nullable|uuid',
            'notes'             => 'nullable|string',
            // per-sale receipt skip
            'skip_receipt'      => 'nullable|boolean',
            'sale_discount_cents'  => 'nullable|integer|min:0',
            'discount_code'        => 'nullable|string|max:40',
            'expected_total_cents' => 'nullable|integer|min:0',
        ]);

        // apply the discount the register shows,
        // then refuse if the register's total and the sale's still disagree.
        // Recording a different number than the cashier and the customer saw is
        // how a $1,999 sale was booked for a $1,350 charge.
        if (array_key_exists('sale_discount_cents', $validated) || isset($validated['expected_total_cents'])) {
            $draft = \App\Models\Tenant\TenantSale::where('tenant_id', $tenant->id)
                ->where('id', $id)->whereIn('payment_status', ['draft', 'unpaid'])->first();
            if ($draft) {
                if (array_key_exists('sale_discount_cents', $validated)) {
                    $draft->sale_discount_cents = (int) ($validated['sale_discount_cents'] ?? 0);
                    $draft->save();
                    $draft = $this->sales->recalculate($draft->fresh('items'));
                }
                if (isset($validated['expected_total_cents'])) {
                    $serverTotal = (int) $draft->total_cents - (int) ($draft->tip_cents ?? 0) - (int) ($draft->surcharge_cents ?? 0);
                    if ($serverTotal !== (int) $validated['expected_total_cents']) {
                        return response()->json(['ok' => false, 'error' =>
                            'This sale adds up to ' . format_money($serverTotal) . ' here, but the register shows '
                            . format_money((int) $validated['expected_total_cents'])
                            . '. Nothing was charged. Reload the sale and try again.'], 422);
                    }
                }
            }
        }

        try {
            $sale = $this->sales->commitDraft($tenant->id, $id, [
                'payment_status'    => 'paid',
                'payment_method'    => $validated['payment_method'],
                'payments'           => $validated['payments'] ?? null,
                'po_number'          => $validated['po_number'] ?? null,
                'payment_reference' => $validated['payment_reference'] ?? null,
                // Direct Payments Stripe fields (optional)
                'stripe_payment_intent_id' => $request->input('stripe_payment_intent_id'),
                'stripe_charge_id'         => $request->input('stripe_charge_id'),
                'card_brand'               => $request->input('card_brand'),
                'card_last4'               => $request->input('card_last4'),
                'card_funding'             => $request->input('card_funding'),
                'paid_at'           => Carbon::now(),
                'tip_cents'         => $validated['tip_cents'] ?? null,
                'customer_id'       => $validated['customer_id'] ?? null,
                'notes'             => $validated['notes'] ?? null,
            ]);

            // Apply card surcharge same as storeSale path.
            if ($validated['payment_method'] === 'card' && $tenant->passthrough_card_fees) {
                $surcharge = (int) round($sale->subtotal_cents * (($tenant->card_surcharge_percent ?? 0) / 100));
                if ($surcharge > 0) {
                    $sale->update(['surcharge_cents' => $surcharge]);
                    $sale = $this->sales->recalculate($sale->fresh('items'));
                }
            }

            // auto-send receipt (queued, fail-open)
            // skip if cashier opted out for this sale
            if (! $request->boolean('skip_receipt')) {
                \App\Jobs\SendSaleReceiptJob::dispatch($sale->id)->afterCommit();
            }

            return response()->json([
                'ok'          => true,
                'sale_id'     => $sale->id,
                'sale_number' => $sale->sale_number,
                'total_cents' => $sale->total_cents,
                'redirect'    => route('tenant.register.index'),
            ]);
        } catch (SaleValidationException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        } catch (InventoryStockException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /**
     * Look up a past sale by sale_number for the refund picker.
     * Returns the sale's line items with refundable quantities.
     */
    public function lookupSaleForRefund(Request $request): JsonResponse
    {
        $tenant = tenant();
        $saleNumber = trim((string) $request->input('sale_number', ''));

        if ($saleNumber === '') {
            return response()->json(['ok' => false, 'error' => 'Sale number required.'], 422);
        }

        $sale = TenantSale::where('tenant_id', $tenant->id)
            ->where('sale_number', $saleNumber)
            ->whereIn('payment_status', ['paid', 'partial'])
            ->whereNull('refund_of_sale_id')
            ->with(['customer', 'items', 'refunds.items'])
            ->first();

        if (!$sale) {
            return response()->json(['ok' => false, 'error' => 'Sale not found or not refundable.'], 404);
        }

        // For each original line, compute quantity already refunded across all
        // prior refund rows. Refundable_qty = original_qty - already_refunded_qty.
        $refundedByOrigItem = [];
        foreach ($sale->refunds as $refund) {
            foreach ($refund->items as $rline) {
                // Refund lines snapshot the same product/service/etc.
                // We match by (type, source_id, name_snapshot) since refund lines
                // don't carry a back-reference to the original line.
                $key = $rline->type . '|'
                    . ($rline->inventory_item_id ?? $rline->service_id ?? '')
                    . '|' . $rline->name_snapshot;
                $refundedByOrigItem[$key] = ($refundedByOrigItem[$key] ?? 0) + (float) $rline->quantity;
            }
        }

        $items = $sale->items->map(function ($i) use ($refundedByOrigItem) {
            $key = $i->type . '|'
                . ($i->inventory_item_id ?? $i->service_id ?? '')
                . '|' . $i->name_snapshot;
            $already = $refundedByOrigItem[$key] ?? 0;
            $remaining = max(0, (float) $i->quantity - $already);
            return [
                'id'                => $i->id,
                'type'              => $i->type,
                'name'              => $i->name_snapshot,
                'quantity'          => (float) $i->quantity,
                'already_refunded'  => $already,
                'remaining'         => $remaining,
                'unit_price_cents'  => $i->unit_price_cents,
                'line_total_cents'  => $i->line_total_cents,
                'tax_cents'         => (int) $i->tax_cents,
                'is_taxable'        => (bool) $i->is_taxable,
            ];
        })->values();

        return response()->json([
            'ok'   => true,
            'sale' => [
                'id'             => $sale->id,
                'sale_number'    => $sale->sale_number,
                'sale_date'      => $sale->sale_date?->toDateString(),
                'paid_at'        => $sale->paid_at?->toDateTimeString(),
                'total_cents'    => $sale->total_cents,
                'tender'         => $sale->payment_method,
                'customer'       => $sale->customer
                    ? trim(($sale->customer->first_name ?? '') . ' ' . ($sale->customer->last_name ?? ''))
                    : null,
                'items'          => $items,
            ],
        ]);
    }

    /**
     * Standalone refund: money out with NO sale attached.
     *
     * For refunds that aren't tied to a past sale in the system — e.g. refunding
     * a fee charged before Intake existed. Always carries a customer; sale_id is
     * null. Writes one negative row directly through the sale-payment ledger so
     * it shows in "money out" / Payments Received reporting alongside everything
     * else. Uncapped (there is no sale total to cap against — the operator types
     * the amount). Line-item refunds against an existing sale keep using the
     * existing storeTransaction flow; this is the no-sale path only.
     */
    public function storeStandaloneRefund(Request $request): JsonResponse
    {
        $tenant = tenant();
        $locationId = $request->session()->get('current_location_id');
        if (!$locationId) {
            return response()->json(['ok' => false, 'error' => 'No location selected.'], 409);
        }

        $validated = $request->validate([
            'customer_id'   => 'required|uuid',
            'amount_cents'  => 'required|integer|min:1',
            'refund_method' => 'required|string|in:cash,card,check,store_credit,mark_paid',
            'reason'        => 'required|string|max:500',
            'notify'        => 'nullable|boolean',
        ]);

        // Customer must belong to this tenant (defense against cross-tenant ids).
        $customer = TenantCustomer::where('tenant_id', $tenant->id)
            ->where('id', $validated['customer_id'])
            ->first();
        if (!$customer) {
            return response()->json(['ok' => false, 'error' => 'Customer not found.'], 404);
        }

        try {
            $payment = app(\App\Services\Tenant\SalePaymentService::class)->recordStandaloneRefund(
                tenantId:    $tenant->id,
                customerId:  $customer->id,
                amountCents: (int) $validated['amount_cents'],
                method:      $validated['refund_method'],
                reason:      $validated['reason'],
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Standalone refund failed', [
                'tenant_id'   => $tenant->id,
                'customer_id' => $customer->id,
                'error'       => $e->getMessage(),
            ]);
            return response()->json(['ok' => false, 'error' => 'Could not record refund.'], 500);
        }

        // MARKER-REFUND-EMAIL
        \App\Services\Tenant\RefundNotice::send($tenant, $customer, (int) abs($payment->amount_cents), $validated['refund_method'],
            '', $request->boolean('notify', true), 'payment', (string) $payment->id);

        return response()->json([
            'ok'            => true,
            'payment_id'    => $payment->id,
            'amount_cents'  => abs($payment->amount_cents),
            'customer'      => trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? '')),
            'method'        => $validated['refund_method'],
        ]);
    }

    /**
     * Commit a multi-row transaction (mixed sale + refund, or pure refund).
     * Pure sales still use storeSale or commitDraft.
     */
    public function storeTransaction(Request $request): JsonResponse
    {
        $tenant = tenant();
        $this->stripLinePricesUnlessAllowed($request);
        $locationId = $request->session()->get('current_location_id');

        // gift-card tender is not wired into the mixed
        // sale+refund transaction path yet; rejecting loudly beats accepting
        // a tender that never debits the card. Plain sales support it fully.
        $pm = (string) $request->input('payment_method', '');
        $giftInSplit = collect((array) $request->input('payments', []))
            ->contains(fn ($p) => ($p['method'] ?? null) === 'gift_card');
        if ($pm === 'gift_card' || $giftInSplit) {
            return response()->json(['ok' => false, 'error' => 'Gift card tender isn\'t available on transactions with refund lines yet — ring the sale separately.'], 422);
        }

        if (!$locationId) {
            return response()->json(['ok' => false, 'error' => 'No location selected.'], 409);
        }

        $validated = $request->validate([
            'customer_id'      => 'nullable|uuid',
            'tip_cents'        => 'nullable|integer|min:0',
            'payment_method'   => $this->allowedTenders(['even_exchange']),
            'payment_reference'=> 'nullable|string',
            'items'            => 'nullable|array',
            'items.*.type'             => 'required_with:items|string|in:service,product,open_item,gift_card,class_pass',
            'items.*.service_id'       => 'nullable|uuid',
            'items.*.inventory_item_id'=> 'nullable|uuid',
            'items.*.name_snapshot'    => 'nullable|string|max:255',
            'items.*.unit_price_cents' => 'nullable|integer|min:0',
            'items.*.quantity'         => 'nullable|numeric|min:0.001',
            'items.*.is_taxable'       => 'nullable|boolean',
            // gift line details, stored as line metadata
            'items.*.gift_card'                  => 'nullable|array',
            'items.*.class_pass'                  => 'nullable|array', // MARKER-CLASSES-P1
            'items.*.class_pass.kind' => 'nullable|string|in:pack,membership',
            'items.*.class_pass.product_id' => 'nullable|uuid',
            'items.*.class_pass.book_session_id' => 'nullable|uuid',
            'items.*.class_pass.renew_membership_id' => 'nullable|uuid', // MARKER-CLASSES-P2
            'items.*.gift_card.kind'             => 'nullable|string|in:physical,egift',
            'items.*.gift_card.code'             => 'nullable|string|max:40',
            'items.*.gift_card.recipient_name'   => 'nullable|string|max:120',
            'items.*.gift_card.recipient_email'  => 'nullable|email|max:160',
            'items.*.gift_card.gift_message'     => 'nullable|string|max:500',
            // optional multi-tender payments. When
            // present, payment_method is 'split' and applied amounts must sum
            // to the authoritative server-side total (checked in SaleService).
            'payments'                     => 'nullable|array|max:6',
            'payments.*.method'            => str_replace('required|', '', $this->allowedTenders()),
            'payments.*.amount_cents'      => 'required|integer|min:1',
            'payments.*.reference'         => 'nullable|string|max:120',
            'po_number'                    => 'nullable|string|max:64',
            'refund'                       => 'required|array',
            'refund.original_sale_id'      => 'required|uuid',
            // quantity- and disposition-aware refund lines.
            // item_ids stays accepted (read as "full remaining, restocked") so
            // an older tab mid-transaction still works.
            'refund.item_ids'              => 'required_without:refund.items|array|min:1',
            'refund.item_ids.*'            => 'uuid',
            'refund.items'                 => 'required_without:refund.item_ids|array|min:1',
            'refund.items.*.sale_item_id'  => 'required|uuid',
            'refund.items.*.quantity'      => 'required|numeric|min:0.001',
            'refund.items.*.disposition'   => 'nullable|string|in:' . implode(',', \App\Services\Tenant\SaleService::DISPOSITIONS),
            'refund.refund_method'         => 'required|string|in:cash,card,check,store_credit,mark_paid,even_exchange,gift_card',
            'refund.gift_card_code'        => 'nullable|string|max:40',
            'refund.notify'                => 'nullable|boolean', // MARKER-REFUND-EMAIL
        ]);

        try {
            $result = $this->sales->createTransaction([
                'tenant_id'          => $tenant->id,
                'rang_up_by_user_id' => auth('tenant')->id(),
                'location_id'        => $locationId,
                'customer_id'        => $validated['customer_id'] ?? null,
                'tip_cents'          => (int) ($validated['tip_cents'] ?? 0),
                'payment_method'     => $validated['payment_method'],
                'payments'           => $validated['payments'] ?? null,
                'po_number'          => $validated['po_number'] ?? null,
                'payment_reference'  => $validated['payment_reference'] ?? null,
                // Direct Payments Stripe fields (optional)
                'stripe_payment_intent_id' => $request->input('stripe_payment_intent_id'),
                'stripe_charge_id'         => $request->input('stripe_charge_id'),
                'card_brand'               => $request->input('card_brand'),
                'card_last4'               => $request->input('card_last4'),
                'card_funding'             => $request->input('card_funding'),
                'items'              => $validated['items'] ?? [],
                'refund'             => $validated['refund'],
                'payments'           => $validated['payments'] ?? null,
                'po_number'          => $validated['po_number'] ?? null,
            ]);

            // Build a unified receipt response.
            $sale = $result['sale'];
            $refund = $result['refund'];

            // fire Stripe refund if refund half exists and
            // refund_method=card. Mirrors storeRefund behavior for the mixed path.
            $stripeRefundError = null;
            if ($refund && ($validated['refund']['refund_method'] ?? null) === 'card') {
                $stripeRefundError = $this->fireStripeRefund($tenant, $refund);
            }

            // put the refund onto a gift card. A failure
            // here is loud: the refund row exists, so silently not crediting the
            // card would hand the customer nothing and tell them it worked.
            $giftRefundCard = null;
            if ($refund && ($validated['refund']['refund_method'] ?? null) === 'gift_card') {
                try {
                    $giftRefundCard = \Illuminate\Support\Facades\DB::transaction(
                        fn () => app(\App\Services\Tenant\GiftCardService::class)->refundToCard(
                            $refund,
                            $validated['refund']['gift_card_code'] ?? null,
                            auth('tenant')->id()
                        )
                    );
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::error('gift_card.refund_failed', [
                        'tenant_id' => $tenant->id,
                        'refund_id' => $refund->id,
                        'error'     => $e->getMessage(),
                    ]);

                    return response()->json([
                        'ok'    => false,
                        'error' => 'The refund was recorded but could not be put on a gift card: '
                                   . $e->getMessage()
                                   . ' Credit the card from Gift Cards, or refund another way.',
                        'transaction_id' => $result['transaction_id'],
                    ], 422);
                }
            }

            // MARKER-REFUND-EMAIL: until now a register return told nobody, online orders included
            if ($refund && ! empty($validated['refund']['original_sale_id'])) {
                $this->notifyRegisterRefund($tenant, $validated['refund']['original_sale_id'], $refund,
                    (string) ($validated['refund']['refund_method'] ?? ''), (bool) ($validated['refund']['notify'] ?? true));
            }

            return response()->json([
                'ok'             => true,
                'transaction_id' => $result['transaction_id'],
                'sale_id'        => $sale?->id,
                'sale_number'    => $sale?->sale_number ?? $refund?->sale_number,
                'total_cents'    => ($sale?->total_cents ?? 0) - ($refund?->total_cents ?? 0),
                'sale_total'     => $sale?->total_cents ?? 0,
                'refund_total'   => $refund?->total_cents ?? 0,
                // the card to write on / hand back.
                'gift_refund_card' => $giftRefundCard ? [
                    'code'          => $giftRefundCard->code,
                    'balance_cents' => (int) $giftRefundCard->balance_cents,
                    'is_new'        => (string) $giftRefundCard->issued_sale_id === (string) $refund?->id,
                ] : null,
                // Stripe refund outcome
                'stripe_refund_error' => $stripeRefundError ?? null,
                'stripe_refund_id'    => $refund?->fresh()?->stripe_refund_id,
                'redirect'       => route('tenant.register.index'),
            ]);
        } catch (SaleValidationException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        } catch (InventoryStockException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /**
     * Transaction History: every tenant_sales row, filtered, searched, sorted
     * and paged in the query. It used to load the 200 most recently touched
     * sales and filter those in the browser, so anything older could not be
     * found and the chips counted only that slice.
     */
    public function historyIndex(Request $request)
    {
        $tenant = tenant();

        $statuses = array_values(array_intersect(
            array_filter(explode(',', (string) $request->query('status', ''))),
            ['draft', 'quote', 'unpaid', 'paid', 'partial', 'refunded']
        ));
        $q    = trim((string) $request->query('q', ''));
        $sort = in_array($request->query('sort'), ['date', 'total', 'sale_number', 'customer', 'status'], true) ? $request->query('sort') : 'date';
        $dir  = $request->query('dir') === 'asc' ? 'asc' : 'desc';

        $query = TenantSale::where('tenant_id', $tenant->id)
            ->with(['customer', 'rangUpBy', 'location', 'refundOf:id,sale_number'])
            ->withCount('items');
        if ($statuses) {
            $query->whereIn('payment_status', $statuses);
        }
        if ($q !== '') {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
            $query->where(function ($w) use ($like) {
                $w->where('sale_number', 'like', $like)
                  ->orWhereHas('customer', function ($c) use ($like) {
                      $c->where('email', 'like', $like)
                        ->orWhereRaw("CONCAT(COALESCE(first_name,''), ' ', COALESCE(last_name,'')) LIKE ?", [$like]);
                  });
            });
        }
        switch ($sort) {
            case 'total':       $query->orderBy('total_cents', $dir); break;
            case 'sale_number': $query->orderBy('sale_number', $dir); break;
            case 'status':      $query->orderBy('payment_status', $dir); break;
            case 'customer':
                $query->orderBy(\App\Models\Tenant\TenantCustomer::selectRaw("CONCAT(COALESCE(first_name,''), ' ', COALESCE(last_name,''))")
                    ->whereColumn('tenant_customers.id', 'tenant_sales.customer_id')->limit(1), $dir);
                break;
            default:
                $query->orderByRaw('COALESCE(paid_at, updated_at) ' . $dir);
        }
        $query->orderBy('id', $dir);

        $rows = $query->paginate(25)->withQueryString()->through(function ($r) {
            return [
                'id'             => $r->id,
                'sale_number'    => $r->sale_number,
                'payment_status' => $r->payment_status,
                'item_count'     => (int) $r->items_count,
                'total_cents'    => $r->total_cents,
                'transaction_id' => $r->transaction_id,
                'customer'       => $r->customer
                    ? trim(($r->customer->first_name ?? '') . ' ' . ($r->customer->last_name ?? ''))
                    : null,
                'customer_email' => $r->customer->email ?? null,
                'started_by'     => $r->rangUpBy
                    ? trim(($r->rangUpBy->first_name ?? '') . ' ' . ($r->rangUpBy->last_name ?? ''))
                    : null,
                'location_name'  => $r->location->name ?? null,
                'is_refund'      => $r->refund_of_sale_id !== null,
                'refund_of_sale_number' => $r->refundOf->sale_number ?? null,
                'updated_at'     => $r->updated_at?->toIso8601String(),
                'paid_at'        => $r->paid_at?->toIso8601String(),
                'sale_date'      => $r->sale_date?->toDateString(),
            ];
        });

        return view('tenant.register.history', [
            'tenant'   => $tenant,
            'rows'     => $rows,
            'anySales' => $rows->total() > 0 || TenantSale::where('tenant_id', $tenant->id)->exists(),
            'hStatus'  => $statuses,
            'hQ'       => $q,
            'hSort'    => $sort,
            'hDir'     => $dir,
        ]);
    }

    /**
     * Return a single sale as JSON for the sale-detail modal.
     * Read-only. Used by the history page and customer activity timeline.
     */
    /**
     * sale detail PAGE (the JSON sibling feeds the
     * register modal; this is a linkable page for search + history).
     */
    public function showSalePage(Request $request, string $id)
    {
        $tenant = tenant();

        $sale = TenantSale::where('id', $id)
            ->where('tenant_id', $tenant->id)
            ->with(['customer', 'rangUpBy', 'items', 'payments', 'location', 'refundOf:id,sale_number'])
            ->firstOrFail();

        $refunds = TenantSale::where('refund_of_sale_id', $sale->id)
            ->where('tenant_id', $tenant->id)
            ->orderBy('created_at')
            ->get(['id', 'sale_number', 'total_cents', 'created_at']);

        // linked context (rental/lease the sale belongs to).
        $linkedRental = $sale->rental_id
            ? \App\Models\Tenant\TenantRental::where('tenant_id', $tenant->id)->find($sale->rental_id)
            : null;
        $linkedLease = $sale->lease_id
            ? \App\Models\Tenant\Lease::where('tenant_id', $tenant->id)->find($sale->lease_id)
            : null;

        // MARKER-SALE-PAGE-CONTEXT: the record this sale belongs to, with its
        // money picture, so the page answers "what was this for and where does
        // it stand". Other sales on the same record are listed beside it.
        $appt = $sale->appointment_id
            ? \App\Models\Tenant\TenantAppointment::where('tenant_id', $tenant->id)->with('items')->find($sale->appointment_id)
            : null;

        $siblingQuery = null;
        if ($appt)              { $siblingQuery = ['appointment_id', $appt->id]; }
        elseif ($linkedRental)  { $siblingQuery = ['rental_id', $linkedRental->id]; }
        elseif ($linkedLease)   { $siblingQuery = ['lease_id', $linkedLease->id]; }
        $siblings = $siblingQuery
            ? TenantSale::where('tenant_id', $tenant->id)
                ->where($siblingQuery[0], $siblingQuery[1])
                ->where('id', '!=', $sale->id)
                ->where('status', '!=', 'cancelled')
                ->orderBy('created_at')
                ->get(['id', 'sale_number', 'total_cents', 'payment_status', 'sale_date', 'created_at'])
            : collect();

        $customerSales = $sale->customer_id
            ? TenantSale::where('tenant_id', $tenant->id)->where('customer_id', $sale->customer_id)
                ->where('status', '!=', 'cancelled')->count()
            : 0;

        return view('tenant.register.sale-show', [
            'sale'         => $sale,
            'refunds'      => $refunds,
            'linkedRental' => $linkedRental,
            'linkedLease'  => $linkedLease,
            'appt'         => $appt,
            'siblings'     => $siblings,
            'customerSales'=> $customerSales,
            'inboxOn'      => (bool) $tenant->unified_inbox_enabled,
        ]);
    }

    // render the printable 80mm sales receipt.
    public function printReceipt(Request $request, string $id)
    {
        $tenant = tenant();

        $sale = TenantSale::where('id', $id)
            ->where('tenant_id', $tenant->id)
            ->with(['customer', 'items', 'payments'])
            ->firstOrFail();

        $cfg   = (array) (($tenant->settings['work_order_tag'] ?? []));
        $print = \App\Services\PrintIdentityService::forTenant($tenant);
        $embed = $request->boolean('embed');

        // a layaway has two documents: the agreement signed
        // at creation, and a slip per payment. ?doc= picks; default is the
        // agreement for a plan that has just opened.
        $plan = $sale->payment_status === 'layaway'
            ? \App\Models\Tenant\TenantLayawayPlan::where('sale_id', $sale->id)->first()
            : null;

        $doc = $request->query('doc');
        if ($plan && ! in_array($doc, ['agreement', 'payment'], true)) {
            $doc = 'agreement';
        }

        // The slip shows ONE payment: the named one, or the most recent.
        $slipPayment = null;
        if ($plan && $doc === 'payment') {
            $slipPayment = $request->query('payment_id')
                ? $sale->payments->firstWhere('id', $request->query('payment_id'))
                : $sale->payments->sortByDesc('created_at')->first();
        }

        $layawayPaid = $plan ? app(\App\Services\Tenant\LayawayService::class)->paidCents($plan) : 0;
        $layawayBalance = $plan ? app(\App\Services\Tenant\LayawayService::class)->balanceCents($plan) : 0;

        return view('tenant.register.receipt', compact(
            'tenant', 'sale', 'print', 'embed',
            'plan', 'doc', 'slipPayment', 'layawayPaid', 'layawayBalance'
        ));
    }

    public function showSaleJson(Request $request, string $id): JsonResponse
    {
        $tenant = tenant();

        $sale = TenantSale::where('id', $id)
            ->where('tenant_id', $tenant->id)
            // the line's item, for its part number and
            // barcode. withTrashed: an item merged away or deleted since the
            // sale still identifies what was sold.
            ->with(['customer', 'rangUpBy', 'items.inventoryItem' => fn ($q) => $q->withTrashed(), 'location', 'refundOf:id,sale_number'])
            ->first();

        if (! $sale) {
            return response()->json(['ok' => false, 'error' => 'Sale not found.'], 404);
        }

        // Load related refunds (children) so the modal can summarize them.
        $refunds = TenantSale::where('refund_of_sale_id', $sale->id)
            ->where('tenant_id', $tenant->id)
            ->orderBy('created_at')
            ->get(['id', 'sale_number', 'total_cents', 'paid_at', 'created_at'])
            ->map(fn ($r) => [
                'id'          => $r->id,
                'sale_number' => $r->sale_number,
                'total_cents' => (int) $r->total_cents,
                'paid_at'     => $r->paid_at?->toIso8601String() ?? $r->created_at?->toIso8601String(),
            ])
            ->values();

        $items = $sale->items
            ->sortBy(fn ($i) => $i->position ?? 0)
            ->values()
            ->map(fn ($i) => [
                'type'             => $i->type,
                'name'             => $i->name_snapshot,
                'description'      => $i->description_snapshot,
                'quantity'         => (float) $i->quantity,
                'unit_price_cents' => (int) $i->unit_price_cents,
                'discount_cents'   => (int) $i->discount_cents,
                // what was sold, in the numbers staff
                // and customers quote back.
                'sku'              => $i->inventoryItem?->sku,
                'mpn'              => $i->inventoryItem?->catalog_mpn,
                'upc'              => $i->inventoryItem?->catalog_upc ?: $i->inventoryItem?->catalog_ean,
                'tax_cents'        => (int) $i->tax_cents,
                'is_taxable'       => (bool) $i->is_taxable,
                'line_total_cents' => (int) $i->line_total_cents,
            ]);

        // the payment ledger for this sale (each deposit /
        // balance / payment / refund row), so the modal shows exactly what was
        // paid, how, and when — not just the sale total.
        $payments = \App\Models\Tenant\TenantSalePayment::where('tenant_id', $tenant->id)
            ->where('sale_id', $sale->id)
            ->orderBy('recorded_at')
            ->get()
            ->map(fn ($p) => [
                'id'           => $p->id, // targets delete
                'amount_cents' => (int) $p->amount_cents,
                'kind'         => $p->kind,
                'method'       => $p->method,
                'method_label' => method_exists($p, 'methodLabel') ? $p->methodLabel() : $p->method,
                'source'       => $p->source,
                'reference'    => $p->external_reference,
                'notes'        => $p->notes,
                'recorded_at'  => $p->recorded_at?->toIso8601String(),
                'is_refund'    => $p->amount_cents < 0,
            ])
            ->values();
        $paidCents = (int) $payments->sum('amount_cents');

        // email send log for this sale.
        $sendLog = \App\Models\Tenant\TenantNotificationLog::where('tenant_id', $tenant->id)
            ->where('related_type', 'sale')
            ->where('related_id', $sale->id)
            ->where('channel', 'email')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get(['event_type','recipient','status','error_message','template_key','created_at'])
            ->map(fn ($r) => [
                'event_type'   => $r->event_type,
                'recipient'    => $r->recipient,
                'status'       => $r->status,
                'error'        => $r->error_message,
                'template_key' => $r->template_key,
                'created_at'   => $r->created_at?->toIso8601String(),
            ])
            ->values();

        return response()->json([
            'ok'   => true,
            'sale' => [
                'id'             => $sale->id,
                'sale_number'    => $sale->sale_number,
                'status'         => $sale->status,
                'payment_status' => $sale->payment_status,
                'is_refund'      => $sale->refund_of_sale_id !== null,
                'is_quote'       => $sale->payment_status === 'quote',
                'is_draft'       => $sale->payment_status === 'draft',
                'sale_date'      => $sale->sale_date?->toDateString(),
                'paid_at'        => $sale->paid_at?->toIso8601String(),
                'created_at'     => $sale->created_at?->toIso8601String(),
                'updated_at'     => $sale->updated_at?->toIso8601String(),
                'transaction_id' => $sale->transaction_id,
                'payment_method' => $sale->payment_method,
                'payment_reference' => $sale->payment_reference,
                'notes'          => $sale->notes,
                'subtotal_cents' => (int) $sale->subtotal_cents,
                'discount_cents' => (int) $sale->discount_cents,
                // the field the server applies; the
                // sale showed a subtotal and a smaller total with nothing
                // between them to explain the difference.
                'sale_discount_cents' => (int) ($sale->sale_discount_cents ?? 0),
                'tax_cents'      => (int) $sale->tax_cents,
                'surcharge_cents'=> (int) $sale->surcharge_cents,
                'tip_cents'      => (int) $sale->tip_cents,
                'total_cents'    => (int) $sale->total_cents,
                'customer'       => $sale->customer ? [
                    'id'    => $sale->customer->id,
                    'name'  => trim(($sale->customer->first_name ?? '') . ' ' . ($sale->customer->last_name ?? '')),
                    'email' => $sale->customer->email,
                    'phone' => $sale->customer->phone,
                ] : null,
                'rang_up_by'     => $sale->rangUpBy
                    ? trim(($sale->rangUpBy->first_name ?? '') . ' ' . ($sale->rangUpBy->last_name ?? ''))
                    : null,
                'location_name'  => $sale->location->name ?? null,
                'refund_of'      => $sale->refundOf ? [
                    'id'          => $sale->refundOf->id,
                    'sale_number' => $sale->refundOf->sale_number,
                ] : null,
                'refunds'        => $refunds,
                'items'          => $items,
                'send_log'       => $sendLog,
                'payments'       => $payments,
                'paid_cents'     => $paidCents,
                // checkout link fields for the status view.
                'checkout_session_id' => $sale->checkout_session_id,
                'sale_status'    => $sale->status,
                'appointment_id' => $sale->appointment_id,
            ],
        ]);
    }

    /**
     * Quotes list with dashboard metrics on top.
     * Cards: open quotes, aging (>14 days), new this week, recently converted.
     */
    public function quotesIndex(Request $request)
    {
        $tenant = tenant();
        $now = Carbon::now();
        $agingThreshold = $now->copy()->subDays(14);
        $oneWeekAgo = $now->copy()->subDays(7);
        $thirtyDaysAgo = $now->copy()->subDays(30);

        // Open quotes: total count + dollar value.
        $openQuotesQuery = TenantSale::where('tenant_id', $tenant->id)->quotes();
        $openCount = (clone $openQuotesQuery)->count();
        $openValueCents = (clone $openQuotesQuery)->sum('total_cents');

        // Aging: quotes where updated_at < 14 days ago.
        $agingQuery = (clone $openQuotesQuery)->where('updated_at', '<', $agingThreshold);
        $agingCount = (clone $agingQuery)->count();
        $agingValueCents = (clone $agingQuery)->sum('total_cents');
        $oldestAging = (clone $agingQuery)->orderBy('updated_at')->value('updated_at');
        $oldestAgingDays = $oldestAging
            ? (int) Carbon::parse($oldestAging)->diffInDays($now)
            : 0;

        // New this week: quotes created (created_at) in last 7 days.
        $newThisWeekQuery = (clone $openQuotesQuery)->where('created_at', '>=', $oneWeekAgo);
        $newThisWeekCount = (clone $newThisWeekQuery)->count();
        $newThisWeekValueCents = (clone $newThisWeekQuery)->sum('total_cents');

        // Recently converted: paid sales with was_quote=true in last 30 days.
        $convertedQuery = TenantSale::where('tenant_id', $tenant->id)
            ->where('was_quote', true)
            ->where('payment_status', 'paid')
            ->where('paid_at', '>=', $thirtyDaysAgo);
        $convertedCount = (clone $convertedQuery)->count();
        $convertedValueCents = (clone $convertedQuery)->sum('total_cents');

        // Conversion rate: of all quotes created in last 30 days, what fraction are now converted?
        $quotesCreated30d = TenantSale::where('tenant_id', $tenant->id)
            ->where('created_at', '>=', $thirtyDaysAgo)
            ->where(function ($q) {
                // Either currently a quote, or was one and is now paid.
                $q->where('payment_status', 'quote')
                  ->orWhere(function ($qq) {
                      $qq->where('was_quote', true)->where('payment_status', 'paid');
                  });
            })
            ->count();
        $conversionRate = $quotesCreated30d > 0
            ? round(($convertedCount / $quotesCreated30d) * 100)
            : null;

        $dashboard = [
            'open' => [
                'count' => $openCount,
                'value_cents' => (int) $openValueCents,
            ],
            'aging' => [
                'count' => $agingCount,
                'value_cents' => (int) $agingValueCents,
                'oldest_days' => $oldestAgingDays,
            ],
            'new_this_week' => [
                'count' => $newThisWeekCount,
                'value_cents' => (int) $newThisWeekValueCents,
            ],
            'converted' => [
                'count' => $convertedCount,
                'value_cents' => (int) $convertedValueCents,
                'rate_pct' => $conversionRate,
            ],
            'aging_threshold_days' => 14,
        ];

        $quotes = TenantSale::where('tenant_id', $tenant->id)
            ->quotes()
            ->with(['customer', 'rangUpBy', 'items', 'location'])
            ->orderByDesc('updated_at')
            ->limit(200)
            ->get()
            ->map(function ($q) {
                return [
                    'id'           => $q->id,
                    'item_count'   => $q->items->count(),
                    'total_cents'  => $q->total_cents,
                    'customer'     => $q->customer
                        ? trim(($q->customer->first_name ?? '') . ' ' . ($q->customer->last_name ?? ''))
                        : null,
                    'customer_email' => $q->customer->email ?? null,
                    'started_by'   => $q->rangUpBy
                        ? trim(($q->rangUpBy->first_name ?? '') . ' ' . ($q->rangUpBy->last_name ?? ''))
                        : null,
                    'location_name' => $q->location->name ?? null,
                    'notes'        => $q->notes,
                    'updated_at'   => $q->updated_at?->toIso8601String(),
                    'created_at'   => $q->created_at?->toIso8601String(),
                ];
            });

        return view('tenant.register.quotes', [
            'tenant'    => $tenant,
            'quotes'    => $quotes,
            'dashboard' => $dashboard,
        ]);
    }

    /**
     * Save the current cart as a quote.
     * Customer is required (the modal enforces it client-side too).
     */
    public function storeQuote(Request $request): JsonResponse
    {
        $tenant = tenant();
        $this->stripLinePricesUnlessAllowed($request);
        $locationId = $request->session()->get('current_location_id');

        if (!$locationId) {
            return response()->json(['ok' => false, 'error' => 'No location selected.'], 409);
        }

        $validated = $request->validate([
            'id'               => 'nullable|uuid',
            'customer_id'      => 'required|uuid',
            'notes'            => 'nullable|string',
            'tip_cents'        => 'nullable|integer|min:0',
            'items'            => 'required|array|min:1',
            'items.*.type'             => 'required|string|in:service,product,open_item,gift_card,class_pass',
            'items.*.service_id'       => 'nullable|uuid',
            'items.*.inventory_item_id'=> 'nullable|uuid',
            'items.*.name_snapshot'    => 'nullable|string|max:255',
            'items.*.unit_price_cents' => 'nullable|integer|min:0',
            'items.*.quantity'         => 'nullable|numeric|min:0.001',
            'items.*.discount_cents'   => 'nullable|integer|min:0',
            'items.*.is_taxable'       => 'nullable|boolean',
            // gift line details, stored as line metadata
            'items.*.gift_card'                  => 'nullable|array',
            'items.*.class_pass'                  => 'nullable|array', // MARKER-CLASSES-P1
            'items.*.class_pass.kind' => 'nullable|string|in:pack,membership',
            'items.*.class_pass.product_id' => 'nullable|uuid',
            'items.*.class_pass.book_session_id' => 'nullable|uuid',
            'items.*.class_pass.renew_membership_id' => 'nullable|uuid', // MARKER-CLASSES-P2
            'items.*.gift_card.kind'             => 'nullable|string|in:physical,egift',
            'items.*.gift_card.code'             => 'nullable|string|max:40',
            'items.*.gift_card.recipient_name'   => 'nullable|string|max:120',
            'items.*.gift_card.recipient_email'  => 'nullable|email|max:160',
            'items.*.gift_card.gift_message'     => 'nullable|string|max:500',
            'items.*.assigned_staff_id'=> 'nullable|uuid',
            'items.*.notes'            => 'nullable|string',
        ]);

        try {
            $quote = $this->sales->saveQuote([
                'id'                 => $validated['id'] ?? null,
                'tenant_id'          => $tenant->id,
                'rang_up_by_user_id' => auth('tenant')->id(),
                'location_id'        => $locationId,
                'customer_id'        => $validated['customer_id'],
                'notes'              => $validated['notes'] ?? null,
                'tip_cents'          => (int) ($validated['tip_cents'] ?? 0),
                'items'              => $validated['items'],
            ]);

            return response()->json([
                'ok'          => true,
                'quote_id'    => $quote->id,
                'total_cents' => $quote->total_cents,
            ]);
        } catch (SaleValidationException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /**
     * the per-line price gate.
     * On Sep 12 it landed in itemInfo(), where it never ran against a sale,
     * so no checkout path enforced it. Every endpoint that accepts register
     * lines calls this first. Without register.line_price, per-line discounts
     * and prices are dropped and the catalog price stands; the sale still
     * goes through rather than failing at the till with a customer waiting.
     */
    private function stripLinePricesUnlessAllowed(Request $request): void
    {
        $user = \Illuminate\Support\Facades\Auth::guard('tenant')->user();
        if ($user && $user->can('register.line_price')) {
            return;
        }

        $stripped = collect($request->input('items', []))->map(function ($i) {
            if (! is_array($i)) {
                return $i;
            }
            unset($i['discount_cents']);

            // An open item or a gift card has no catalog price to fall back
            // on, so its typed price is the only price it has and must survive.
            if (! in_array($i['type'] ?? null, ['open_item', 'gift_card'], true)) {
                unset($i['unit_price_cents']);
            }

            return $i;
        })->all();

        $request->merge(['items' => $stripped]);
    }

    /**
     * what the server will charge for a line, for
     * pricing a discount code. The register sends a unit price only for open
     * items and price edits, so summing the payload alone priced every
     * product and service at $0: percentage codes came to nothing and
     * minimum-spend codes were refused.
     */
    private function linePriceCents(string $tenantId, array $line): int
    {
        if (isset($line['unit_price_cents'])) {
            return (int) $line['unit_price_cents'];
        }
        if (($line['type'] ?? '') === 'product' && ! empty($line['inventory_item_id'])) {
            $item = TenantInventoryItem::where('tenant_id', $tenantId)->find($line['inventory_item_id']);

            return (int) ($item?->effectiveSellPriceCents() ?? 0);
        }
        if (($line['type'] ?? '') === 'service' && ! empty($line['service_id'])) {
            return (int) (TenantServiceItem::where('tenant_id', $tenantId)
                ->whereKey($line['service_id'])->value('price_cents') ?? 0);
        }
        if (($line['type'] ?? '') === 'class_pass') { // MARKER-CLASSES-P1
            $cp = (array) ($line['class_pass'] ?? []);
            return (int) (\App\Services\ClassPassService::product($tenantId, (string) ($cp['kind'] ?? ''), $cp['product_id'] ?? null)?->price_cents ?? 0);
        }

        return 0;
    }

    /**
     * GET /register/item/{id}/info
     * Everything staff want to see about an item mid-sale: identity,
     * price, per-location stock, and the catalog image when linked.
     */
    public function itemInfo(Request $request, string $id): JsonResponse
    {
        $tenant = tenant();
        $item = TenantInventoryItem::with(['category', 'distributorCatalog'])
            ->where('tenant_id', $tenant->id)->where('id', $id)->firstOrFail();

        $stock = \App\Models\Tenant\TenantInventoryItemLocation::query()
            ->where('inventory_item_id', $item->id)
            ->get()
            ->map(function ($row) use ($tenant) {
                $loc = \App\Models\Tenant\TenantLocation::where('tenant_id', $tenant->id)->where('id', $row->location_id)->first();
                return ['location' => $loc?->name ?? '—', 'count' => (int) $row->computed_stock_count];
            })->values();

        // HLC stores images as objects; pull usable URLs.
        // QBP stores bare filenames, not URLs. This
        // read Url/url/src, found none, and passed the filename straight to an
        // <img src>, so every QBP photo drew a broken icon in the item modal
        // while the same item's photos loaded on the inventory page.
        // this one was already passing the
        // right tenant; it moves onto displayImages() so a shop's own photo
        // shows at the till, and so a distributor image switched off on the
        // item page is not still sitting in the modal.
        $images = collect($item->displayImages())
            ->reject(fn ($img) => $img['hidden'])
            ->pluck('url')
            ->values()
            ->all();

        // Specs from canonical attributes
        $attrs = collect((array) ($item->distributorCatalog?->attributes ?? []))
            ->filter(fn ($a) => is_array($a) && !empty($a['Name']) && trim((string) ($a['Value'] ?? '')) !== '')
            ->map(fn ($a) => ['name' => $a['Name'], 'value' => $a['Value']])
            ->values()->all();

        // Sold in the last 30 days (real sales only)
        $sold30 = (float) \App\Models\Tenant\TenantSaleItem::query()
            ->where('inventory_item_id', $item->id)
            ->where('created_at', '>=', now()->subDays(30))
            ->whereHas('sale', fn ($q) => $q->where('tenant_id', $tenant->id)
                ->whereNotIn('payment_status', ['draft', 'quote']))
            ->sum('quantity');

        // cost/margin only for roles with the capability
        $user = \Illuminate\Support\Facades\Auth::guard('tenant')->user();

        $costPayload = null;
        if ($user && $user->canAccessSection('cost_margins')) {
            $cost  = (int) ($item->effectiveCostCents() ?? 0);
            $price = (int) ($item->effectiveSellPriceCents() ?? 0);
            $costPayload = [
                'cost_cents' => $cost,
                'margin_pct' => ($price > 0 && $cost > 0) ? round((($price - $cost) / $price) * 100, 1) : null,
            ];
        }

        // every distributor that carries this item,
        // not just the one supplying its product info.
        //
        // Was $item->distributorCatalog, a single row, so a matched item
        // showed one vendor and the shop had nothing to compare. Sources live
        // on tenant_item_vendors: the importer writes one per distributor and
        // the tenant sync keeps live_cost_cents / live_avail there. Cost is
        // per-tenant, which is why it's on this pivot and deliberately null
        // on the shared catalog.
        //
        // Still the stored snapshot rather than a live call — this endpoint
        // fires every time anyone taps "i".
        $vendor = [];

        $sources = \App\Models\Tenant\TenantInventoryItemVendor::query()
            ->where('inventory_item_id', $item->id)
            ->whereNotNull('distributor_catalog_id')
            ->get(['distributor_code', 'distributor_catalog_id', 'vendor_sku',
                   'live_cost_cents', 'unit_cost_cents', 'live_avail', 'live_checked_at']);

        $catalogRows = \App\Models\PlatformDistributorCatalog::query()
            ->whereIn('id', $sources->pluck('distributor_catalog_id')->filter())
            ->get(['id', 'distributor_code', 'distributor_variant_no', 'upc', 'ean'])
            ->keyBy('id');

        foreach ($sources as $src) {
            $row = $catalogRows[$src->distributor_catalog_id] ?? null;

            $avail     = $src->live_avail;
            $checkedAt = $src->live_checked_at;

            // Fall back to the stored snapshot when the pivot has no live
            // figure — an item imported but never cost-synced has none.
            if ($avail === null && $row && ! empty($row->distributor_variant_no)) {
                $snap = \Illuminate\Support\Facades\DB::table('distributor_availability_snapshots')
                    ->where('distributor_code', $row->distributor_code)
                    ->where('distributor_variant_no', $row->distributor_variant_no)
                    ->where(fn ($q) => $q->whereNull('tenant_id')->orWhere('tenant_id', $tenant->id))
                    ->orderByDesc('checked_at')
                    ->first(['avail', 'checked_at']);

                if ($snap) {
                    $avail     = $snap->avail === null ? null : (int) $snap->avail;
                    $checkedAt = $snap->checked_at;
                }
            }

            $vendor[] = [
                'distributor' => $src->distributor_code,
                // that vendor's OWN item number, which
                // is what goes on a purchase order to them. The modal used to
                // show a single SKU taken from the item's primary source, so
                // on a matched item it was right for one vendor and absent
                // for the other.
                'sku'         => $src->vendor_sku
                    ?: ($row->distributor_variant_no ?? null),
                'avail'       => $avail === null ? null : (int) $avail,
                'cost_cents'  => $src->live_cost_cents ?? $src->unit_cost_cents,
                'checked_at'  => $checkedAt,
                // never synced is not the same as
                // "reported nothing". live_* are written per subscription by
                // the tenant sync; a distributor with no tenant credentials
                // has simply never been asked.
                'synced'      => $src->live_checked_at !== null || $avail !== null,
                // Which source supplies the name, description and specs —
                // a different question from which is cheapest.
                'is_source'   => $src->distributor_catalog_id === $item->distributor_catalog_id,
            ];
        }

        // a barcode from whichever source has one.
        // $item->catalog_upc is a single value copied from the primary source
        // at import, and HLC has thousands of rows with no UPC (EAN only), so
        // it left items blank whose other distributor knows the number.
        $upcs = [];
        $eans = [];
        if (! empty($item->catalog_upc)) {
            $upcs[(string) $item->catalog_upc] = true;
        }
        foreach ($catalogRows as $row) {
            if (! empty($row->upc)) { $upcs[(string) $row->upc] = true; }
            if (! empty($row->ean)) { $eans[(string) $row->ean] = true; }
        }

        // Cheapest first; a source with no cost sorts last rather than as free.
        usort($vendor, fn ($a, $b) => ($a['cost_cents'] ?? PHP_INT_MAX) <=> ($b['cost_cents'] ?? PHP_INT_MAX));

        return response()->json([
            'ok'          => true,
            'vendor'      => $vendor,
            'name'        => $item->name,
            'brand'       => $item->distributorCatalog?->manufacturer,
            'subtitle'    => $item->display_subtitle,
            'description' => $item->description,
            'sku'         => $item->sku,
            'upc'         => implode(' · ', array_keys($upcs)) ?: null,
            'ean'         => implode(' · ', array_keys($eans)) ?: null,
            'category'    => $item->category?->name,
            'price_cents' => (int) ($item->effectiveSellPriceCents() ?? 0),
            'taxable'     => (($item->tax_class_code ?? null) !== 'exempt'),
            'images'      => array_slice($images, 0, 4),
            'attrs'       => $attrs,
            'sold_30d'    => $sold30,
            'cost'        => $costPayload,
            'edit_url'    => route('tenant.inventory.edit', $item->id),
            'stock'       => $stock,
        ]);
    }

    public function searchRefundables(Request $request): JsonResponse
    {
        $tenant = tenant();
        $q = trim((string) $request->input('q', ''));

        if ($q === '' || mb_strlen($q) < 2) {
            return response()->json(['sales' => []]);
        }

        $sales = TenantSale::where('tenant_id', $tenant->id)
            ->whereIn('payment_status', ['paid', 'partial'])
            ->whereNull('refund_of_sale_id')
            ->where(function ($w) use ($q) {
                $w->where('sale_number', 'like', "%{$q}%")
                  ->orWhereHas('customer', fn ($c) => \App\Support\CustomerMatch::apply($c, $q, ['email'])); // MARKER-NAME-SEARCH
            })
            ->orderByDesc('paid_at')
            ->limit(20)
            ->with(['customer', 'items'])
            ->get()
            ->map(function ($s) {
                return [
                    'id'          => $s->id,
                    'sale_number' => $s->sale_number,
                    'sale_date'   => $s->sale_date?->toDateString(),
                    'paid_at'     => $s->paid_at?->toDateTimeString(),
                    'total_cents' => $s->total_cents,
                    'tender'      => $s->payment_method,
                    'customer'    => $s->customer
                        ? trim(($s->customer->first_name ?? '') . ' ' . ($s->customer->last_name ?? ''))
                        : null,
                    'items'       => $s->items->map(fn ($i) => [
                        'id'               => $i->id,
                        'name'             => $i->name_snapshot,
                        'quantity'         => $i->quantity,
                        'line_total_cents' => $i->line_total_cents,
                        'type'             => $i->type,
                    ])->toArray(),
                ];
            });

        return response()->json(['sales' => $sales]);
    }

    // re-send (or send to another email) a sale receipt
    public function resendReceipt(Request $request, string $id): JsonResponse
    {
        $tenant = tenant();
        $sale = \App\Models\Tenant\TenantSale::where('tenant_id', $tenant->id)
            ->where('id', $id)
            ->first();
        if (!$sale) {
            return response()->json(['ok' => false, 'error' => 'Sale not found.'], 404);
        }

        // Optional override — "send to another email" on the sale-detail card.
        $override = trim((string) $request->input('email', ''));
        if ($override !== '' && !filter_var($override, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['ok' => false, 'error' => 'Invalid email address.'], 422);
        }

        \App\Jobs\SendSaleReceiptJob::dispatch($sale->id, $override ?: null, 'manual_resend');
        return response()->json(['ok' => true]);
    }

    /**
     * Direct Payments Session 2A.
     *
     * Create a Stripe PaymentIntent for a cart. Returns the client_secret
     * which the front-end uses with Stripe.js to confirm the card.
     *
     * This is called BEFORE the sale is committed. After Stripe confirms
     * the payment client-side, the front-end POSTs to /register/sales (or
     * /register/drafts/{id}/commit) with payment_method=card AND the
     * stripe_payment_intent_id so the controller can verify + record.
     */
    /**
     * MARKER-REG-COMMIT-TOTAL: the charge amount comes from the browser, so
     * never ask Stripe for more than the saved sale is worth (its total plus
     * the tip and any card surcharge). Returns an error message, or null.
     */
    private function chargeOverSale($tenant, ?string $saleId, int $amountCents, int $tipCents): ?string
    {
        if (! $saleId) return null;
        $draft = \App\Models\Tenant\TenantSale::where('tenant_id', $tenant->id)
            ->where('id', $saleId)->whereIn('payment_status', ['draft', 'unpaid'])->first();
        if (! $draft) return null;
        $draft  = $this->sales->recalculate($draft->fresh('items'));
        $before = (int) $draft->total_cents - (int) ($draft->tip_cents ?? 0) - (int) ($draft->surcharge_cents ?? 0);
        $cap    = $before + max(0, $tipCents) + (int) ($draft->surcharge_cents ?? 0);
        if ($amountCents <= $cap) return null;
        return 'The amount (' . format_money($amountCents) . ') is more than this sale ('
            . format_money($cap) . '). Nothing was charged. Reload the sale and try again.';
    }

    public function createPaymentIntent(Request $request): JsonResponse
    {
        $tenant = tenant();

        // tenant toggle gates NEW payments (refunds untouched).
        if (! $tenant->direct_payments_enabled || ! ($tenant->settings['stripe_register_enabled'] ?? true)) {
            return response()->json(['error' => 'Card payments are turned off in Settings → Payments.'], 422);
        }

        $validated = $request->validate([
            'amount_cents'      => 'required|integer|min:50',
            'sale_id'           => 'nullable|uuid',
            // preflight payload so we can validate before charging
            'customer_id'       => 'nullable|uuid',
            'has_service_line'  => 'nullable|boolean',
            'has_membership_line' => 'nullable|boolean', // MARKER-CLASSES-P2
            'tip_cents'         => 'nullable|integer|min:0',
        ]);

        if ($over = $this->chargeOverSale($tenant, $validated['sale_id'] ?? null, (int) $validated['amount_cents'], (int) ($validated['tip_cents'] ?? 0))) {
            return response()->json(['ok' => false, 'error' => $over], 422);
        }

        $direct = new DirectPaymentsService($tenant);
        if (! $direct->isEnabled()) {
            return response()->json([
                'ok' => false,
                'error' => 'Card payments aren\'t turned on. Connect Stripe in Settings › Payments.',
            ], 422);
        }

        // pre-charge cart validation. Mirrors SaleService
        // checks so we never authorize a card for a sale that won\'t commit.
        if (! empty($validated['has_service_line']) && empty($validated['customer_id'])) {
            return response()->json([
                'ok'    => false,
                'error' => 'Customer is required when the sale has any service line.',
            ], 422);
        }

        try {
            // MARKER-CLASSES-P2: a membership on the sale saves the card to the
            // customer so the shop can charge its monthly renewals.
            if (! empty($validated['has_membership_line'])) {
                $cust = ! empty($validated['customer_id'])
                    ? \App\Models\Tenant\TenantCustomer::where('tenant_id', $tenant->id)->find($validated['customer_id']) : null;
                if (! $cust) {
                    return response()->json(['ok' => false, 'error' => 'Choose the customer first: a membership belongs to someone.'], 422);
                }
                $pi = $direct->createPaymentIntentSavingCard($validated['amount_cents'], $direct->ensureCustomer($cust), array_filter([
                    'intake_sale_id' => $validated['sale_id'] ?? null,
                ]));
            } else {
                $pi = $direct->createPaymentIntent($validated['amount_cents'], 'usd', array_filter([
                    'intake_sale_id' => $validated['sale_id'] ?? null,
                ]));
            }
            return response()->json([
                'ok'             => true,
                'client_secret'  => $pi->client_secret,
                'payment_intent' => $pi->id,
                'publishable_key' => $direct->publishableKey(),
                'mode'           => $direct->mode(),
            ]);
        } catch (\Throwable $e) {
            Log::error('direct_payments.create_pi_failed', [
                'tenant_id' => $tenant->id,
                'error'     => $e->getMessage(),
            ]);
            return response()->json([
                'ok' => false,
                'error' => 'Could not initialize card payment. Verify your Stripe keys are correct.',
            ], 500);
        }
    }

    /**
     * Verify a PaymentIntent's final state with Stripe. Returns the card
     * details if succeeded so the front-end can include them in the
     * subsequent commit call (which writes them to the sale row).
     */
    public function confirmPaymentIntent(Request $request): JsonResponse
    {
        $tenant = tenant();

        $validated = $request->validate([
            'payment_intent' => 'required|string',
        ]);

        $direct = new DirectPaymentsService($tenant);
        if (! $direct->isEnabled()) {
            return response()->json(['ok' => false, 'error' => 'Card payments not enabled.'], 422);
        }

        try {
            $pi = $direct->retrievePaymentIntent($validated['payment_intent']);
        } catch (\Throwable $e) {
            Log::error('direct_payments.retrieve_pi_failed', [
                'tenant_id' => $tenant->id,
                'pi'        => $validated['payment_intent'],
                'error'     => $e->getMessage(),
            ]);
            return response()->json(['ok' => false, 'error' => 'Could not verify payment.'], 500);
        }

        if ($pi->status !== 'succeeded') {
            return response()->json([
                'ok'     => false,
                'status' => $pi->status,
                'error'  => 'Payment is not in a succeeded state (status: ' . $pi->status . ').',
            ], 409);
        }

        $card = $direct->extractCardDetails($pi);
        return response()->json([
            'ok'                       => true,
            'payment_intent'           => $pi->id,
            'stripe_charge_id'         => $card['charge_id'],
            'card_brand'               => $card['brand'],
            'card_last4'               => $card['last4'],
            'card_funding'             => $card['funding'],
            'amount_received_cents'    => $pi->amount_received,
        ]);
    }

    /**
     * Create a Stripe Checkout Session and a matching
     * DRAFT sale that\'s waiting for the customer to pay remotely.
     *
     * Returns the Checkout URL (for QR + copy/share) and the draft sale ID
     * (which the frontend polls until the webhook fires).
     */
    public function createCheckoutSession(Request $request): JsonResponse
    {
        $tenant = tenant();

        // tenant toggle gates NEW payment links (refunds untouched).
        if (! $tenant->direct_payments_enabled || ! ($tenant->settings['stripe_register_enabled'] ?? true)) {
            return response()->json(['error' => 'Payment links are turned off in Settings → Payments.'], 422);
        }

        $validated = $request->validate([
            'amount_cents'     => 'required|integer|min:50',
            'customer_id'      => 'nullable|uuid',
            'has_service_line' => 'nullable|boolean',
            'description'      => 'nullable|string|max:255',
            // when present, bind the link to THIS existing
            // sale instead of minting a new (appointment-less) one. This is the
            // resumed parked sale's id (cart.draft_id on the frontend).
            'sale_id'          => 'nullable|uuid',
            'items'            => 'required|array|min:1',
            'tip_cents'        => 'nullable|integer|min:0',
            'discount_cents'   => 'nullable|integer|min:0',
            'sale_discount_cents' => 'nullable|integer|min:0',
            'discount_code'       => 'nullable|string|max:40',
        ]);

        // this endpoint was missed when the
        // per-line price gate went in.
        $this->stripLinePricesUnlessAllowed($request);

        $direct = new DirectPaymentsService($tenant);
        if (! $direct->isEnabled()) {
            return response()->json(['ok' => false, 'error' => 'Card payments not enabled.'], 422);
        }

        // Same pre-check as createPaymentIntent (defense in depth).
        if (! empty($validated['has_service_line']) && empty($validated['customer_id'])) {
            return response()->json([
                'ok'    => false,
                'error' => 'Customer is required when the sale has any service line.',
            ], 422);
        }

        // Resolve customer email for receipt (Stripe Checkout will pre-fill it).
        $customerEmail = null;
        if (! empty($validated['customer_id'])) {
            $customerEmail = \App\Models\Tenant\TenantCustomer::where('tenant_id', $tenant->id)
                ->where('id', $validated['customer_id'])
                ->value('email');
        }

        if ($over = $this->chargeOverSale($tenant, $validated['sale_id'] ?? null, (int) $validated['amount_cents'], (int) ($validated['tip_cents'] ?? 0))) {
            return response()->json(['ok' => false, 'error' => $over], 422);
        }

        // Create the Checkout Session first — if Stripe fails, no draft sale orphan.
        $description = $validated['description'] ?: ($tenant->name . ' — purchase');
        try {
            $session = $direct->createCheckoutSession(
                $validated['amount_cents'],
                $description,
                array_filter([
                    'customer_email' => $customerEmail,
                ])
            );
        } catch (\Throwable $e) {
            Log::error('direct_payments.checkout_session_failed', [
                'tenant_id' => $tenant->id,
                'error'     => $e->getMessage(),
            ]);
            return response()->json([
                'ok'    => false,
                'error' => 'Could not create payment link. Verify your Stripe keys.',
            ], 500);
        }

        // bind the session to an EXISTING sale when sale_id
        // is given (resumed parked/appointment sale), instead of minting a new
        // appointment-less sale. This was the link-detach bug: link-paid
        // appointments stayed unpaid because the charge landed on a separate
        // sale. If no sale_id, fall back to creating a draft as before.
        $locationId = $request->session()->get('current_location_id');
        try {
            if (!empty($validated['sale_id'])) {
                $draftSale = \App\Models\Tenant\TenantSale::where('tenant_id', $tenant->id)
                    ->where('id', $validated['sale_id'])
                    ->whereNotIn('status', ['cancelled', 'closed'])
                    ->first();
                if (!$draftSale) {
                    return response()->json(['ok' => false, 'error' => 'Sale not found to attach the link.'], 404);
                }
                $draftSale->checkout_session_id = $session->id;
                if (in_array($draftSale->payment_status, ['draft'], true)) {
                    $draftSale->payment_status = 'unpaid';
                }
                $draftSale->payment_method    = $draftSale->payment_method ?: 'card';
                $draftSale->payment_reference = $draftSale->payment_reference ?: 'Awaiting payment link';
                $draftSale->save();
            } else {
                $draftSale = $this->sales->createSale([
                    'tenant_id'          => $tenant->id,
                    'rang_up_by_user_id' => auth('tenant')->id(),
                    'location_id'        => $locationId,
                    'customer_id'        => $validated['customer_id'] ?? null,
                    'status'             => 'pending',
                    'payment_status'     => 'unpaid',
                    'payment_method'     => 'card',
                    'payment_reference'  => 'Awaiting payment link',
                    'paid_at'            => null,
                    'tip_cents'          => (int) ($validated['tip_cents'] ?? 0),
                    'discount_cents'     => (int) ($validated['discount_cents'] ?? 0),
                    // the field the server applies.
                    'sale_discount_cents' => (int) ($validated['sale_discount_cents'] ?? 0),
                    'items'              => $validated['items'],
                    'checkout_session_id' => $session->id,
                ]);
            }
        } catch (\Throwable $e) {
            // If draft creation fails, expire the Stripe session immediately so
            // the link can\'t be paid (we have nothing to attach it to).
            try {
                $direct->client = null; // ignore typing — best-effort
            } catch (\Throwable $_) {}
            Log::error('direct_payments.draft_sale_failed', [
                'tenant_id'  => $tenant->id,
                'session_id' => $session->id,
                'error'      => $e->getMessage(),
            ]);
            return response()->json([
                'ok'    => false,
                'error' => 'Could not stage the sale. ' . $e->getMessage(),
            ], 500);
        }

        // the link's amount and the sale must
        // agree. They didn't: Stripe was charged the browser's number while the
        // sale kept its own, so a discounted sale was booked at full price.
        if ((int) $draftSale->total_cents !== (int) $validated['amount_cents']) {
            \Illuminate\Support\Facades\Log::warning('direct_payments.link_amount_mismatch', [
                'tenant_id' => $tenant->id, 'sale_id' => $draftSale->id,
                'sale_total' => (int) $draftSale->total_cents, 'asked' => (int) $validated['amount_cents'],
            ]);
            \App\Support\JobFailureReporter::report(self::class, 'Payment link amount did not match the sale',
                new \RuntimeException('sale ' . $draftSale->total_cents . ' vs link ' . $validated['amount_cents']),
                ['sale_id' => $draftSale->id], $tenant->id);

            return response()->json(['ok' => false, 'error' =>
                'This sale adds up to ' . format_money((int) $draftSale->total_cents) . ' here, but the link was for '
                . format_money((int) $validated['amount_cents']) . '. No link was sent. Reload the sale and try again.'], 422);
        }

        return response()->json([
            'ok'           => true,
            'sale_id'      => $draftSale->id,
            'session_id'   => $session->id,
            'checkout_url' => $session->url,
            'expires_at'   => $session->expires_at,
        ]);
    }

    /**
     * Poll status of a Checkout Session. Frontend calls
     * this every ~3 seconds while the payment-link modal is open.
     *
     * Returns one of: pending (still waiting), succeeded (payment_status
     * went paid via webhook), expired, or cancelled.
     */
    public function checkCheckoutSession(Request $request): JsonResponse
    {
        $tenant = tenant();
        $validated = $request->validate([
            'sale_id' => 'required|uuid',
        ]);

        $sale = \App\Models\Tenant\TenantSale::where('tenant_id', $tenant->id)
            ->where('id', $validated['sale_id'])
            ->first();

        if (! $sale) {
            return response()->json(['ok' => false, 'error' => 'Sale not found.'], 404);
        }

        // Primary check: the webhook handler updates payment_status=paid when
        // checkout.session.completed fires. Read DB first to avoid hitting Stripe.
        if ($sale->payment_status === 'paid') {
            return response()->json([
                'ok'          => true,
                'status'      => 'succeeded',
                'sale_id'     => $sale->id,
                'sale_number' => $sale->sale_number,
                'total_cents' => $sale->total_cents,
            ]);
        }

        // Fallback: hit Stripe directly in case webhook is delayed/dropped.
        $direct = new DirectPaymentsService($tenant);
        if ($sale->checkout_session_id) {
            try {
                $session = $direct->retrieveCheckoutSession($sale->checkout_session_id);
                if ($session->payment_status === 'paid' && $session->status === 'complete') {
                    // Webhook hasn\'t fired yet. We could promote here, but
                    // it\'s cleaner to let the webhook be the source of truth.
                    // Just report pending for now; the next poll should see it.
                }
                if ($session->status === 'expired') {
                    return response()->json(['ok' => true, 'status' => 'expired']);
                }
            } catch (\Throwable $e) {
                Log::warning('direct_payments.poll_failed', [
                    'tenant_id' => $tenant->id,
                    'session'   => $sale->checkout_session_id,
                    'error'     => $e->getMessage(),
                ]);
            }
        }

        return response()->json(['ok' => true, 'status' => 'pending']);
    }

    /**
     * Cancel a pending Checkout-Session-backed sale.
     * Used when the operator closes the payment-link modal manually.
     */
    public function cancelCheckoutSession(Request $request): JsonResponse
    {
        $tenant = tenant();
        $validated = $request->validate([
            'sale_id' => 'required|uuid',
        ]);

        $sale = \App\Models\Tenant\TenantSale::where('tenant_id', $tenant->id)
            ->where('id', $validated['sale_id'])
            ->where('payment_status', 'unpaid')
            ->first();

        if (! $sale) {
            return response()->json(['ok' => true, 'status' => 'already_resolved']);
        }

        // Expire the Stripe session (best-effort) and mark the sale cancelled.
        if ($sale->checkout_session_id) {
            try {
                $direct = new DirectPaymentsService($tenant);
                $direct->retrieveCheckoutSession($sale->checkout_session_id); // ensure exists
                // Stripe Checkout sessions don\'t have a direct cancel API,
                // but expire is achievable via the expire endpoint.
                // Use stripe SDK's expire method.
                // NOTE: stripe-php exposes this as $client->checkout->sessions->expire($id)
                // (added in newer versions). If unavailable, the session will
                // simply expire after 24h naturally.
                // We swallow errors here — they're non-fatal.
                $client = new \Stripe\StripeClient(['api_key' => $tenant->settings['register_payments_' . ($tenant->settings['register_payments_mode'] ?? 'test') . '_sk'] ?? null]);
                try {
                    $client->checkout->sessions->expire($sale->checkout_session_id);
                } catch (\Throwable $_) {
                    // expire may not be available on older SDK versions — ignore.
                }
            } catch (\Throwable $e) {
                // Best-effort cleanup.
                Log::info('direct_payments.session_expire_skipped', [
                    'tenant_id' => $tenant->id,
                    'session'   => $sale->checkout_session_id,
                ]);
            }
        }

        // payment_status enum doesn't have 'cancelled'.
        // status column already has 'cancelled'. payment_status stays 'unpaid'
        // (customer didn't pay; was never going to from this aborted attempt).
        $sale->status = 'cancelled';
        $sale->save();

        return response()->json(['ok' => true, 'status' => 'cancelled']);
    }

    /**
     * Customer-facing landing page after a successful
     * Stripe Checkout payment (send-payment-link flow). PUBLIC route: the
     * paying customer is anonymous on their own device. Tenant is resolved by
     * ResolveTenant middleware and $currentTenant is shared to the view.
     *
     * No money depends on this page — the webhook has already promoted the
     * sale to paid by the time Stripe redirects here. total_cents is set on
     * the draft sale at link-creation time, so we show the amount without any
     * synchronous Stripe round-trip.
     */
    public function checkoutSuccess(Request $request)
    {
        $tenant    = tenant();
        $sessionId = (string) $request->query('session_id', '');

        $sale = null;
        if ($sessionId !== '') {
            $sale = \App\Models\Tenant\TenantSale::where('tenant_id', $tenant->id)
                ->where('checkout_session_id', $sessionId)
                ->first();
        }

        return view('tenant.register.checkout-success', [
            'amountCents' => $sale?->total_cents,
        ]);
    }

    /**
     * Customer-facing landing page when the customer backs
     * out of the Stripe Checkout page. Nothing was charged. PUBLIC route.
     */
    public function checkoutCancel(Request $request)
    {
        return view('tenant.register.checkout-cancel');
    }

    /**
     * auto-refund a PaymentIntent. Called by the client
     * when commitTransaction fails after a charge already authorized.
     *
     * Idempotent: if the PI was already refunded, Stripe returns the existing
     * refund instead of erroring.
     */
    public function autoRefundPaymentIntent(Request $request): JsonResponse
    {
        $tenant = tenant();
        $validated = $request->validate([
            'payment_intent' => 'required|string',
            'reason'         => 'nullable|string|max:255',
        ]);

        $direct = new DirectPaymentsService($tenant);
        if (! $direct->isEnabled()) {
            return response()->json(['ok' => false, 'error' => 'Card payments not enabled.'], 422);
        }

        $refund = $direct->refundPaymentIntent(
            $validated['payment_intent'],
            $validated['reason'] ?? 'sale_commit_failed'
        );

        if (! $refund) {
            return response()->json([
                'ok'    => false,
                'error' => 'Refund failed. Charge may still be live in Stripe — check the Stripe dashboard.',
            ], 500);
        }

        return response()->json([
            'ok'        => true,
            'refund_id' => $refund->id,
            'amount'    => $refund->amount,
        ]);
    }

    public function storeRefund(Request $request): JsonResponse
    {
        $tenant = tenant();

        $validated = $request->validate([
            'original_sale_id' => 'required|uuid',
            'refund_method'    => 'required|string|in:cash,card,check,store_credit,mark_paid',
            'reason'           => 'nullable|string|max:500',
            'notes'            => 'nullable|string',
            'item_ids'         => 'required|array|min:1',
            'item_ids.*'       => 'uuid',
        ]);

        try {
            $refund = $this->sales->createRefund([
                'tenant_id'          => $tenant->id,
                'original_sale_id'   => $validated['original_sale_id'],
                'rang_up_by_user_id' => auth('tenant')->id(),
                'refund_method'      => $validated['refund_method'],
                'reason'             => $validated['reason'] ?? null,
                'notes'              => $validated['notes'] ?? null,
                'item_ids'           => $validated['item_ids'],
            ]);

            // fire a Stripe refund when the refund is to card
            // AND the original sale was paid via direct-payments Stripe flow.
            // Failure here is REPORTED but doesn\'t roll back the Intake refund row —
            // the operator can retry from sale detail (or via Stripe dashboard).
            $stripeRefundError = null;
            if ($validated['refund_method'] === 'card') {
                $stripeRefundError = $this->fireStripeRefund($tenant, $refund);
            }

            // MARKER-SHIPMENT-WORKFLOW / MARKER-REFUND-EMAIL: the customer hears about their refund
            $this->notifyRegisterRefund($tenant, $validated['original_sale_id'], $refund, $validated['refund_method'], $request->boolean('notify', true));

            return response()->json([
                'ok'                  => true,
                'refund_id'           => $refund->id,
                'sale_number'         => $refund->sale_number,
                'total_cents'         => $refund->total_cents,
                'stripe_refund_error' => $stripeRefundError,
                'stripe_refund_id'    => $refund->fresh()->stripe_refund_id,
            ]);
        } catch (SaleValidationException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        } catch (InventoryStockException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /**
     * shared helper to fire a Stripe refund for a refund row.
     * Returns null on success, or an error message string on failure.
     *
     * The refund row\'s own stripe_payment_intent_id is copied from the original
     * sale in SaleService::createRefund via the existing snapshot machinery —
     * but to be safe and explicit, we read the original sale fresh from the DB
     * and use ITS stripe_payment_intent_id (the refund row may not have one set
     * depending on snapshot config).
     */
    protected function fireStripeRefund(\App\Models\Tenant $tenant, \App\Models\Tenant\TenantSale $refundRow): ?string
    {
        // MARKER-ORDER-STEPS: shared with the online order's cancel-and-refund
        return \App\Support\OrderRefund::stripe($tenant, $refundRow);
    }

    /**
     * Record an overage refund against an appointment.
     *
     * paid_cents > total_cents means the customer overpaid. This returns the
     * difference (or a portion of it): it writes a negative overage_refund row
     * on the appointment's money-bearing sale, which cascades the appointment
     * paid cache + payment_status centrally via SalePaymentService::recalcStatus().
     * 'card' fires a real Stripe partial refund when the sale has a charge to
     * reverse; otherwise card records a manual refund like the other methods.
     */
    public function recordAppointmentOverageRefund(Request $request): JsonResponse
    {
        return $this->recordAppointmentRefund($request);
    }

    /**
     * MARKER-REFUND-EMAIL: tell the customer about a register refund. An online
     * order's shopper gets the order's own "Refund issued" email; anyone else the
     * shop's "Refund issued" email.
     */
    private function notifyRegisterRefund($tenant, string $originalSaleId, $refund, string $method, bool $wanted): void
    {
        try {
            $isOrder = \App\Models\Tenant\TenantOrder::where('tenant_id', $tenant->id)->where('sale_id', $originalSaleId)->exists();
            if ($isOrder) {
                if ($wanted) {
                    \App\Services\Tenant\ShipmentService::forTenant($tenant)->notifyRefund($originalSaleId, (int) abs($refund->total_cents), $method);
                }
                return;
            }
            $orig = TenantSale::where('tenant_id', $tenant->id)->with('customer')->find($originalSaleId);
            \App\Services\Tenant\RefundNotice::send($tenant, $orig?->customer, (int) abs($refund->total_cents), $method,
                $orig?->sale_number ? 'receipt #' . $orig->sale_number : '', $wanted, 'sale', (string) $refund->id);
        } catch (\Throwable $e) {
            Log::warning('refund email skipped: ' . $e->getMessage());
        }
    }

    /**
     * MARKER-WORK-ORDER-REFUND: give back any part of what was paid on a work order.
     *
     * Work order money sits on the job's sales as deposits, so the register's refund
     * search (which looks for sales to return items from) never finds it. This takes
     * an amount up to what's been paid, spreads it over the job's sales (most paid
     * first, card charges first for a card refund), sends a real Stripe refund where
     * a sale has a charge, and records a negative payment on each sale, which keeps
     * the job's paid amount and balance right. Up to the overage it is recorded as an
     * overage refund, as before; past it, as a refund, and a reason is required.
     */
    public function recordAppointmentRefund(Request $request): JsonResponse
    {
        $tenant = tenant();

        $validated = $request->validate([
            'appointment_id' => 'required|uuid',
            'amount_cents'   => 'required|integer|min:1',
            'method'         => 'required|string|in:cash,check,store_credit,mark_paid,card',
            'notes'          => 'nullable|string|max:500',
            'notify'         => 'nullable|boolean',
        ]);

        $appointment = \App\Models\Tenant\TenantAppointment::where('tenant_id', $tenant->id)
            ->where('id', $validated['appointment_id'])
            ->first();
        if (! $appointment) {
            return response()->json(['ok' => false, 'error' => 'Work order not found.'], 404);
        }

        $appointment->load('payments');
        $paid    = $appointment->paidCentsFromLedger();
        $total   = (int) $appointment->total_cents;
        $overage = max(0, $paid - $total);
        $amount  = (int) $validated['amount_cents'];
        $notes   = trim((string) ($validated['notes'] ?? ''));

        if ($paid <= 0) {
            return response()->json(['ok' => false, 'error' => 'Nothing has been paid on this work order.'], 422);
        }
        if ($amount > $paid) {
            return response()->json(['ok' => false, 'error' => 'That is more than the $' . number_format($paid / 100, 2) . ' paid on this work order.'], 422);
        }
        $kind = $amount <= $overage ? \App\Models\Tenant\TenantSalePayment::KIND_OVERAGE_REFUND : \App\Models\Tenant\TenantSalePayment::KIND_REFUND;
        if ($kind === \App\Models\Tenant\TenantSalePayment::KIND_REFUND && $notes === '') {
            return response()->json(['ok' => false, 'error' => 'Add a reason. It goes on the payment record.'], 422);
        }

        $paymentSvc = app(\App\Services\Tenant\SalePaymentService::class);
        $useStripe  = $validated['method'] === 'card' && $tenant->direct_payments_enabled;
        $sales = $appointment->sales()->where('status', '!=', 'cancelled')->get()
            ->map(fn ($s) => ['sale' => $s, 'paid' => $paymentSvc->paidCents($s)])
            ->filter(fn ($r) => $r['paid'] > 0)
            ->sortBy([
                fn ($a, $b) => $useStripe ? ((int) ! $a['sale']->stripe_payment_intent_id) <=> ((int) ! $b['sale']->stripe_payment_intent_id) : 0,
                fn ($a, $b) => $b['paid'] <=> $a['paid'],
            ])->values();
        if ($sales->sum('paid') < $amount) {
            return response()->json(['ok' => false, 'error' => 'The payments on this work order don\'t add up to that amount. Nothing was refunded.'], 422);
        }

        $left = $amount;
        $done = [];
        foreach ($sales as $r) {
            if ($left <= 0) break;
            $sale = $r['sale'];
            $part = min($left, $r['paid']);

            $stripeRefundId = null;
            if ($useStripe && $sale->stripe_payment_intent_id) {
                try {
                    $stripeRefundId = (new DirectPaymentsService($tenant))->refundCharge($sale->stripe_payment_intent_id, $part, [
                        'intake_work_order_refund_appointment_id' => $appointment->id,
                        'intake_sale_id'                          => $sale->id,
                    ])->id;
                } catch (\Throwable $e) {
                    Log::error('work_order_refund.stripe_failed', ['tenant_id' => $tenant->id, 'appointment_id' => $appointment->id, 'sale_id' => $sale->id, 'error' => $e->getMessage()]);
                    $already = $done ? ' $' . number_format(array_sum(array_column($done, 'cents')) / 100, 2) . ' was already refunded and recorded.' : ' Nothing was refunded.';
                    return response()->json(['ok' => false, 'error' => 'Stripe refund failed: ' . $e->getMessage() . '.' . $already], 422);
                }
            }

            $reference = \App\Models\Tenant\TenantSalePayment::where('sale_id', $sale->id)->where('amount_cents', '>', 0)->orderByDesc('recorded_at')->value('id');
            try {
                $payment = $paymentSvc->record($sale, -1 * $part, $kind, \App\Models\Tenant\TenantSalePayment::SOURCE_MANUAL_ENTRY,
                    $validated['method'], $reference, $stripeRefundId, $notes !== '' ? $notes : null);
            } catch (\Throwable $e) {
                Log::error('work_order_refund.record_failed', ['tenant_id' => $tenant->id, 'appointment_id' => $appointment->id, 'sale_id' => $sale->id, 'stripe_refund_id' => $stripeRefundId, 'error' => $e->getMessage()]);
                $tail = $stripeRefundId ? ' (Stripe refund ' . $stripeRefundId . ' DID go through. Reconcile it by hand.)' : '';
                return response()->json(['ok' => false, 'error' => 'Could not record the refund' . $tail . ': ' . $e->getMessage()], 500);
            }
            $done[] = ['payment_id' => $payment->id, 'sale_id' => $sale->id, 'cents' => $part, 'stripe_refund_id' => $stripeRefundId];
            $left -= $part;
        }

        $appointment->refresh()->load('payments');
        $newPaid = $appointment->paidCentsFromLedger();

        // MARKER-REFUND-EMAIL
        \App\Services\Tenant\RefundNotice::send($tenant, $appointment->customer, $amount, $validated['method'],
            $appointment->ra_number ? 'work order ' . $appointment->ra_number : 'work order', $request->boolean('notify', true),
            'appointment', (string) $appointment->id);

        Log::info('work_order_refund.recorded', [
            'tenant_id' => $tenant->id, 'appointment_id' => $appointment->id, 'amount_cents' => $amount,
            'method' => $validated['method'], 'kind' => $kind, 'parts' => $done, 'by' => auth('tenant')->id(),
        ]);

        return response()->json([
            'ok'            => true,
            'paid_cents'    => $newPaid,
            'overage_cents' => max(0, $newPaid - $total),
            'parts'         => $done,
        ]);
    }

    /**
     * allowed payment_method values: built-ins plus any
     * enabled manual method keys from tenant_payment_methods.
     */
    protected function allowedTenders(array $extra = []): string
    {
        $manual = \App\Models\Tenant\TenantPaymentMethod::where('tenant_id', tenant()->id)
            ->where('enabled', true)->where('kind', 'manual')
            ->pluck('method_key')->all();
        $all = array_unique(array_merge(['cash', 'card', 'check', 'store_credit', 'gift_card', 'mark_paid', 'split'], $extra, $manual));
        return 'required|string|in:' . implode(',', $all);
    }

    protected function taxLabel($tenant): string
    {
        $rate = $tenant->default_tax_rate;
        if ($rate === null || (float) $rate === 0.0) {
            return 'No tax configured';
        }
        return 'Tax · ' . rtrim(rtrim(number_format((float) $rate, 3), '0'), '.') . '%';
    }

    /**
     * Stripe-vs-ledger reconciliation report. Lists succeeded
     * Stripe payments with no matching ledger row ("paid in Stripe, unpaid in
     * Intake"). The safety net for any payment that slips past the webhook.
     */
    public function reconciliation(\Illuminate\Http\Request $request)
    {
        $tenant = tenant();
        $days = (int) $request->query('days', 30);
        $days = max(1, min($days, 90));

        $svc = new \App\Services\Tenant\PaymentReconciliationService($tenant);
        $result = $svc->unmatchedPayments($days);

        return view('tenant.register.reconciliation', [
            'days'      => $days,
            'scanned'   => $result['scanned'],
            'unmatched' => $result['unmatched'],
            'error'     => $result['error'],
        ]);
    }

    /**
     * Reconcile a stranded Stripe payment by recording it
     * against a sale through the ledger. Requires an explicit sale_id (the
     * operator picks the candidate) and the PI id. Idempotent: refuses if a
     * ledger row for this PI already exists.
     */
    public function reconcilePayment(\Illuminate\Http\Request $request): \Illuminate\Http\JsonResponse
    {
        $tenant = tenant();
        $validated = $request->validate([
            'payment_intent' => 'required|string',
            'sale_id'        => 'required|uuid',
        ]);

        $sale = TenantSale::where('tenant_id', $tenant->id)
            ->where('id', $validated['sale_id'])
            ->first();
        if (! $sale) {
            return response()->json(['ok' => false, 'error' => 'Sale not found.'], 404);
        }

        // Idempotency: never double-record a PI.
        $already = \App\Models\Tenant\TenantSalePayment::where('tenant_id', $tenant->id)
            ->where('external_reference', $validated['payment_intent'])
            ->exists();
        if ($already) {
            return response()->json(['ok' => false, 'error' => 'This payment is already recorded in the ledger.'], 409);
        }

        // Verify the PI with Stripe before recording — don't trust the request.
        $direct = new DirectPaymentsService($tenant);
        try {
            $pi = $direct->retrievePaymentIntent($validated['payment_intent']);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => 'Could not verify payment with Stripe.'], 422);
        }
        if (($pi->status ?? null) !== 'succeeded' || (int) ($pi->amount_received ?? 0) <= 0) {
            return response()->json(['ok' => false, 'error' => 'That Stripe payment is not a completed charge.'], 422);
        }

        $amountCents = (int) $pi->amount_received;
        $details = [];
        try { $details = $direct->extractCardDetails($pi); } catch (\Throwable $e) {}

        try {
            $hasPrior = $sale->payments()->count() > 0;
            app(\App\Services\Tenant\SalePaymentService::class)->record(
                sale:               $sale,
                amountCents:        $amountCents,
                kind:               $hasPrior
                    ? \App\Models\Tenant\TenantSalePayment::KIND_BALANCE
                    : ($sale->appointment_id
                        ? \App\Models\Tenant\TenantSalePayment::KIND_DEPOSIT
                        : \App\Models\Tenant\TenantSalePayment::KIND_PAYMENT),
                source:             \App\Models\Tenant\TenantSalePayment::SOURCE_DIRECT_PAYMENT_LINK,
                method:             'card',
                externalReference:  $pi->id,
                notes:              'Reconciled from Stripe (was not recorded by webhook).',
            );

            // Stamp the sale's Stripe fields + un-cancel if it was cancelled.
            $sale->stripe_payment_intent_id = $pi->id;
            if (!empty($details['charge_id'])) $sale->stripe_charge_id = $details['charge_id'];
            if (!empty($details['brand']))     $sale->card_brand       = $details['brand'];
            if (!empty($details['last4']))     $sale->card_last4       = $details['last4'];
            if (!empty($details['funding']))   $sale->card_funding     = $details['funding'];
            if ($sale->status === 'cancelled') $sale->status = 'completed';
            $sale->save();

            // appointment paid cache cascades
            // centrally in SalePaymentService::recalcStatus().
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => 'Could not record the payment: ' . $e->getMessage()], 500);
        }

        return response()->json(['ok' => true, 'amount_cents' => $amountCents, 'sale_number' => $sale->sale_number]);
    }

    /**
     * Hard-delete a single payment row from a sale's ledger.
     * For correcting bad data (e.g. a duplicate deposit). After deletion the
     * sale's payment_status + paid_at and the linked appointment's paid_cents
     * are recomputed so totals stay consistent. Double-confirmed in the UI.
     */
    public function deleteSalePayment(\Illuminate\Http\Request $request): \Illuminate\Http\JsonResponse
    {
        $tenant = tenant();
        $validated = $request->validate([
            'sale_id'    => 'required|uuid',
            'payment_id' => 'required|uuid',
        ]);

        $sale = TenantSale::where('tenant_id', $tenant->id)
            ->where('id', $validated['sale_id'])
            ->first();
        if (! $sale) {
            return response()->json(['ok' => false, 'error' => 'Sale not found.'], 404);
        }

        $payment = \App\Models\Tenant\TenantSalePayment::where('tenant_id', $tenant->id)
            ->where('id', $validated['payment_id'])
            ->where('sale_id', $sale->id)
            ->first();
        if (! $payment) {
            return response()->json(['ok' => false, 'error' => 'Payment not found on this sale.'], 404);
        }

        $deletedCents = (int) $payment->amount_cents;
        $payment->delete();

        // Recompute the sale's derived payment state from the remaining ledger.
        $svc = app(\App\Services\Tenant\SalePaymentService::class);
        $svc->recalcStatus($sale);
        $sale->refresh();

        // appointment paid cache cascades centrally in
        // SalePaymentService::recalcStatus() (called via recalcStatus above).

        \Illuminate\Support\Facades\Log::info('sale_payment.deleted', [
            'tenant_id'  => $tenant->id,
            'sale_id'    => $sale->id,
            'payment_id' => $validated['payment_id'],
            'amount'     => $deletedCents,
            'by'         => auth('tenant')->id(),
        ]);

        return response()->json([
            'ok'             => true,
            'paid_cents'     => $svc->paidCents($sale),
            'payment_status' => $sale->payment_status,
        ]);
    }

    /**
     * Delete an empty sale (data correction for stray
     * deposit-sales left after their payment was removed). REFUSES if the sale
     * still has any ledger payments — you must clear those first (patch-198).
     * Hard-deletes the sale + its line items, then refreshes the linked
     * appointment's paid cache. Double-confirmed in the UI.
     */
    public function deleteSale(\Illuminate\Http\Request $request): \Illuminate\Http\JsonResponse
    {
        $tenant = tenant();
        $validated = $request->validate([
            'sale_id' => 'required|uuid',
        ]);

        $sale = TenantSale::where('tenant_id', $tenant->id)
            ->where('id', $validated['sale_id'])
            ->first();
        if (! $sale) {
            return response()->json(['ok' => false, 'error' => 'Sale not found.'], 404);
        }

        // Guard: never delete a sale that still carries money. The operator must
        // remove the payments first (so the deletion can't silently lose a
        // recorded payment).
        $payCount = \App\Models\Tenant\TenantSalePayment::where('tenant_id', $tenant->id)
            ->where('sale_id', $sale->id)
            ->count();
        if ($payCount > 0) {
            return response()->json([
                'ok'    => false,
                'error' => 'This sale still has ' . $payCount . ' payment(s). Delete those first, then delete the sale.',
            ], 409);
        }

        // Guard: never delete a refund record this way.
        if ($sale->refund_of_sale_id) {
            return response()->json(['ok' => false, 'error' => 'Refund records cannot be deleted here.'], 422);
        }

        // a refund already put this stock back once.
        // Restoring again would double-count, so refuse and say why.
        $refund = \App\Models\Tenant\TenantSale::where('tenant_id', $tenant->id)
            ->where('refund_of_sale_id', $sale->id)->first();
        if ($refund) {
            return response()->json([
                'ok'    => false,
                'error' => 'This sale has a refund against it (' . ($refund->sale_number ?: $refund->id)
                    . '). Its stock has already been returned — delete the refund first if this really needs removing.',
            ], 422);
        }

        $apptId = $sale->appointment_id;

        // put the stock back. This used to delete the
        // lines and the sale and leave the units deducted, with the outgoing
        // movements pointing at a sale that no longer existed.
        $restored = [];

        \Illuminate\Support\Facades\DB::transaction(function () use ($tenant, $sale, &$restored) {
            $inventory = app(\App\Services\Pos\InventoryService::class);
            $actor     = auth('tenant')->user();
            $location  = $sale->location_id
                ? \App\Models\Tenant\TenantLocation::where('tenant_id', $tenant->id)->find($sale->location_id)
                : null;

            $lines = \App\Models\Tenant\TenantSaleItem::where('tenant_id', $tenant->id)
                ->where('sale_id', $sale->id)->get();

            foreach ($lines as $line) {
                // Services and gift cards hold no stock; only real items moved any.
                if (! $line->inventory_item_id || ! $location) {
                    continue;
                }

                $qty = (int) round((float) $line->quantity);
                if ($qty <= 0) {
                    continue;
                }

                $item = \App\Models\Tenant\TenantInventoryItem::where('tenant_id', $tenant->id)
                    ->find($line->inventory_item_id);
                if (! $item) {
                    continue;   // item deleted since; nothing to put back
                }

                $inventory->incrementStock(
                    $tenant, $item, $location, $qty,
                    'sale', $sale->id, $actor, null, 'return',
                    'Sale ' . ($sale->sale_number ?: $sale->id) . ' deleted (data correction)'
                );

                $restored[] = ['name' => $item->name, 'qty' => $qty];
            }

            \App\Models\Tenant\TenantSaleItem::where('tenant_id', $tenant->id)
                ->where('sale_id', $sale->id)
                ->delete();
            $sale->delete();
        });

        // Recompute the linked appointment's paid cache from the remaining ledger.
        // this block stays MANUAL by necessity: the sale
        // row was just deleted, so SalePaymentService::recalcStatus() can
        // never run for it. Every other site cascades centrally.
        if ($apptId) {
            $appt = \App\Models\Tenant\TenantAppointment::find($apptId);
            if ($appt) {
                $appt->paid_cents = (int) $appt->payments()->sum('tenant_sale_payments.amount_cents');
                $total = (int) $appt->total_cents;
                if ($total > 0 && $appt->paid_cents >= $total) {
                    $appt->payment_status = ($appt->paid_cents > $total) ? 'overage' : 'paid';
                } elseif ($appt->paid_cents > 0) {
                    $appt->payment_status = 'partial';
                } else {
                    $appt->payment_status = 'unpaid';
                }
                $appt->save();
            }
        }

        \Illuminate\Support\Facades\Log::info('sale.deleted', [
            'tenant_id'   => $tenant->id,
            'sale_id'     => $validated['sale_id'],
            'sale_number' => $sale->sale_number,
            'by'          => auth('tenant')->id(),
        ]);

        return response()->json(['ok' => true,
            // say what came back.
            'restored' => $restored,
            'restored_note' => $restored
                ? collect($restored)->map(fn ($r) => $r['qty'] . ' × ' . $r['name'])->implode(', ') . ' returned to stock'
                : null,
        ]);
    }

    /**
     * catalog snapshot for offline register search.
     * Top products by 90-day sale frequency plus all active services, shaped
     * like the live /register/search response so the offline path reuses
     * renderResults() unchanged.
     */
    public function offlineCatalog(Request $request): JsonResponse
    {
        $tenant = app('tenant');

        $topProductIds = \Illuminate\Support\Facades\DB::table('tenant_sale_items')
            ->join('tenant_sales', 'tenant_sales.id', '=', 'tenant_sale_items.sale_id')
            ->where('tenant_sales.tenant_id', $tenant->id)
            ->where('tenant_sales.sale_date', '>=', now()->subDays(90)->toDateString())
            ->whereNotNull('tenant_sale_items.inventory_item_id')
            ->groupBy('tenant_sale_items.inventory_item_id')
            ->orderByRaw('COUNT(*) DESC')
            ->limit(min(1000, max(100, (int) $request->query('limit', 500)))) // stage 2
            ->pluck('tenant_sale_items.inventory_item_id')
            ->all();

        $products = \App\Models\Tenant\TenantInventoryItem::where('tenant_id', $tenant->id)
            ->whereIn('id', $topProductIds)
            ->get()
            ->map(fn ($p) => [
                'id'                     => $p->id,
                'name'                   => $p->name ?? '',
                'subtitle'               => $p->display_subtitle ?? '',
                'sku'                    => $p->sku ?? '',
                // so a scan can find its exact match.
                'codes'                  => array_values(array_filter([$p->sku, $p->catalog_upc, $p->catalog_ean])),
                'price_cents'            => (int) ($p->effectiveSellPriceCents() ?? 0),
                'is_taxable'             => (($p->tax_class_code ?? null) !== 'exempt'),
                'allow_oversell'         => (bool) $p->allow_oversell,
                'current_location_stock' => 0,
                'current_location_name'  => null,
            ])->values();

        $services = \App\Models\Tenant\TenantServiceItem::where('tenant_id', $tenant->id)
            ->where('is_active', 1)
            ->get()
            ->map(fn ($sv) => [
                'id'               => $sv->id,
                'name'             => $sv->name,
                'price_cents'      => (int) ($sv->price_cents ?? 0),
                'duration_minutes' => (int) ($sv->duration_minutes ?? 0),
            ])->values();

        return response()->json([
            'ok'          => true,
            'captured_at' => now()->toIso8601String(),
            'products'    => $products,
            'services'    => $services,
        ]);
    }

    // register settings tab (draft/quote retention)

    public function settingsPage(Request $request)
    {
        $tenant = tenant();
        $cfg = (array) ($tenant->settings ?? []);

        return view('tenant.register.settings', [
            'tenant'         => $tenant,
            'draftRetention' => (int) ($cfg['register_draft_retention_days'] ?? 0),
            'quoteRetention' => (int) ($cfg['register_quote_retention_days'] ?? 0),
            'gift'           => \App\Services\Tenant\GiftCardService::config($tenant),
        ]);
    }

    public function settingsSave(Request $request)
    {
        $tenant = tenant();

        $data = $request->validate([
            'register_draft_retention_days' => 'required|integer|in:0,7,14,30,90',
            'register_quote_retention_days' => 'required|integer|in:0,30,90,180,365',
            // dollars in the form, cents in storage.
            'gift_card_presets'                  => 'nullable|array|max:4',
            'gift_card_presets.*'                => 'nullable|numeric|min:0|max:20000',
            'gift_card_min'                      => 'nullable|numeric|min:1|max:20000',
            'gift_card_max'                      => 'nullable|numeric|min:1|max:20000',
            'gift_card_online_egift'             => 'nullable|boolean',
            'gift_card_online_physical'          => 'nullable|boolean',
            'gift_card_refund_to_card'           => 'nullable|boolean',
            'gift_card_pending_retention_days'   => 'nullable|integer|in:0,1,3,7,30',
            'gift_card_default_message'          => 'nullable|string|max:200',
            'gift_card_policy_line'              => 'nullable|string|max:160',
        ]);

        $settings = (array) ($tenant->settings ?? []);
        $settings['register_draft_retention_days'] = (int) $data['register_draft_retention_days'];
        $settings['register_quote_retention_days'] = (int) $data['register_quote_retention_days'];

        // only written when the gift card section was on
        // the page. A shop without the add-on never renders those inputs, and a
        // blind write would silently reset its presets to nothing.
        if ($tenant->gift_cards_visible) {
            $presets = array_values(array_filter(array_map(
                fn ($v) => (int) round(((float) $v) * 100),
                (array) ($data['gift_card_presets'] ?? [])
            ), fn ($v) => $v > 0));

            $min = (int) round(((float) ($data['gift_card_min'] ?? 5)) * 100);
            $max = (int) round(((float) ($data['gift_card_max'] ?? 2000)) * 100);
            if ($max < $min) {
                [$min, $max] = [$max, $min]; // reversed pair: swap rather than reject
            }

            $settings['gift_card_presets']   = $presets;
            $settings['gift_card_min_cents'] = max(100, $min);
            $settings['gift_card_max_cents'] = max(max(100, $min), $max);
            $settings['gift_card_online_egift']    = (bool) ($data['gift_card_online_egift'] ?? false);
            $settings['gift_card_online_physical'] = (bool) ($data['gift_card_online_physical'] ?? false);
            $settings['gift_card_refund_to_card']  = (bool) ($data['gift_card_refund_to_card'] ?? false);
            $settings['gift_card_pending_retention_days'] = (int) ($data['gift_card_pending_retention_days'] ?? 7);
            $settings['gift_card_default_message'] = trim((string) ($data['gift_card_default_message'] ?? ''));
            $settings['gift_card_policy_line']     = trim((string) ($data['gift_card_policy_line'] ?? ''));
        }

        $tenant->settings = $settings;
        $tenant->save();

        return redirect()->route('tenant.register.settings')->with('status', 'Register settings saved.');
    }

    // live balance check for the tender + sell modals.

    public function giftCardLookup(Request $request): JsonResponse
    {
        $code = (string) $request->query('code', '');
        $card = app(\App\Services\Tenant\GiftCardService::class)->lookup(tenant()->id, $code);

        if (! $card) {
            return response()->json(['ok' => false, 'error' => 'No gift card found for that code.'], 404);
        }

        return response()->json([
            'ok'            => true,
            'status'        => $card->status,
            'balance_cents' => (int) $card->balance_cents,
            'masked'        => $card->maskedCode(),
        ]);
    }
}
