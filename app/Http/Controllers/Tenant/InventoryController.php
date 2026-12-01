<?php
// patch-99 color/size + UPC column

namespace App\Http\Controllers\Tenant;

use App\Exceptions\Pos\InsufficientStockException;
use App\Exceptions\Pos\InvalidQuantityException;
use App\Http\Controllers\Controller;
use App\Models\Tenant\TenantInventoryCategory;
use App\Models\Tenant\TenantInventoryItem;
use App\Models\Tenant\TenantInventoryItemLocation;
use App\Http\Controllers\Tenant\Concerns\GuardsRetailAccess;
use App\Http\Controllers\Tenant\Concerns\GuardsPosAccess;
use App\Services\Pos\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Inventory CRUD for tenants with the `retail` capability.
 *
 * Capability gate: every method calls assertRetailEnabled() at the top.
 * Branded and Scale tiers have retail bundled (free); Starter does not.
 *
 * The catalog/shop column-pair pattern is visualized in the views — the
 * edit form has two distinct sections, "Catalog data (synced)" and
 * "Your settings (never overwritten)", with the lime accent on the shop
 * fields making the architectural keystone visible to the user.
 *
 * Stock adjustments live in a separate flow (see adjustStockForm /
 * adjustStock) — different audit semantics from item metadata edits.
 */
class InventoryController extends Controller
{
    use GuardsRetailAccess;
    use GuardsPosAccess;

    public function __construct(
        protected InventoryService $inventory,
    ) {
    }

    public function index(Request $request): View|\Illuminate\Http\JsonResponse
    {
        $tenant = tenant();
        $this->assertRetailEnabled($tenant);

        // MARKER-INV-FAST-LOAD: the page opens at once with what's on hand; the list, the
        // numbers strip and the brand/vendor filters arrive in the background.
        //   (none)   the page, without the list
        //   list     the same page with the list, for the browser to lift the list out of
        //   summary  the strip's counts            filters  brand and vendor choices
        $frame = (string) $request->query('frame', '');
        if ($frame === 'filters') {
            return response()->json($this->filterOptions($tenant));
        }
        $deferList = $frame !== 'list';

        $search   = trim((string) $request->input('s', ''));
        $category = $request->input('category');
        // the landing state is what this user last
        // chose, not a hardcoded 'in'. An explicit ?stock= (including the empty
        // "All stock levels") is still honoured and is what gets remembered;
        // only an ABSENT parameter falls back, and to 'in' on a first visit.
        // Keyed by tenant so a viewer with more than one shop can't carry one
        // shop's filter into another's list. 'archived' is deliberately NOT
        // remembered, and viewing it leaves the previous choice intact.
        $stockMemoryKey = 'inv_stock_filter.' . $tenant->id;
        if ($request->has('stock')) {
            $stock = (string) $request->input('stock');
            if ($stock !== 'archived') {
                $request->session()->put($stockMemoryKey, $stock);
            }
        } else {
            $stock = (string) $request->session()->get($stockMemoryKey, 'in');
        }
        // '', 'in', 'low', 'out', 'archived'
        $sort     = $request->input('sort', 'name_asc');
        $brand       = trim((string) $request->input('brand', ''));
        $distributor = trim((string) $request->input('distributor', ''));
        $page     = max(1, (int) $request->input('page', 1));
        // was hardcoded 25 and ignored the request.
        // Allowlisted, because this value goes straight into forPage():
        // ?perPage=100000 would otherwise be a free full-table read. Kept in
        // the session per tenant, like the stock filter above.
        $perPageAllowed = [25, 50, 100, 200];
        $perPageKey     = 'inv_per_page.' . $tenant->id;
        if ($request->has('perPage')) {
            $perPage = (int) $request->input('perPage');
            $perPage = in_array($perPage, $perPageAllowed, true) ? $perPage : 25;
            $request->session()->put($perPageKey, $perPage);
        } else {
            $perPage = (int) $request->session()->get($perPageKey, 25);
            if (! in_array($perPage, $perPageAllowed, true)) {
                $perPage = 25;
            }
        }

        // patch-98 per-location list — resolve current location for the viewer
        // so list rows can show that location's stock instead of company total.
        $allLocations = $tenant->activeLocations()->get();
        $isMultiLocation = $allLocations->count() > 1;
        $currentLocationId = $request->session()->get('current_location_id');
        $currentLocation = null;
        if ($currentLocationId) {
            $currentLocation = $allLocations->firstWhere('id', $currentLocationId);
        }
        if (!$currentLocation) {
            $currentLocation = $allLocations->firstWhere('is_default', true) ?? $allLocations->first();
        }
        $hereLocId = $currentLocation?->id;

        // categories already support parents (the category
        // admin builds a real tree) but this list matched category_id
        // exactly, so selecting a parent returned NOTHING when items were
        // filed on its children. Load the tree up front and expand.
        $includeSubs = $request->input('subs', '1') !== '0';
        $allCats = TenantInventoryCategory::where('tenant_id', $tenant->id)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        // an archived item is soft-deleted AND
        // is_active=false, so it is invisible twice over. This is the only
        // way back to it.
        // reachable as a stock level now, with the old
        // ?archived=1 links still honoured so nothing bookmarked breaks.
        // was $request->query('stock'), the RAW
        // parameter. With $stock able to come from the session the two could
        // disagree — $stock === 'archived' while $archived stayed false — and
        // the filter block below has NO 'archived' branch, so the list fell
        // through to no stock filter at all: every item, unfiltered, under an
        // Archived heading. Forcing $stock in the archived case also stops an
        // old ?archived=1 link applying a remembered filter to trashed rows.
        $archived = $request->boolean('archived') || $stock === 'archived';
        if ($archived) {
            $stock = 'archived';
        }

        $q = TenantInventoryItem::with(['category.parent']) // path without N+1
            ->where('tenant_id', $tenant->id);

        if ($archived) {
            $q->onlyTrashed();
        } else {
            $q->where('is_active', true);
        }

        // the four identifiers a shop actually
        // quotes: SKU, UPC, EAN and MPN. The last two were not even stored
        // before this patch, so searching them returned nothing.
        // the shared search (App\Support\InventorySearch):
        // every word anywhere on the item, barcode twins, typo fallback.
        $searchUsed = '';
        $searchCorrected = null;
        $searchMissing = [];
        if ($search !== '' && ! $deferList) {
            $searchHit = \App\Support\InventorySearch::apply($q, $tenant->id, $search);
            $searchUsed = $searchHit['used'];
            $searchCorrected = $searchHit['corrected'];
            $searchMissing = $searchHit['missing'] ?? [];
        }

        if ($category) {
            // a parent includes everything beneath it
            // unless the viewer narrowed to direct items only.
            $catIds = $includeSubs
                ? self::descendantCategoryIds($allCats, $category)
                : [$category];
            $q->whereIn('category_id', $catIds);
        }

        // Stock filter — patch-98: keyed off CURRENT LOCATION's stock row
        // when multi-location, falls back to item-level total otherwise.
        self::applyStockFilter($q, $stock, $hereLocId);

        // MARKER-INV-FAST-LOAD: the strip's numbers, for the category in view
        if ($frame === 'summary') {
            return response()->json($this->stripCounts($tenant, $category ? ($includeSubs ? self::descendantCategoryIds($allCats, $category) : [$category]) : null, $hereLocId));
        }

        // brand lives on the linked catalog row.
        if ($brand !== '') {
            // a brand can come from the shop's own value
            // or from the linked catalog. Matching only the catalog hid every
            // imported item that had a brand.
            $q->where(function ($w) use ($brand) {
                $w->where('shop_brand', $brand)
                  ->orWhere(fn ($x) => $x->whereNull('shop_brand')
                      ->whereHas('distributorCatalog', fn ($c) => $c->where('manufacturer', $brand)));
            });
        }

        // "available from", not "created by". An item
        // matched across distributors carries several sources, and a shop
        // asking what BTI can supply means all of it. whereExists keeps the
        // row unique — a join would list a two-source item twice.
        if ($distributor !== '') {
            // this filters by VENDOR now. A
            // distributor is a vendor with a feed attached, so listing only
            // distributor_code meant a vendor like Patagonia could never
            // appear however many of its items you held. An old ?distributor=
            // code still works: it resolves to the vendor carrying that code.
            $vendorId = \App\Models\Tenant\TenantVendor::where('tenant_id', tenant()->id)
                ->where(fn ($w) => $w->whereKey($distributor)->orWhere('distributor_code', $distributor))
                ->value('id');

            $q->whereExists(function ($w) use ($vendorId, $distributor) {
                $w->selectRaw('1')
                  ->from('tenant_inventory_item_vendors as iv_f')
                  ->whereColumn('iv_f.inventory_item_id', 'tenant_inventory_items.id');
                $vendorId
                    ? $w->where('iv_f.vendor_id', $vendorId)
                    : $w->where('iv_f.distributor_code', $distributor);
            });
        }

        // patch-98 sort: stock_asc / stock_desc now order by current
        // location's count when multi-location; fall back to total otherwise.
        if (in_array($sort, ['stock_asc', 'stock_desc'], true) && $hereLocId) {
            $dir = $sort === 'stock_asc' ? 'asc' : 'desc';
            $q->leftJoin('tenant_inventory_item_locations as iil_sort', function ($j) use ($hereLocId) {
                  $j->on('iil_sort.inventory_item_id', '=', 'tenant_inventory_items.id')
                    ->where('iil_sort.location_id', '=', $hereLocId);
              })
              ->orderByRaw('COALESCE(iil_sort.computed_stock_count, 0) ' . $dir)
              ->select('tenant_inventory_items.*');
        } elseif (in_array($sort, ['brand_asc', 'brand_desc'], true)) {
            // LEFT join, and the select is pinned back
            // to the items table: a hand-created item has no catalog row and
            // must not disappear from the list because someone sorted by
            // brand. Those sort last instead.
            // the shop's own brand wins over the
            // catalog's, so an imported item with a brand sorts among the
            // others instead of falling into the 'zzzz' bucket with the
            // genuinely brandless ones.
            $dir = $sort === 'brand_asc' ? 'asc' : 'desc';
            $q->leftJoin('platform_distributor_catalogs as pdc_sort', 'pdc_sort.id', '=', 'tenant_inventory_items.distributor_catalog_id')
              ->orderByRaw("COALESCE(NULLIF(tenant_inventory_items.shop_brand, ''), NULLIF(pdc_sort.manufacturer, ''), 'zzzz') {$dir}")
              ->orderBy('tenant_inventory_items.name')
              ->select('tenant_inventory_items.*');
        } else {
            switch ($sort) {
                case 'name_desc': $q->orderBy('name', 'desc'); break;
                case 'sku_asc':   $q->orderBy('sku', 'asc'); break;
                case 'sku_desc':  $q->orderBy('sku', 'desc'); break;
                case 'stock_asc': $q->orderBy('computed_stock_count', 'asc'); break;
                case 'stock_desc':$q->orderBy('computed_stock_count', 'desc'); break;
                // MARKER-INV-SORT: price and cost as the list shows them (the shop's own
                // number first); items with none sort last either way
                case 'price_asc':
                case 'price_desc':
                    $e = 'COALESCE(shop_sell_price_cents, catalog_msrp_cents)';
                    $q->orderByRaw("{$e} IS NULL")->orderByRaw($e . ($sort === 'price_asc' ? ' asc' : ' desc'))->orderBy('name');
                    break;
                case 'cost_asc':
                case 'cost_desc':
                    $e = 'COALESCE(received_cost_cents, shop_cost_cents, catalog_cost_cents)';
                    $q->orderByRaw("{$e} IS NULL")->orderByRaw($e . ($sort === 'cost_asc' ? ' asc' : ' desc'))->orderBy('name');
                    break;
                case 'upc_asc':
                case 'upc_desc':
                case 'size_asc':
                case 'size_desc':
                case 'color_asc':
                case 'color_desc':
                    [$col, $dir] = explode('_', $sort);
                    $col = $col === 'upc' ? 'catalog_upc' : $col;
                    $q->orderByRaw("NULLIF({$col}, '') IS NULL")->orderBy($col, $dir)->orderBy('name');
                    break;
                case 'name_asc':
                default:
                    // while searching, best match first.
                    if ($searchUsed !== '') {
                        \App\Support\InventorySearch::rank($q, $searchUsed);
                    }
                    $q->orderBy('name', 'asc');
            }
        }

        // the checkbox column only exists for people who can
        // actually merge; the endpoints check the same capability themselves.
        $canMergeItems = (bool) optional(\Illuminate\Support\Facades\Auth::guard('tenant')->user())
            ->can('inventory.items.merge');
        $posConnected = (bool) \App\Services\Pos\PosPushService::sendingFor($tenant->id); // MARKER-POS-ITEM-SEND (2 Way Data only)

        $total = $deferList ? 0 : (clone $q)->count();
        $items = $deferList ? collect() : $q->forPage($page, $perPage)->get();

        // a blank filtered list is a dead end unless it
        // says what WOULD work. These run only when the result is empty.
        //
        // They deliberately ignore the stock filter: scoping suggestions to
        // the current stock level tends to return nothing at exactly the
        // moment the viewer is stuck, and a suggestion leading to another
        // blank page is worse than no suggestion. The empty state says so,
        // and every suggestion link clears the stock filter.
        //
        // A free-text search that matches nothing is a search problem, not a
        // category problem, so brand/category suggestions stay out of the way.
        $emptyReason       = null;
        $suggestBrands     = [];
        $suggestCategories = [];

        if ($total === 0 && ! $deferList) {
            if ($search !== '') {
                $emptyReason = 'search';
            } else {
                if ($category) {
                    $catIdsForSuggest = $includeSubs
                        ? self::descendantCategoryIds($allCats, $category)
                        : [$category];

                    // shop brand first, catalog as
                    // the fallback, LEFT joined so an item with no catalog row
                    // still counts toward its brand.
                    $suggestBrands = \Illuminate\Support\Facades\DB::table('tenant_inventory_items as it')
                        ->leftJoin('platform_distributor_catalogs as pdc', 'pdc.id', '=', 'it.distributor_catalog_id')
                        ->where('it.tenant_id', $tenant->id)
                        ->where('it.is_active', true)
                        ->whereIn('it.category_id', $catIdsForSuggest)
                        ->whereRaw("COALESCE(NULLIF(it.shop_brand, ''), NULLIF(pdc.manufacturer, '')) IS NOT NULL")
                        ->selectRaw("COALESCE(NULLIF(it.shop_brand, ''), NULLIF(pdc.manufacturer, '')) as name, COUNT(*) as c")
                        ->groupByRaw("COALESCE(NULLIF(it.shop_brand, ''), NULLIF(pdc.manufacturer, ''))")
                        ->orderByDesc('c')
                        ->limit(12)
                        ->get()
                        ->map(fn ($r) => ['name' => $r->name, 'count' => (int) $r->c])
                        ->all();
                }

                if ($brand !== '') {
                    $catNames = collect($allCats)->keyBy(fn ($c) => (string) $c->id);

                    $suggestCategories = \Illuminate\Support\Facades\DB::table('tenant_inventory_items as it')
                        ->join('platform_distributor_catalogs as pdc', 'pdc.id', '=', 'it.distributor_catalog_id')
                        ->where('it.tenant_id', $tenant->id)
                        ->where('it.is_active', true)
                        ->where('pdc.manufacturer', $brand)
                        ->whereNotNull('it.category_id')
                        ->selectRaw('it.category_id, COUNT(*) as c')
                        ->groupBy('it.category_id')
                        ->orderByDesc('c')
                        ->limit(12)
                        ->get()
                        ->map(fn ($r) => [
                            'id'    => (string) $r->category_id,
                            'name'  => $catNames[(string) $r->category_id]->name ?? 'Uncategorised',
                            'count' => (int) $r->c,
                        ])
                        ->filter(fn ($c) => $c['id'] !== (string) $category)
                        ->values()
                        ->all();
                }

                // Nothing to suggest and a stock filter is on — that is the
                // thing standing in the way.
                if (! $suggestBrands && ! $suggestCategories && $stock !== '') {
                    $emptyReason = 'stock';
                }
            }
        }

        // patch-98 hereStocks lookup: item_id => current-location count
        $hereStocks = [];
        if ($hereLocId && $items->isNotEmpty()) {
            $hereStocks = \App\Models\Tenant\TenantInventoryItemLocation::whereIn(
                    'inventory_item_id', $items->pluck('id')
                )
                ->where('location_id', $hereLocId)
                ->pluck('computed_stock_count', 'inventory_item_id')
                ->toArray();
        }

        // per-location stock for every shown item, so a row
        // can say WHERE it is sitting instead of only how many are here.
        $locStocks = [];
        if ($isMultiLocation && $items->isNotEmpty()) {
            foreach (\App\Models\Tenant\TenantInventoryItemLocation::whereIn('inventory_item_id', $items->pluck('id'))
                        ->get(['inventory_item_id', 'location_id', 'computed_stock_count']) as $row) {
                $locStocks[$row->inventory_item_id][$row->location_id] = (int) $row->computed_stock_count;
            }
        }

        // MARKER-INV-FAST-LOAD: filled in after the page opens (frame=filters). The current
        // choice is kept so the filter shows what's applied straight away.
        $brandOptions       = collect($brand !== '' ? [$brand] : []);
        $distributorOptions = collect();

        $categories    = $allCats;
        $hasCategories = $categories->isNotEmpty();

        // roots with their children and rolled-up counts.
        // cached with the other two; the rail counts do not
        // need to be second-accurate.
        $catCounts = \Illuminate\Support\Facades\Cache::remember(
            'inv:catcounts:' . $tenant->id,
            60,
            fn () => TenantInventoryItem::where('tenant_id', $tenant->id)
                ->where('is_active', true) // matches the list's own active filter
                ->whereNotNull('category_id')
                ->selectRaw('category_id, COUNT(*) as c')
                ->groupBy('category_id')
                ->pluck('c', 'category_id')
                ->toArray()
        );

        // this used to walk roots and their direct
        // children ONLY, so anything nested deeper was invisible in the
        // sidebar and absent from the filter even though it held items.
        // Flat-with-depth (not nested) because a <select> can't nest, and
        // it keeps the sidebar, the dropdown and the scope chip reading
        // the same shape.
        $categoryTree = [];
        $walk = function ($parentId, int $depth) use (&$walk, $allCats, $catCounts, &$categoryTree) {
            foreach ($allCats->where('parent_id', $parentId) as $cat) {
                $kids = $allCats->where('parent_id', $cat->id);
                $categoryTree[] = [
                    'cat'      => $cat,
                    'depth'    => $depth,
                    'kids'     => $kids->count(),
                    // Count rolls up the whole subtree, as it always did.
                    'count'    => array_sum(array_map(
                        fn ($id) => $catCounts[$id] ?? 0,
                        self::descendantCategoryIds($allCats, $cat->id)
                    )),
                    // Kept so anything still reading ['children'] gets the
                    // direct children rather than a fatal.
                    'children' => [],
                ];
                $walk($cat->id, $depth + 1);
            }
        };
        $walk(null, 0);

        $posCap = $this->inventoryCapContext($tenant);

        // color and size are empty for most catalogs, and
        // two columns of "—" cost about a fifth of the table width. Decide
        // per result set rather than per tenant, so filtering to a category
        // that does use them still shows them.
        $showColor = $items->contains(fn ($i) => filled($i->color ?? null));
        $showSize  = $items->contains(fn ($i) => filled($i->size ?? null));

        return view('tenant.inventory.index', compact(
            'items', 'categories', 'hasCategories',
            'categoryTree', 'includeSubs', 'locStocks', 'allLocations',
            'showColor', 'showSize',
            'archived',
            'total', 'search', 'category', 'stock', 'sort', 'page', 'perPage',
            'searchCorrected', 'searchMissing',
            'perPageAllowed',
            'canMergeItems',
            'posConnected',
            'emptyReason', 'suggestBrands', 'suggestCategories',
            'brand', 'distributor', 'brandOptions', 'distributorOptions',
            'posCap',
            'currentLocation', 'isMultiLocation', 'hereStocks',
            'deferList', 'catCounts'
        ));
    }

    /** The stock-level filter: '', 'in', 'low', 'out' (archived is handled by the caller). */
    private static function applyStockFilter($q, string $stock, ?string $hereLocId): void
    {
        if ($stock === 'low') {
            if ($hereLocId) {
                // match the dashboard low-stock count. An item is
                // low at this location if its location row's stock is <= the EFFECTIVE
                // threshold (location override, else item-level), OR — when it has no
                // row at this location yet — it qualifies at the item level. The old
                // check required a location-level threshold, so item-level-only items
                // were counted on the dashboard but missing here (empty page).
                $q->where(function ($outer) use ($hereLocId) {
                    $outer->whereHas('locations', function ($w) use ($hereLocId) {
                        $w->where('location_id', $hereLocId)
                          ->whereRaw('COALESCE(tenant_inventory_item_locations.shop_reorder_threshold, tenant_inventory_items.shop_reorder_threshold) IS NOT NULL')
                          ->whereRaw('tenant_inventory_item_locations.computed_stock_count <= COALESCE(tenant_inventory_item_locations.shop_reorder_threshold, tenant_inventory_items.shop_reorder_threshold)');
                    })->orWhere(function ($q2) use ($hereLocId) {
                        $q2->whereDoesntHave('locations', function ($w) use ($hereLocId) {
                                $w->where('location_id', $hereLocId);
                            })
                           ->whereNotNull('shop_reorder_threshold')
                           ->whereColumn('computed_stock_count', '<=', 'shop_reorder_threshold');
                    });
                });
            } else {
                $q->whereNotNull('shop_reorder_threshold')
                  ->whereColumn('computed_stock_count', '<=', 'shop_reorder_threshold');
            }
        } elseif ($stock === 'out') {
            if ($hereLocId) {
                $q->whereHas('locations', function ($w) use ($hereLocId) {
                    $w->where('location_id', $hereLocId)
                      ->where('computed_stock_count', '<=', 0);
                });
            } else {
                $q->where('computed_stock_count', '<=', 0);
            }
        } elseif ($stock === 'in') {
            // what the shop actually holds. Mirrors the
            // 'out' branch: with a location in scope the question is about
            // THAT location's shelf, not the sum across the company. An item
            // with no row at this location has never been stocked here, so it
            // is correctly absent rather than counted as zero.
            if ($hereLocId) {
                $q->whereHas('locations', function ($w) use ($hereLocId) {
                    $w->where('location_id', $hereLocId)
                      ->where('computed_stock_count', '>', 0);
                });
            } else {
                $q->where('computed_stock_count', '>', 0);
            }
        }
    }

    /**
     * MARKER-INV-FAST-LOAD: the numbers strip: every active item, and how many are in stock,
     * low and out, counted the same way the stock filter lists them.
     */
    private function stripCounts($tenant, ?array $catIds, ?string $hereLocId): array
    {
        $base = function () use ($tenant, $catIds) {
            $q = TenantInventoryItem::where('tenant_id', $tenant->id)->where('is_active', true);
            if ($catIds) {
                $q->whereIn('category_id', $catIds);
            }
            return $q;
        };
        $out = ['items' => $base()->count()];
        foreach (['in', 'low', 'out'] as $k) {
            $q = $base();
            self::applyStockFilter($q, $k, $hereLocId);
            $out[$k] = $q->count();
        }

        return $out;
    }

    /**
     * MARKER-INV-FAST-LOAD: brand and vendor choices for the filter row. Slow on a big
     * catalog (about 2 and 1 seconds cold), so the page asks for them after it opens, and
     * they're kept 10 minutes.
     */
    private function filterOptions($tenant): array
    {
        $brands = \Illuminate\Support\Facades\Cache::remember(
            'inv:brands:v3:' . $tenant->id,
            600,
            fn () => \App\Models\PlatformDistributorCatalog::query()
                ->whereIn('id', function ($w) use ($tenant) {
                    $w->select('distributor_catalog_id')
                      ->from('tenant_inventory_items')
                      ->where('tenant_id', $tenant->id)
                      ->whereNotNull('distributor_catalog_id');
                })
                ->whereNotNull('manufacturer')->where('manufacturer', '!=', '')
                ->distinct()->orderBy('manufacturer')->pluck('manufacturer')
                // plus the shop's own brands, which no catalog knows about
                ->concat(
                    TenantInventoryItem::where('tenant_id', $tenant->id)
                        ->whereNotNull('shop_brand')->where('shop_brand', '!=', '')
                        ->distinct()->orderBy('shop_brand')->pluck('shop_brand')
                )
                ->unique(fn ($b) => mb_strtolower(trim((string) $b)))
                ->sort(fn ($a, $b) => strcasecmp((string) $a, (string) $b))
                ->values()->all()
        );
        // every vendor that has items, keyed by id so a renamed vendor keeps its filter
        $vendors = \Illuminate\Support\Facades\Cache::remember(
            'inv:vendors:v3:' . $tenant->id,
            600,
            fn () => \Illuminate\Support\Facades\DB::table('tenant_inventory_item_vendors as iv')
                ->join('tenant_inventory_items as it', 'it.id', '=', 'iv.inventory_item_id')
                ->join('tenant_vendors as v', 'v.id', '=', 'iv.vendor_id')
                ->where('it.tenant_id', $tenant->id)
                ->distinct()->orderBy('v.name')
                ->pluck('v.name', 'v.id')->all()
        );

        return ['brands' => $brands, 'vendors' => collect($vendors)->map(fn ($n, $id) => ['id' => (string) $id, 'name' => (string) $n])->values()->all()];
    }

    /**
     * a category id plus every id beneath it, at any depth.
     * Walks the already-loaded collection, so no extra queries and no
     * recursion into another tenant's rows.
     */
    protected static function descendantCategoryIds($cats, string $rootId): array
    {
        $ids   = [$rootId];
        $queue = [$rootId];

        while ($queue) {
            $parentId = array_shift($queue);
            foreach ($cats->where('parent_id', $parentId) as $child) {
                if (! in_array($child->id, $ids, true)) {
                    $ids[]   = $child->id;
                    $queue[] = $child->id;
                }
            }
        }

        return $ids;
    }

    /**
     * items with no category, for bulk assignment.
     */
    /**
     * bucket worklist + size sub-groups + destination tree.
     */
    /**
     * categories as roots with their children, for a
     * select that shows nesting instead of a flat alphabetical jumble.
     *
     * Returns a flat list of ['cat' => model, 'depth' => 0|1] so the view
     * stays simple. Orphans — a category whose parent is missing or
     * inactive — are appended at depth 0 rather than dropped; an item you
     * cannot file is worse than a category shown in the wrong place.
     *
     * @return array<int, array{cat: TenantInventoryCategory, depth: int}>
     */
    public static function categoryOptions(string $tenantId): array
    {
        // walks the whole tree. This emitted roots and
        // their direct children, then appended anything unseen to the END, so
        // a grandchild ("27.5 / 650b" under "tires" under "Parts") landed in a
        // clump at the bottom instead of nested under its parent.
        $all = TenantInventoryCategory::where('tenant_id', $tenantId)
            ->orderBy('sort_order')->orderBy('name')->get();

        $byParent = [];
        foreach ($all as $c) {
            $byParent[$c->parent_id ?? ''][] = $c;
        }

        $out  = [];
        $seen = [];

        $walk = function ($parentKey, int $depth) use (&$walk, &$out, &$seen, $byParent) {
            foreach ($byParent[$parentKey] ?? [] as $c) {
                if (isset($seen[$c->id]) || $depth > 8) {
                    continue;
                }
                $seen[$c->id] = true;
                $out[] = ['cat' => $c, 'depth' => $depth];
                $walk($c->id, $depth + 1);
            }
        };

        $walk('', 0);

        foreach ($all as $c) {
            if (! isset($seen[$c->id])) {
                $out[] = ['cat' => $c, 'depth' => 0];
            }
        }

        return $out;
    }

    public function uncategorized(Request $request): View
    {
        $tenant = tenant();
        $catTable = 'platform_distributor_catalogs';

        $bucket = trim((string) $request->query('bucket', ''));
        // attr '' means "not chosen, use the default";
        // 'none' means the user turned the row off. Neither is remembered.
        $attrKey = trim((string) $request->query('attr', ''));
        $attrVal = trim((string) $request->query('val', '')) ?: null;

        // buckets group by the item's SOURCE, whichever
        // kind it has: a distributor's catalog category, or the category string
        // a CSV import kept. One list, one flow — an imported item used to
        // appear here AND on a separate mappings tab, with two ways to assign
        // it. The key carries the kind so two sources can use the same word.
        $bucketRows = TenantInventoryItem::query()
            ->where('tenant_inventory_items.tenant_id', $tenant->id)
            ->whereNull('tenant_inventory_items.category_id')
            ->leftJoin($catTable . ' as c', 'tenant_inventory_items.distributor_catalog_id', '=', 'c.id')
            ->selectRaw('c.category as cat, c.distributor_code as dist, count(*) as n')
            ->groupBy('c.category', 'c.distributor_code')
            ->get();

        $importRows = TenantInventoryItem::query()
            ->where('tenant_id', $tenant->id)
            ->whereNull('category_id')
            ->whereNotNull('source_category')
            ->where('source_category', '!=', '')
            ->selectRaw('source_category as cat, source_name as src, count(*) as n')
            ->groupBy('source_category', 'source_name')
            ->get();

        $buckets = [];
        $noneCount = 0;

        foreach ($bucketRows as $r) {
            if ($r->cat === null || $r->cat === '') { $noneCount += (int) $r->n; continue; }
            $buckets[] = ['key' => 'cat:' . $r->cat, 'label' => $r->cat,
                          'count' => (int) $r->n, 'source' => $r->dist ?: 'catalog', 'kind' => 'catalog'];
        }
        foreach ($importRows as $r) {
            $buckets[] = ['key' => 'src:' . $r->cat, 'label' => $r->cat,
                          'count' => (int) $r->n, 'source' => $r->src ?: 'import', 'kind' => 'import'];
        }

        // An item with a catalog category AND an import string is counted in
        // both, so the none-count must exclude anything with either.
        $noneCount = TenantInventoryItem::query()
            ->where('tenant_id', $tenant->id)->whereNull('category_id')
            ->where(function ($w) { $w->whereNull('source_category')->orWhere('source_category', ''); })
            ->where(function ($w) use ($catTable) {
                $w->whereNull('distributor_catalog_id')
                  ->orWhereHas('distributorCatalog', fn ($x) => $x->whereNull('category')->orWhere('category', ''));
            })
            ->count();

        usort($buckets, fn ($a, $b) => $b['count'] <=> $a['count']);
        $total = TenantInventoryItem::where('tenant_id', $tenant->id)->whereNull('category_id')->count();

        if ($bucket === '') { $bucket = $buckets[0]['key'] ?? '__none__'; }

        // a key is "cat:<catalog category>" or
        // "src:<import string>". Bare keys from an older link still resolve as
        // catalog, so a bookmarked URL does not 404 into an empty bucket.
        $bucketKind = 'catalog';
        $bucketName = $bucket;
        if (str_starts_with($bucket, 'src:'))      { $bucketKind = 'import';  $bucketName = substr($bucket, 4); }
        elseif (str_starts_with($bucket, 'cat:'))  { $bucketKind = 'catalog'; $bucketName = substr($bucket, 4); }

        // Active bucket worklist (bounded).
        $wq = TenantInventoryItem::query()->with('distributorCatalog')
            ->where('tenant_id', $tenant->id)->whereNull('category_id');
        if ($bucket === '__none__') {
            $wq->where(function ($w) { $w->whereNull('source_category')->orWhere('source_category', ''); })
               ->where(function ($w) {
                   $w->whereNull('distributor_catalog_id')
                     ->orWhereHas('distributorCatalog', fn ($x) => $x->whereNull('category')->orWhere('category', ''));
               });
        } elseif ($bucketKind === 'import') {
            $wq->where('source_category', $bucketName);
        } else {
            $wq->whereHas('distributorCatalog', fn ($x) => $x->where('category', $bucketName));
        }
        // narrow to one source, then carve by keyword.
        // The big bucket mixes tonight's import with everything that never had
        // a catalog category, so a keyword alone would sweep both.
        $sourceKey = trim((string) $request->query('src', ''));
        $keyword   = trim((string) $request->query('kw', ''));
        $kwSku     = $request->boolean('kwsku');

        // Which sources are present in THIS bucket, with counts. Vendors and
        // imports both, because an item arrives by one or the other.
        // aggregate over a SUBQUERY of the bucket's
        // ids rather than cloning the bucket query and joining onto it. The
        // base query's predicates are unqualified (tenant_id, category_id,
        // source_category), and tenant_vendors carries tenant_id too, so the
        // join made them ambiguous and MySQL refused the whole page.
        $bucketIds = (clone $wq)->select('tenant_inventory_items.id');

        $vendorCounts = \Illuminate\Support\Facades\DB::table('tenant_inventory_item_vendors as sv')
            ->join('tenant_vendors as sven', 'sven.id', '=', 'sv.vendor_id')
            ->whereIn('sv.inventory_item_id', $bucketIds)
            ->groupBy('sven.id', 'sven.name')
            ->orderByDesc('c')
            ->limit(40)
            ->get([
                'sven.id as vid',
                'sven.name as label',
                \Illuminate\Support\Facades\DB::raw('COUNT(DISTINCT sv.inventory_item_id) as c'),
            ]);

        $withVendor = \Illuminate\Support\Facades\DB::table('tenant_inventory_item_vendors as sv2')
            ->whereIn('sv2.inventory_item_id', (clone $wq)->select('tenant_inventory_items.id'))
            ->distinct()->count('sv2.inventory_item_id');

        $sourceOptions = $vendorCounts->map(fn ($r) => (object) [
            'k' => 'v:' . $r->vid, 'label' => $r->label, 'c' => (int) $r->c,
        ]);

        // Items in this bucket with no vendor at all — the older stock that
        // shares the pile with an import. Counted here rather than from
        // $bucketTotal, which is computed further down the action.
        $noVendor = max(0, (clone $wq)->count() - $withVendor);
        if ($noVendor > 0) {
            $sourceOptions = $sourceOptions->push((object) [
                'k' => 'none', 'label' => 'No vendor', 'c' => $noVendor,
            ])->sortByDesc('c')->values();
        }

        if ($sourceKey !== '' && str_starts_with($sourceKey, 'v:')) {
            $vid = substr($sourceKey, 2);
            $wq->whereExists(function ($w) use ($vid) {
                $w->selectRaw('1')->from('tenant_inventory_item_vendors as vf')
                  ->whereColumn('vf.inventory_item_id', 'tenant_inventory_items.id')
                  ->where('vf.vendor_id', $vid);
            });
        } elseif ($sourceKey === 'none') {
            $wq->whereNotExists(function ($w) {
                $w->selectRaw('1')->from('tenant_inventory_item_vendors as vf')
                  ->whereColumn('vf.inventory_item_id', 'tenant_inventory_items.id');
            });
        }

        $narrowedTotal = (clone $wq)->count();

        if ($keyword !== '') {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $keyword) . '%';
            $wq->where(function ($w) use ($like, $kwSku) {
                $w->where('name', 'like', $like);
                if ($kwSku) { $w->orWhere('sku', 'like', $like)->orWhere('catalog_mpn', 'like', $like); }
            });
        }

        $matchCount = $keyword !== '' ? (clone $wq)->count() : $narrowedTotal;

        // Keywords already worked through in this bucket, from the ledger —
        // no second table, and they undo through the existing rail.
        $triedKeywords = \Illuminate\Support\Facades\DB::table('tenant_category_assignments')
            ->where('tenant_id', $tenant->id)
            ->where('bucket_key', $bucket)
            ->whereNull('undone_at')
            ->whereNotNull('keyword')->where('keyword', '!=', '')
            ->selectRaw('keyword, COUNT(*) as n, MAX(created_at) as last')
            ->groupBy('keyword')->orderByDesc('last')->limit(12)->get();

        $all = $wq->orderBy('name')->limit(500)->get();
        // the view shows the name, never the prefixed key.
        // $bucketLabel feeds the heading and predates the
        // cat:/src: keys, so it was printing "cat:Crankset".
        $activeBucketLabel  = $bucket === '__none__' ? 'No catalog signal' : $bucketName;
        $bucketLabel        = $activeBucketLabel;
        $activeBucketKind   = $bucketKind;
        $activeBucketSource = collect($buckets)->firstWhere('key', $bucket)['source'] ?? null;

        $bucketTotal = $all->count();

        // tally every attribute across the bucket, then
        // rank them. Coverage alone is not enough: on Wheels, Position
        // (100%/3) and Rim Color (100%/4) beat Wheel Diameter on coverage
        // and would win a coverage-only race, giving a three-way split
        // nobody wants. Hence a floor on distinct values as well.
        $tally = [];
        foreach ($all as $it) {
            $cat = $it->distributorCatalog;
            if (! $cat) { continue; }

            $seen = [];
            foreach (($cat->attributes ?? []) as $a) {
                if (! is_array($a) || ! isset($a['Name'])) { continue; }
                $name = trim((string) $a['Name']);
                $val  = trim((string) ($a['Value'] ?? ''));
                if ($name === '' || $val === '' || isset($seen[$name])) { continue; }
                $seen[$name] = true;                       // one row counts once
                $tally[$name]['rows'] = ($tally[$name]['rows'] ?? 0) + 1;
                $tally[$name]['vals'][$val] = ($tally[$name]['vals'][$val] ?? 0) + 1;
            }

            // Brand is not an attribute. It is offered because it is often
            // the only usable grouping, and deliberately never ranked.
            $brand = trim((string) ($cat->manufacturer ?? ''));
            if ($brand !== '') {
                $tally['__brand']['rows'] = ($tally['__brand']['rows'] ?? 0) + 1;
                $tally['__brand']['vals'][$brand] = ($tally['__brand']['vals'][$brand] ?? 0) + 1;
            }
        }

        $denom = max(1, $bucketTotal);
        $attrOptions = [];
        foreach ($tally as $name => $t) {
            $isBrand = $name === '__brand';
            $cov  = (int) round((($t['rows'] ?? 0) / $denom) * 100);
            $vals = count($t['vals'] ?? []);

            $qualifies = ! $isBrand && $cov >= 60 && $vals >= 5 && $vals <= 60;
            $reason = '';
            if (! $qualifies) {
                if ($isBrand)          { $reason = 'not an attribute'; }
                elseif ($cov < 60)     { $reason = 'covers only ' . $cov . '%'; }
                elseif ($vals < 5)     { $reason = 'only ' . $vals . ' values'; }
                else                   { $reason = $vals . ' values — too many'; }
            }

            $attrOptions[] = [
                'key' => $name, 'label' => $isBrand ? 'Brand' : $name,
                'cov' => $cov, 'vals' => $vals,
                'qualifies' => $qualifies, 'reason' => $reason, 'brand' => $isBrand,
            ];
        }

        usort($attrOptions, function ($a, $b) {
            if ($a['qualifies'] !== $b['qualifies']) { return $b['qualifies'] <=> $a['qualifies']; }
            return ($b['cov'] <=> $a['cov']) ?: ($b['vals'] <=> $a['vals']);
        });

        // Default: the top qualifier, or nothing.
        if ($attrKey === '') {
            $top = null;
            foreach ($attrOptions as $o) { if ($o['qualifies']) { $top = $o['key']; break; } }
            $attrKey = $top ?? 'none';
        }
        $known = array_column($attrOptions, 'key');
        if ($attrKey !== 'none' && ! in_array($attrKey, $known, true)) { $attrKey = 'none'; }

        $activeAttr = $attrKey === 'none' ? null : $attrKey;
        $activeAttrLabel = 'Value';
        foreach ($attrOptions as $o) {
            if ($o['key'] === $activeAttr) { $activeAttrLabel = $o['label']; break; }
        }

        // every attribute's value counts, and every
        // row's values, go to the browser so switching attribute and picking a
        // value are both instant. The bucket is capped at 500 rows, so this is
        // a few tens of KB, not a page weight problem.
        $valuesByAttr = [];
        foreach ($tally as $name => $t) {
            $vals = $t['vals'] ?? [];
            arsort($vals);
            $valuesByAttr[$name] = $vals;
        }

        foreach ($all as $it) {
            $vals = [];
            $cat  = $it->distributorCatalog;
            if ($cat) {
                foreach (($cat->attributes ?? []) as $a) {
                    if (! is_array($a) || ! isset($a['Name'])) { continue; }
                    $n = trim((string) $a['Name']);
                    $v = trim((string) ($a['Value'] ?? ''));
                    if ($n !== '' && $v !== '' && ! isset($vals[$n])) { $vals[$n] = $v; }
                }
                $brand = trim((string) ($cat->manufacturer ?? ''));
                if ($brand !== '') { $vals['__brand'] = $brand; }
            }
            $it->_attrs = $vals;
            $it->_val   = $activeAttr !== null ? ($vals[$activeAttr] ?? '') : '';
        }

        // No server-side filtering — the browser hides rows.
        $items = $all;

        // Category tree (nested by parent_id) with item counts.
        $cats = TenantInventoryCategory::where('tenant_id', $tenant->id)->orderBy('name')->get();
        $countsByCat = TenantInventoryItem::where('tenant_id', $tenant->id)
            ->whereNotNull('category_id')->selectRaw('category_id, count(*) as n')
            ->groupBy('category_id')->pluck('n', 'category_id');
        $tree = $this->buildCategoryTree($cats, $countsByCat);
        $pathMap = collect($tree)->keyBy('id');

        // Recently used destinations (session).
        $recentIds = collect(session('inv_recent_categories', []))->take(5)->values();
        $recent = $recentIds->map(fn ($id) => $cats->firstWhere('id', $id))->filter()->values();
        $recent->each(function ($c) use ($pathMap, $countsByCat) {
            $c->_path  = $pathMap[$c->id]['path'] ?? $c->name;
            $c->_count = (int) ($countsByCat[$c->id] ?? 0);
        });

        // recent assignments for the rail, and a suggestion
        // per bucket from this shop's own history.
        $assignments = \Illuminate\Support\Facades\DB::table('tenant_category_assignments')
            ->where('tenant_id', $tenant->id)->orderByDesc('created_at')->limit(6)->get();
        $suggest = app(\App\Services\Tenant\CategorySuggestService::class);
        $suggestions = $suggest->forBuckets($tenant->id, array_column($buckets, 'key'));
        $activeSuggestion = $suggestions[$bucket] ?? null;
        if ($activeSuggestion) {
            $activeSuggestion['path'] = collect($tree)->firstWhere('id', $activeSuggestion['category_id'])['path'] ?? $activeSuggestion['category_name'];
        }

        return view('tenant.inventory.uncategorized', [
            'assignments' => $assignments, 'suggestions' => $suggestions, 'activeSuggestion' => $activeSuggestion,
            'activeBucketLabel' => $activeBucketLabel, 'activeBucketKind' => $activeBucketKind, 'activeBucketSource' => $activeBucketSource,
            'buckets' => $buckets, 'noneCount' => $noneCount, 'total' => $total,
            'activeBucket' => $bucket, 'items' => $items,
            'attrOptions' => $attrOptions, 'activeAttr' => $activeAttr,
            'activeAttrLabel' => $activeAttrLabel, 'valuesByAttr' => $valuesByAttr,
            'bucketTotal' => $bucketTotal,
            'tree' => $tree, 'recent' => $recent,
            'sourceOptions' => $sourceOptions, 'activeSource' => $sourceKey,
            'keyword' => $keyword, 'kwSku' => $kwSku,
            'matchCount' => $matchCount, 'narrowedTotal' => $narrowedTotal,
            'triedKeywords' => $triedKeywords,
        ]);
    }

    /** Flatten tenant categories into a pre-ordered tree with depth + path + count. */
    private function buildCategoryTree($cats, $counts, $parentId = null, int $depth = 0, string $parentPath = ''): array
    {
        $out = [];
        $children = $parentId === null
            ? $cats->whereNull('parent_id')
            : $cats->where('parent_id', $parentId);
        foreach ($children as $c) {
            $path = $parentPath === '' ? $c->name : ($parentPath . ' › ' . $c->name);
            $out[] = ['id' => $c->id, 'name' => $c->name, 'depth' => $depth,
                      'path' => $path, 'count' => (int) ($counts[$c->id] ?? 0)];
            $out = array_merge($out, $this->buildCategoryTree($cats, $counts, $c->id, $depth + 1, $path));
        }
        return $out;
    }

    /**
     * reverse one assignment. Restores each item's prior
     * category; an item whose category has since been changed by hand is
     * kept and counted, not clobbered.
     */
    /** what an assignment touched, for the undo preview. */
    public function uncategorizedAssignmentItems(Request $request, string $id)
    {
        $tenant = tenant();
        $a = \Illuminate\Support\Facades\DB::table('tenant_category_assignments')
            ->where('tenant_id', $tenant->id)->where('id', $id)->first();
        abort_unless($a, 404);

        $rows = \Illuminate\Support\Facades\DB::table('tenant_category_assignment_items as ai')
            ->join('tenant_inventory_items as i', 'i.id', '=', 'ai.item_id')
            ->leftJoin('tenant_inventory_categories as pc', 'pc.id', '=', 'ai.prior_category_id')
            ->where('ai.assignment_id', $a->id)
            ->orderBy('i.name')->limit(300)
            ->get(['i.id', 'i.name', 'i.sku', 'i.category_id', 'ai.restored_at', 'pc.name as prior_name']);

        $kept = 0;
        $items = $rows->map(function ($r) use ($a, &$kept) {
            $changedSince = (string) $r->category_id !== (string) $a->category_id && ! $r->restored_at;
            if ($changedSince) $kept++;
            return ['name' => $r->name, 'sku' => $r->sku, 'back_to' => $r->prior_name ?: 'Uncategorized',
                    'restored' => (bool) $r->restored_at, 'changed_since' => $changedSince];
        });

        return response()->json([
            'count' => (int) $a->item_count, 'shown' => $items->count(), 'kept' => $kept,
            'category' => $a->category_name, 'bucket' => $a->bucket_key, 'undone' => (bool) $a->undone_at,
            'items' => $items,
        ]);
    }

    public function uncategorizedUndo(Request $request, string $id): RedirectResponse
    {
        $tenant = tenant();
        $a = \Illuminate\Support\Facades\DB::table('tenant_category_assignments')
            ->where('tenant_id', $tenant->id)->where('id', $id)->first();
        if (! $a) {
            return back()->with('flash', ['type' => 'error', 'message' => 'That assignment is gone.']);
        }
        if ($a->undone_at) {
            return back()->with('flash', ['type' => 'info', 'message' => 'Already undone.']);
        }

        $restored = 0; $kept = 0;
        \Illuminate\Support\Facades\DB::table('tenant_category_assignment_items')
            ->where('assignment_id', $a->id)->whereNull('restored_at')
            ->orderBy('id')->chunkById(500, function ($rows) use (&$restored, &$kept, $a, $tenant) {
                foreach ($rows as $r) {
                    $item = TenantInventoryItem::where('tenant_id', $tenant->id)->find($r->item_id);
                    if (! $item) { $kept++; continue; }
                    if ((string) $item->category_id !== (string) $a->category_id) {
                        $kept++;   // changed by hand since — theirs now
                        continue;
                    }
                    $item->update(['category_id' => $r->prior_category_id]);
                    \Illuminate\Support\Facades\DB::table('tenant_category_assignment_items')
                        ->where('id', $r->id)->update(['restored_at' => now()]);
                    $restored++;
                }
            });

        \Illuminate\Support\Facades\DB::table('tenant_category_assignments')->where('id', $a->id)
            ->update(['undone_at' => now(), 'kept_count' => $kept, 'updated_at' => now()]);

        // The rule this taught is unlearned too — it was wrong.
        if ($a->bucket_key) {
            \Illuminate\Support\Facades\DB::table('tenant_bucket_rules')
                ->where('tenant_id', $tenant->id)->where('bucket_key', $a->bucket_key)
                ->where('category_id', $a->category_id)->delete();
        }

        return back()->with('flash', ['type' => 'success',
            // MARKER-INV-BULK: the selection bar uses this undo too, where items had categories before
            'message' => "Undone: {$restored} " . \Illuminate\Support\Str::plural('item', $restored) . " back where they were" . ($kept ? ", {$kept} kept (changed since)." : '.')]);
    }

    public function uncategorizedAssign(Request $request): RedirectResponse
    {
        $tenant = tenant();

        $data = $request->validate([
            'category_id' => ['required', 'uuid', \Illuminate\Validation\Rule::exists('tenant_inventory_categories', 'id')
                ->where(fn ($q) => $q->where('tenant_id', $tenant->id))],
            'item_ids'    => ['nullable', 'array'],
            'item_ids.*'  => ['uuid'],
            'select_all'  => ['nullable', 'boolean'],
            'f_brand'     => ['nullable', 'string', 'max:128'],
            'f_cat'       => ['nullable', 'string', 'max:128'],
            'f_q'         => ['nullable', 'string', 'max:128'],
        ]);

        $category = TenantInventoryCategory::where('tenant_id', $tenant->id)
            ->where('id', $data['category_id'])->first();
        if (! $category) {
            return back()->with('flash', ['type' => 'error', 'message' => 'Category not found.']);
        }

        $q = TenantInventoryItem::query()
            ->where('tenant_id', $tenant->id)
            ->whereNull('category_id');

        if ($request->boolean('select_all')) {
            if (filled($data['f_brand'] ?? null)) {
                $q->whereHas('distributorCatalog', fn ($w) => $w->where('manufacturer', $data['f_brand']));
            }
            if (filled($data['f_cat'] ?? null)) {
                // "assign all in this bucket" must follow
                // the bucket's KIND. Scoping an import bucket as a catalog
                // category matched nothing, so select-all silently assigned
                // only the ticked rows.
                if ($bucketKind === 'import') {
                    $q->where('source_category', $bucketKey);
                } else {
                    $q->whereHas('distributorCatalog', fn ($w) => $w->where('category', $bucketKey));
                }
            }
            if (filled($data['f_q'] ?? null)) {
                $s = $data['f_q'];
                $q->where(function ($w) use ($s) { // tokenized
                    foreach (array_filter(preg_split('/\s+/', $s)) as $t) {
                        // same four identifiers as the list.
                        $w->whereRaw("CONCAT_WS(' ', name, display_subtitle, sku, catalog_upc, catalog_ean, catalog_mpn) LIKE ?", ['%' . $t . '%']);
                    }
                });
            }
        } else {
            $q->whereIn('id', $data['item_ids'] ?? []);
        }

        // record what each item had BEFORE, so this can be
        // undone. One batch row, one ledger row per item.
        $rows = (clone $q)->get(['id', 'category_id']);
        $assignmentId = (string) \Illuminate\Support\Str::uuid();
        // the scope carries its kind; the ledger keeps
        // the bare string, as before.
        $rawBucket = trim((string) ($data['f_cat'] ?? $request->input('bucket', '')));
        $bucketKind = str_starts_with($rawBucket, 'src:') ? 'import' : 'catalog';
        $bucketKey  = preg_replace('/^(src|cat):/', '', $rawBucket);

        \Illuminate\Support\Facades\DB::transaction(function () use ($rows, $assignmentId, $tenant, $category, $bucketKey, $request, $q) {
            \Illuminate\Support\Facades\DB::table('tenant_category_assignments')->insert([
            // what was searched, so the screen can
            // show which words have been worked through in this bucket.
            'keyword'    => trim((string) $request->input('kw', '')) ?: null,
            'source_key' => trim((string) $request->input('src', '')) ?: null,
                'id' => $assignmentId, 'tenant_id' => $tenant->id,
                'bucket_key' => $bucketKey !== '' ? $bucketKey : null,
                'category_id' => $category->id, 'category_name' => $category->name,
                'item_count' => $rows->count(),
                'source' => in_array($request->input('source'), ['rule', 'model'], true) ? $request->input('source') : 'hand',
                'created_by' => auth('tenant')->id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($rows->chunk(500) as $chunk) {
                \Illuminate\Support\Facades\DB::table('tenant_category_assignment_items')->insert(
                    $chunk->map(fn ($r) => ['id' => (string) \Illuminate\Support\Str::uuid(), 'assignment_id' => $assignmentId,
                                           'item_id' => $r->id, 'prior_category_id' => $r->category_id])->all()
                );
            }
        });

        $count = $q->update(['category_id' => $category->id]);

        // learn the rule. Picking something else next time
        // overwrites it, so a wrong first guess never sticks.
        // only a WHOLE-bucket assignment teaches a rule. A
        // partial one (47 of 1,839, split by size) says nothing about the
        // bucket, and learning from it produced "assign all 1,839 to 27.5".
        // no learning. A bucket almost never maps whole:
        // assigning one size out of "Tires" taught "all Tires -> 27.5 / 650b",
        // and against no distributor in particular, so it spoke for every
        // catalog at once. Mapping is something the shop does deliberately on
        // the Category mappings page, not something inferred here.

        // Remember this destination for quick re-pick (most-recent first, capped).
        $recent = collect(session('inv_recent_categories', []))
            ->reject(fn ($id) => $id === $category->id)
            ->prepend($category->id)->take(8)->values()->all();
        session(['inv_recent_categories' => $recent]);

        return back()->with('flash', [
            'type' => 'success',
            'message' => "Assigned {$count} item(s) to {$category->name}.",
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $tenant = tenant();
        $this->assertRetailEnabled($tenant);

        // POS hard cap: block reaching the form when at or over.
        // Edits to existing items remain unaffected (only adds blocked).
        if (!$this->inventoryAddIsAllowed($tenant)) {
            return redirect()->route('tenant.inventory.index')
                ->with('flash', [
                    'type'    => 'error',
                    'message' => 'You\'ve reached the ' . self::POS_INVENTORY_HARD_CAP . '-item inventory cap on your current plan. Add the POS add-on for unlimited inventory; existing items keep working.',
                ]);
        }

        // same parent/children shape the index filter
        // uses, so the picker reads like the rest of inventory.
        $categories = self::categoryOptions($tenant->id);

        // an item can come from several vendors,
        // same as everywhere else in the system.
        $vendors = \App\Models\Tenant\TenantVendor::where('tenant_id', $tenant->id)
            ->where('is_active', true)->orderBy('name')->get();

        // categoryOptions() is declared `: array` and returns
        // one. Calling ->isEmpty() on it fataled every visit to Add Item.
        if (empty($categories)) {
            return redirect()->route('tenant.inventory.categories.index')
                ->with('flash', ['type' => 'info', 'message' => 'Create at least one category before adding items.']);
        }

        // _sources.blade.php loops $vendors.
        return view('tenant.inventory.create', compact('categories', 'vendors'));
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = tenant();
        $this->assertRetailEnabled($tenant);

        // POS hard cap: defense in depth — even if create() was bypassed,
        // refuse to actually write the 121st item.
        if (!$this->inventoryAddIsAllowed($tenant)) {
            return redirect()->route('tenant.inventory.index')
                ->with('flash', [
                    'type'    => 'error',
                    'message' => 'You\'ve reached the ' . self::POS_INVENTORY_HARD_CAP . '-item inventory cap on your current plan. Add the POS add-on for unlimited inventory; existing items keep working.',
                ]);
        }

        $data = $request->validate([
            'category_id'           => ['required', 'uuid', \Illuminate\Validation\Rule::exists('tenant_inventory_categories', 'id')
                ->where(fn ($q) => $q->where('tenant_id', $tenant->id))],
            'sku'                   => ['required', 'string', 'max:64'],
            'name'                  => ['required', 'string', 'max:255'],
            // stored as typed, trimmed only. No
            // check-digit rule: a supplier's own 8-digit code in the barcode
            // box is better saved than argued with.
            'catalog_upc'            => ['nullable', 'string', 'max:32'],
            'catalog_ean'            => ['nullable', 'string', 'max:32'],
            'catalog_mpn'            => ['nullable', 'string', 'max:64'],
            'description'           => ['nullable', 'string'],
            'color'                 => ['nullable', 'string', 'max:60'],
            'size'                  => ['nullable', 'string', 'max:60'],
            'shop_cost_dollars'     => ['nullable', 'numeric', 'min:0'],
            'shop_sell_price_dollars' => ['nullable', 'numeric', 'min:0'],
            'compare_at_dollars'      => ['nullable', 'numeric', 'min:0'], // MARKER-SHOP-SEARCH-V2
            'shop_case_quantity'    => ['nullable', 'integer', 'min:1'],
            'shop_reorder_threshold' => ['nullable', 'integer', 'min:0'],
            'shop_reorder_quantity' => ['nullable', 'integer', 'min:1'],
            'shop_bin_location'     => ['nullable', 'string', 'max:50'],
            'allow_oversell'        => ['nullable', 'boolean'],
            'initial_stock'         => ['nullable', 'integer', 'min:0'],
        ]);

        // Verify category belongs to tenant (defense in depth)
        $category = TenantInventoryCategory::where('tenant_id', $tenant->id)
            ->where('id', $data['category_id'])
            ->firstOrFail();

        // a barcode already in inventory (as UPC,
        // EAN, a barcode-SKU or a merged-away code) is the same product. Stop
        // and say which item, instead of creating a second copy. "It's a
        // different product" resubmits with duplicate_ok and is logged.
        $dupKeys = \App\Support\Barcode::keys($data['sku'], $data['catalog_upc'] ?? null, $data['catalog_ean'] ?? null);
        if ($dupKeys) {
            $hits = \App\Support\Barcode::itemsFor($tenant->id, $dupKeys);
            if ($hits && ! $request->boolean('duplicate_ok')) {
                $dup = reset($hits);
                return back()->withInput()->with('barcode_duplicate', [
                    'id'    => $dup->id,
                    'name'  => $dup->name,
                    'price' => $dup->effectiveSellPriceCents(),
                    'stock' => (int) ($dup->computed_stock_count ?? 0),
                    'code'  => (string) key($hits),
                ]);
            }
            if ($hits) {
                \Illuminate\Support\Facades\Log::info('barcode-identity: duplicate barcode saved on purpose', [
                    'tenant_id' => $tenant->id, 'barcode' => (string) key($hits),
                    'existing_item_id' => reset($hits)->id, 'user_id' => optional(Auth::guard('tenant')->user())->id,
                ]);
            }
        }

        // Enforce SKU uniqueness within tenant.
        // MARKER-SKU-GEN: archived items count. The unique index includes
        // them, so an archived item's SKU passed this check and the insert
        // then failed with a server error.
        $skuOwner = TenantInventoryItem::withTrashed()->where('tenant_id', $tenant->id)
            ->where('sku', $data['sku'])
            ->first();
        if ($skuOwner) {
            return back()->withInput()->withErrors([
                'sku' => $skuOwner->trashed()
                    ? "SKU '{$data['sku']}' belongs to an archived item, {$skuOwner->name}. Restore that item, or use another SKU."
                    : "SKU '{$data['sku']}' is already used by {$skuOwner->name}.",
            ]);
        }

        $item = TenantInventoryItem::create([
            'tenant_id'              => $tenant->id,
            'category_id'            => $data['category_id'],
            'sku'                    => $data['sku'],
            'name'                   => $data['name'],
            'description'            => $data['description'] ?? null,
            'color'                  => $data['color'] ?? null,
            'size'                   => $data['size'] ?? null,
            'shop_cost_cents'        => isset($data['shop_cost_dollars']) ? (int) round($data['shop_cost_dollars'] * 100) : null,
            'shop_sell_price_cents'  => isset($data['shop_sell_price_dollars']) ? (int) round($data['shop_sell_price_dollars'] * 100) : null,
            'compare_at_cents'       => isset($data['compare_at_dollars']) && $data['compare_at_dollars'] !== '' ? (int) round($data['compare_at_dollars'] * 100) : null,
            'shop_case_quantity'     => $data['shop_case_quantity'] ?? null,
            'shop_reorder_threshold' => $data['shop_reorder_threshold'] ?? null,
            'shop_reorder_quantity'  => $data['shop_reorder_quantity'] ?? null,
            'shop_bin_location'      => $data['shop_bin_location'] ?? null,
            'allow_oversell'         => (bool) ($data['allow_oversell'] ?? true),
            'is_active'              => true,
            'catalog_upc'            => filled($data['catalog_upc'] ?? null) ? trim($data['catalog_upc']) : null,
            'catalog_ean'            => filled($data['catalog_ean'] ?? null) ? trim($data['catalog_ean']) : null,
            'catalog_mpn'            => filled($data['catalog_mpn'] ?? null) ? trim($data['catalog_mpn']) : null,
        ]);

        // Optional initial stock — record at the default location
        if (!empty($data['initial_stock']) && $data['initial_stock'] > 0) {
            $defaultLocation = $tenant->defaultLocation;
            if ($defaultLocation) {
                $this->inventory->recordInitialStock(
                    tenant: $tenant,
                    item: $item,
                    location: $defaultLocation,
                    quantity: (int) $data['initial_stock'],
                    tenantUser: Auth::guard('tenant')->user(),
                );
            }
        }

        $this->linkChosenCatalogRow($request, $item);

        // belt and braces. If the hidden field did not make
        // it, the identifiers still will. This is what turns a lost link from
        // likely into impossible.
        self::autoLinkByIdentifiers($item->refresh());
        $this->syncItemSources($request, $item);

        // MARKER-CUSTOM-ITEMS: added from Register > Custom items; record it and go back there
        if ($request->filled('custom_item_key')) {
            (new \App\Services\Tenant\CustomItemsService($tenant))->resolve(
                (string) $request->input('custom_item_key'), 'added', $item->id, null, false,
                $item->name, optional(Auth::guard('tenant')->user())->id
            );
            return redirect()->route('tenant.register.custom-items')->with('success', "Added {$item->name} to inventory.");
        }

        return redirect()->route('tenant.inventory.show', $item->id)
            ->with('flash', ['type' => 'success', 'message' => "Item '{$item->name}' created."]);
    }

    /**
     * write the manual vendor rows from the form.
     *
     * Only touches rows with a NULL distributor_code. Anything the importer
     * owns is left alone: tier-2 refreshes its cost and availability, so a
     * value typed here would be silently reverted on the next sync.
     *
     * Rows the form no longer lists are deleted, so removing a vendor in the
     * UI actually removes it.
     */
    /**
     * search the catalogs this shop subscribes to.
     *
     * Scoped to ACTIVE subscriptions only: the platform catalog is shared, and
     * a shop must not be able to browse a distributor it has no relationship
     * with just by hitting this URL.
     */
    public function catalogLookup(Request $request): \Illuminate\Http\JsonResponse
    {
        $tenant = tenant();
        $this->assertRetailEnabled($tenant);

        $q = trim((string) $request->input('q', ''));

        if (mb_strlen($q) < 3) {
            return response()->json(['rows' => []]);
        }

        $codes = \App\Models\Tenant\TenantDistributorCatalogSubscription::where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->pluck('distributor_code')
            ->map(fn ($c) => strtoupper((string) $c))
            ->all();

        if (! $codes) {
            return response()->json(['rows' => [], 'note' => 'no_subscriptions']);
        }

        $rows = \App\Models\PlatformDistributorCatalog::query()
            ->whereIn('distributor_code', $codes)
            ->where('is_active', true)
            ->where(function ($w) use ($q) {
                // An exact barcode wins outright; otherwise every word has to
                // land somewhere in the row's text, the same rule the register
                // search uses.
                $w->where('upc', $q)
                  ->orWhere('ean', $q)
                  ->orWhere('manufacturer_sku', $q)
                  ->orWhere('product_key', $q);

                foreach (array_filter(preg_split('/\s+/', $q)) as $term) {
                    $w->orWhereRaw(
                        "CONCAT_WS(' ', name, display_name, display_subtitle, manufacturer, product_key) LIKE ?",
                        ['%' . $term . '%']
                    );
                }
            })
            ->orderByRaw('CASE WHEN upc = ? OR ean = ? THEN 0 ELSE 1 END', [$q, $q])
            ->limit(20)
            ->get();

        return response()->json(['rows' => $rows->map(fn ($c) => [
            'id'           => $c->id,
            'distributor'  => $c->distributor_code,
            'name'         => $c->display_name ?: $c->name,
            'subtitle'     => $c->display_subtitle,
            'manufacturer' => $c->manufacturer,
            'product_key'  => $c->product_key,
            // SKU was left empty whenever a row had no
            // product_key, and the description was never sent at all.
            'variant_no'   => $c->distributor_variant_no,
            // QBP leaves description empty and puts the specs
            // in display_subtitle, so a linked QBP item showed a blank
            // description and looked half-imported.
            'description'  => $c->description ?: $c->display_subtitle,
            'upc'          => $c->upc,
            'ean'          => $c->ean,
            'mpn'          => $c->manufacturer_sku,
            'color'        => $c->color,
            'size'         => $c->size,
            'cost'         => $c->cost_cents  !== null ? round($c->cost_cents / 100, 2)  : null,
            'msrp'         => $c->msrp_cents  !== null ? round($c->msrp_cents / 100, 2)  : null,
            'map'          => $c->map_cents   !== null ? round($c->map_cents / 100, 2)   : null,
            'case_qty'     => $c->case_quantity,
        ])->all()]);
    }

    /**
     * attach the chosen catalog row to a new item and
     * give it a vendor source, so a hand-added item is reorderable from the
     * start rather than being a dead end the first time it runs out.
     */
    /**
     * link an item to the catalog by its identifiers.
     *
     * The hidden field from the lookup is a convenience, not the mechanism.
     * An item carrying a barcode that matches exactly one catalog row from a
     * subscribed distributor IS that product, however the barcode got there —
     * typed, scanned, imported or prefilled.
     *
     * Deliberately conservative: never overwrites an existing link, requires
     * exactly ONE match, and only considers active rows from active
     * subscriptions.
     */
    public static function autoLinkByIdentifiers(TenantInventoryItem $item): bool
    {
        if (filled($item->distributor_catalog_id)) {
            return false;
        }

        $codes = \App\Models\Tenant\TenantDistributorCatalogSubscription::where('tenant_id', $item->tenant_id)
            ->where('is_active', true)
            ->pluck('distributor_code')
            ->map(fn ($c) => strtoupper((string) $c))
            ->all();

        if (! $codes) {
            return false;
        }

        foreach ([
            ['upc', $item->catalog_upc],
            ['ean', $item->catalog_ean],
            ['manufacturer_sku', $item->catalog_mpn],
        ] as [$column, $value]) {
            if (blank($value)) {
                continue;
            }

            $rows = \App\Models\PlatformDistributorCatalog::whereIn('distributor_code', $codes)
                ->where('is_active', true)
                ->where($column, $value)
                ->limit(2)
                ->get();

            if ($rows->count() !== 1) {
                continue; // none, or ambiguous — leave it alone
            }

            $cat = $rows->first();
            $item->forceFill(['distributor_catalog_id' => $cat->id])->save();

            $vendor = \App\Models\Tenant\TenantVendor::firstOrCreate(
                ['tenant_id' => $item->tenant_id, 'name' => $cat->distributor_name ?: $cat->distributor_code],
                ['is_active' => true]
            );

            \Illuminate\Support\Facades\DB::table('tenant_inventory_item_vendors')->updateOrInsert(
                ['inventory_item_id' => $item->id, 'vendor_id' => $vendor->id],
                [
                    'id'                     => (string) \Illuminate\Support\Str::uuid(),
                    'distributor_catalog_id' => $cat->id,
                    'distributor_code'       => $cat->distributor_code,
                    'vendor_sku'             => $cat->product_key ?: $cat->distributor_variant_no,
                    'unit_cost_cents'        => $cat->cost_cents,
                    'is_preferred'           => true,
                    'created_at'             => now(),
                    'updated_at'             => now(),
                ]
            );

            return true;
        }

        return false;
    }

    private function linkChosenCatalogRow(Request $request, TenantInventoryItem $item): void
    {
        $catalogId = trim((string) $request->input('distributor_catalog_id', ''));

        if ($catalogId === '') {
            return;
        }

        $tenant = tenant();

        $codes = \App\Models\Tenant\TenantDistributorCatalogSubscription::where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->pluck('distributor_code')
            ->map(fn ($c) => strtoupper((string) $c))
            ->all();

        // Re-check the subscription here too: the hidden field is user input.
        $cat = \App\Models\PlatformDistributorCatalog::whereKey($catalogId)
            ->whereIn('distributor_code', $codes ?: ['__none__'])
            ->first();

        if (! $cat) {
            return;
        }

        $item->forceFill(['distributor_catalog_id' => $cat->id])->save();

        $vendor = \App\Models\Tenant\TenantVendor::firstOrCreate(
            ['tenant_id' => $tenant->id, 'name' => $cat->distributor_name ?: $cat->distributor_code],
            ['is_active' => true]
        );

        \Illuminate\Support\Facades\DB::table('tenant_inventory_item_vendors')->updateOrInsert(
            ['inventory_item_id' => $item->id, 'vendor_id' => $vendor->id],
            [
                'id'                     => (string) \Illuminate\Support\Str::uuid(),
                'distributor_catalog_id' => $cat->id,
                'distributor_code'       => $cat->distributor_code,
                'vendor_sku'             => $cat->product_key,
                'unit_cost_cents'        => $cat->cost_cents,
                'is_preferred'           => true,
                'created_at'             => now(),
                'updated_at'             => now(),
            ]
        );
    }

    /**
     * a hidden button is not a permission. Restoring a
     * merged item would produce a record with no stock, no history and a SKU
     * that may since have been reused.
     */
    private function assertNotMerged(TenantInventoryItem $item): void
    {
        abort_if(
            filled($item->merged_into_id),
            409,
            'This item was merged into another and cannot be restored on its own.'
        );
    }

    /** what a merge would do. Read-only. */
    public function mergePreview(Request $request): \Illuminate\Http\JsonResponse
    {
        [$loser, $survivor] = $this->mergePair($request);

        return response()->json(
            app(\App\Services\Inventory\ItemMergeService::class)->preview($loser, $survivor)
        );
    }

    /** do it. */
    public function mergeCommit(Request $request): \Illuminate\Http\JsonResponse
    {
        [$loser, $survivor] = $this->mergePair($request);

        $report = app(\App\Services\Inventory\ItemMergeService::class)->merge(
            $loser,
            $survivor,
            [
                'price' => $request->input('price_choice', 'keep'),
                'cost'  => $request->input('cost_choice', 'keep'),
            ],
            \Illuminate\Support\Facades\Auth::guard('tenant')->id(),
        );

        \Illuminate\Support\Facades\Log::info('item-merge: completed', [
            'tenant'   => $survivor->tenant_id,
            'merge_id' => $report['merge_id'],
            'loser'    => $loser->id,
            'survivor' => $survivor->id,
            'by'       => \Illuminate\Support\Facades\Auth::guard('tenant')->id(),
        ]);

        // hand back what actually happened, not just a
        // place to go. These are post-transaction figures, so a difference
        // between them and the preview is visible rather than invisible.
        return response()->json([
            'ok'     => true,
            'url'    => route('tenant.inventory.show', $survivor->id),
            'report' => $report,
            'kept'   => ['name' => $survivor->name, 'sku' => $survivor->sku],
        ]);
    }

    /**
     * Both endpoints resolve the same way, and the capability is checked here
     * rather than only in the view: a hidden button is not a permission.
     *
     * @return array{0: TenantInventoryItem, 1: TenantInventoryItem}
     */
    private function mergePair(Request $request): array
    {
        $tenant = tenant();
        $this->assertRetailEnabled($tenant);

        $user = \Illuminate\Support\Facades\Auth::guard('tenant')->user();
        abort_unless($user && $user->can('inventory.items.merge'), 403);

        $data = $request->validate([
            'loser_id'    => ['required', 'string'],
            'survivor_id' => ['required', 'string', 'different:loser_id'],
        ]);

        $loser = TenantInventoryItem::where('tenant_id', $tenant->id)
            ->findOrFail($data['loser_id']);
        $survivor = TenantInventoryItem::where('tenant_id', $tenant->id)
            ->findOrFail($data['survivor_id']);

        return [$loser, $survivor];
    }

    private function syncItemSources(Request $request, TenantInventoryItem $item): void
    {
        $tenantId = $item->tenant_id;

        $rows = collect((array) $request->input('sources', []))
            ->filter(fn ($r) => filled($r['vendor_id'] ?? null));

        $validVendorIds = \App\Models\Tenant\TenantVendor::where('tenant_id', $tenantId)
            ->pluck('id')->flip();

        $keptIds = [];

        foreach ($rows as $r) {
            if (! $validVendorIds->has($r['vendor_id'])) {
                continue; // not this tenant's vendor
            }

            $cost = $r['unit_cost'] ?? null;

            $payload = [
                'vendor_sku'      => filled($r['vendor_sku'] ?? null) ? $r['vendor_sku'] : null,
                'unit_cost_cents' => ($cost === null || $cost === '') ? null : (int) round((float) $cost * 100),
                'lead_time_days'  => filled($r['lead_time_days'] ?? null) ? (int) $r['lead_time_days'] : null,
            ];

            // firstOrNew on the pair, because (inventory_item_id, vendor_id)
            // is unique — the same vendor twice in the form must not collide.
            $row = \App\Models\Tenant\TenantInventoryItemVendor::firstOrNew([
                'inventory_item_id' => $item->id,
                'vendor_id'         => $r['vendor_id'],
            ]);

            if ($row->exists && $row->distributor_code !== null) {
                $keptIds[] = $row->id; // synced row, leave it be
                continue;
            }

            $row->fill($payload)->save();
            $keptIds[] = $row->id;
        }

        // Drop manual rows the form dropped. Synced rows are never removed
        // here — only the importer owns those.
        \App\Models\Tenant\TenantInventoryItemVendor::where('inventory_item_id', $item->id)
            ->whereNull('distributor_code')
            ->whereNotIn('id', $keptIds ?: ['-'])
            ->delete();

        // Preferred is single-choice across every source, synced included,
        // because autoAssignVendor's `preferred` rule reads exactly one flag.
        $preferred = (string) $request->input('preferred_source', '');
        if ($preferred !== '') {
            \App\Models\Tenant\TenantInventoryItemVendor::where('inventory_item_id', $item->id)
                ->update(['is_preferred' => false]);
            \App\Models\Tenant\TenantInventoryItemVendor::where('inventory_item_id', $item->id)
                ->where('id', $preferred)->update(['is_preferred' => true]);
        }
    }

    public function show(Request $request, string $id): View
    {
        $tenant = tenant();
        $this->assertRetailEnabled($tenant);

        // withTrashed, otherwise the archived list links
        // to a 404 and Restore is unreachable.
        $item = TenantInventoryItem::withTrashed()
            ->with(['category', 'distributorCatalog', 'locations.location', 'specialOrders.vendor', 'specialOrders.customer', 'specialOrders.appointment', 'vendors'])
            ->where('tenant_id', $tenant->id)
            ->findOrFail($id);

        // Most recent 50 movements for the activity log
        $recentMovements = $item->movements()
            ->with('location')
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get();

        $locations = $tenant->activeLocations()->get();

        $vendors = \App\Models\Tenant\TenantVendor::where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        // patch-97 hero data — resolve which location is "Here" for this
        // viewer. Prefer session current_location_id; fall back to default.
        $currentLocationId = $request->session()->get('current_location_id');
        $currentLocation = null;
        if ($currentLocationId) {
            $currentLocation = $locations->firstWhere('id', $currentLocationId);
        }
        if (!$currentLocation) {
            $currentLocation = $locations->firstWhere('is_default', true) ?? $locations->first();
        }

        // SO summary for this item — counts by status + earliest ETA on
        // anything still ordered. Uses already-eager-loaded specialOrders.
        $openSoStatuses = ['needed', 'ordered', 'arrived'];
        $openSos = $item->specialOrders->whereIn('status', $openSoStatuses);
        $soSummary = [
            'open_count'    => $openSos->count(),
            'by_status'     => $openSos->groupBy('status')->map->count()->toArray(),
            'earliest_eta'  => $openSos->where('status', 'ordered')
                ->whereNotNull('expected_arrival_date')
                ->sortBy('expected_arrival_date')
                ->first()?->expected_arrival_date,
        ];

        // MARKER-POS-STOCK-OWNED: its count comes from the Connected POS
        $posStock = (bool) \App\Models\Tenant\TenantPosConnection::stockOwnedItems($tenant->id, [(string) $item->id]);

        return view('tenant.inventory.show', compact(
            'item', 'recentMovements', 'locations', 'vendors',
            'currentLocation', 'soSummary', 'posStock'
        ));
    }

    public function edit(string $id): View
    {
        $tenant = tenant();
        $this->assertRetailEnabled($tenant);

        $item = TenantInventoryItem::with(['category', 'distributorCatalog'])
            ->where('tenant_id', $tenant->id)
            ->findOrFail($id);

        // same parent/children shape the index filter
        // uses, so the picker reads like the rest of inventory.
        $categories = self::categoryOptions($tenant->id);

        // an item can come from several vendors,
        // same as everywhere else in the system.
        $vendors = \App\Models\Tenant\TenantVendor::where('tenant_id', $tenant->id)
            ->where('is_active', true)->orderBy('name')->get();

        // MARKER-CONNECTED-POS-PUSH: a linked item's price belongs to the shop's Connected POS
        // MARKER-CONNECTED-POS-SECTION: only while it sets prices (2 Way Data, sync on)
        $posPrice = (bool) \App\Services\Pos\PosPushService::connectionFor($tenant->id)?->ownsPriceAndStock()
            && \Illuminate\Support\Facades\DB::table('tenant_pos_items')->where('tenant_id', $tenant->id)->where('inventory_item_id', $item->id)->whereNull('removed_at')->exists();

        // MARKER-POS-ITEM-SEND: where this item stands with the Connected POS
        $posConn = \App\Services\Pos\PosPushService::connectionFor($tenant->id);
        $posState = $posConn ? [
            'two_way' => $posConn->isTwoWay(), // MARKER-CONNECTED-POS-SECTION
            'link' => \Illuminate\Support\Facades\DB::table('tenant_pos_items')->where('tenant_id', $tenant->id)->where('inventory_item_id', $item->id)->whereNull('removed_at')->first(),
            'send' => \Illuminate\Support\Facades\DB::table('tenant_pos_pushes')->where('tenant_id', $tenant->id)->whereIn('kind', ['item_create', 'item_update'])->where('ref_id', $item->id)->orderByDesc('updated_at')->first(),
        ] : null;

        return view('tenant.inventory.edit', compact('item', 'categories', 'vendors', 'posPrice', 'posState'));
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $tenant = tenant();
        $this->assertRetailEnabled($tenant);

        $item = TenantInventoryItem::where('tenant_id', $tenant->id)->findOrFail($id);

        $data = $request->validate([
            'category_id'             => ['required', 'uuid', \Illuminate\Validation\Rule::exists('tenant_inventory_categories', 'id')
                ->where(fn ($q) => $q->where('tenant_id', $tenant->id))],
            'sku'                     => ['required', 'string', 'max:64'],
            'name'                    => ['required', 'string', 'max:255'],
            // stored as typed, trimmed only. No
            // check-digit rule: a supplier's own 8-digit code in the barcode
            // box is better saved than argued with.
            'catalog_upc'              => ['nullable', 'string', 'max:32'],
            'catalog_ean'              => ['nullable', 'string', 'max:32'],
            'catalog_mpn'              => ['nullable', 'string', 'max:64'],
            'description'             => ['nullable', 'string'],
            'color'                 => ['nullable', 'string', 'max:60'],
            'size'                  => ['nullable', 'string', 'max:60'],
            'shop_cost_dollars'       => ['nullable', 'numeric', 'min:0'],
            'shop_sell_price_dollars' => ['nullable', 'numeric', 'min:0'],
            'compare_at_dollars'      => ['nullable', 'numeric', 'min:0'], // MARKER-SHOP-SEARCH-V2
            'shop_case_quantity'      => ['nullable', 'integer', 'min:1'],
            'shop_reorder_threshold'  => ['nullable', 'integer', 'min:0'],
            'shop_reorder_quantity'   => ['nullable', 'integer', 'min:1'],
            'shop_bin_location'       => ['nullable', 'string', 'max:50'],
            // MARKER-SHIPPING-RATES: entered as lb + oz, and inches
            'ship_weight_lb'          => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'ship_weight_oz'          => ['nullable', 'numeric', 'min:0', 'max:15.99'],
            'shop_length_in'          => ['nullable', 'numeric', 'min:0', 'max:300'],
            'shop_width_in'           => ['nullable', 'numeric', 'min:0', 'max:300'],
            'shop_height_in'          => ['nullable', 'numeric', 'min:0', 'max:300'],
            'seo_title'               => ['nullable', 'string', 'max:120'], // MARKER-ITEM-SEO
            'seo_description'         => ['nullable', 'string', 'max:300'],
            'google_category'         => ['nullable', 'string', 'max:300'], // MARKER-GOOGLE-FEED
            'allow_oversell'          => ['nullable', 'boolean'],
            'is_active'               => ['nullable', 'boolean'],
        ]);

        // Tenant-bound category check
        TenantInventoryCategory::where('tenant_id', $tenant->id)
            ->where('id', $data['category_id'])
            ->firstOrFail();

        // editing an item onto a barcode another
        // item already carries would make two copies of one product.
        $dupKeys = \App\Support\Barcode::keys($data['sku'], $data['catalog_upc'] ?? null, $data['catalog_ean'] ?? null);
        if ($dupKeys && ($hits = \App\Support\Barcode::itemsFor($tenant->id, $dupKeys, $item->id))) {
            $dup = reset($hits);
            return back()->withInput()->withErrors([
                'catalog_upc' => "Barcode " . key($hits) . " is already on \"{$dup->name}\". Merge the two items instead of giving them the same barcode.",
            ]);
        }

        // SKU uniqueness, excluding this item; archived items count (MARKER-SKU-GEN)
        $skuOwner = TenantInventoryItem::withTrashed()->where('tenant_id', $tenant->id)
            ->where('sku', $data['sku'])
            ->where('id', '!=', $item->id)
            ->first();
        if ($skuOwner) {
            return back()->withInput()->withErrors([
                'sku' => $skuOwner->trashed()
                    ? "SKU '{$data['sku']}' belongs to an archived item, {$skuOwner->name}. Restore that item, or use another SKU."
                    : "SKU '{$data['sku']}' is already used by {$skuOwner->name}.",
            ]);
        }

        $item->update([
            'category_id'            => $data['category_id'],
            'sku'                    => $data['sku'],
            'name'                   => $data['name'],
            'description'            => $data['description'] ?? null,
            'color'                  => $data['color'] ?? null,
            'size'                   => $data['size'] ?? null,
            'shop_cost_cents'        => isset($data['shop_cost_dollars']) ? (int) round($data['shop_cost_dollars'] * 100) : null,
            // MARKER-CONNECTED-POS-PUSH: price is the Connected POS's on a linked item
            'shop_sell_price_cents'  => (\App\Services\Pos\PosPushService::connectionFor($tenant->id)?->ownsPriceAndStock() && \Illuminate\Support\Facades\DB::table('tenant_pos_items')->where('tenant_id', $tenant->id)->where('inventory_item_id', $item->id)->whereNull('removed_at')->exists())
                ? $item->shop_sell_price_cents
                : (isset($data['shop_sell_price_dollars']) ? (int) round($data['shop_sell_price_dollars'] * 100) : null),
            'compare_at_cents'       => isset($data['compare_at_dollars']) && $data['compare_at_dollars'] !== '' ? (int) round($data['compare_at_dollars'] * 100) : null,
            'shop_case_quantity'     => $data['shop_case_quantity'] ?? null,
            'shop_reorder_threshold' => $data['shop_reorder_threshold'] ?? null,
            'shop_reorder_quantity'  => $data['shop_reorder_quantity'] ?? null,
            'shop_bin_location'      => $data['shop_bin_location'] ?? null,
            'shop_weight_oz'         => ((float) ($data['ship_weight_lb'] ?? 0) * 16 + (float) ($data['ship_weight_oz'] ?? 0)) > 0
                ? round((float) ($data['ship_weight_lb'] ?? 0) * 16 + (float) ($data['ship_weight_oz'] ?? 0), 2) : null,
            'shop_length_in'         => ((float) ($data['shop_length_in'] ?? 0)) > 0 ? $data['shop_length_in'] : null,
            'shop_width_in'          => ((float) ($data['shop_width_in'] ?? 0)) > 0 ? $data['shop_width_in'] : null,
            'shop_height_in'         => ((float) ($data['shop_height_in'] ?? 0)) > 0 ? $data['shop_height_in'] : null,
            'allow_oversell'         => (bool) ($data['allow_oversell'] ?? true),
            'is_active'              => (bool) ($data['is_active'] ?? true),
            // update() validated these three without
            // ever writing them, which would have silently discarded whatever
            // was typed into the new fields.
            'catalog_upc'            => filled($data['catalog_upc'] ?? null) ? trim($data['catalog_upc']) : null,
            'catalog_ean'            => filled($data['catalog_ean'] ?? null) ? trim($data['catalog_ean']) : null,
            'catalog_mpn'            => filled($data['catalog_mpn'] ?? null) ? trim($data['catalog_mpn']) : null,
            // MARKER-ITEM-SEO: blank = the item's own name and description
            'seo_title'              => filled($data['seo_title'] ?? null) ? trim($data['seo_title']) : null,
            'seo_description'        => filled($data['seo_description'] ?? null) ? trim($data['seo_description']) : null,
            'google_category'        => filled($data['google_category'] ?? null) ? trim($data['google_category']) : null, // MARKER-GOOGLE-FEED
            'feed_exclude'           => (bool) ($data['feed_exclude'] ?? false),
        ]);

        $this->syncItemSources($request, $item);

        // typing a barcode into an existing item is the other
        // way a link becomes possible, so try again on every save.
        self::autoLinkByIdentifiers($item->refresh());

        return redirect()->route('tenant.inventory.show', $item->id)
            ->with('flash', ['type' => 'success', 'message' => 'Item updated.']);
    }

    /**
     * POST /admin/inventory/{id}/stock — manual stock adjustment.
     *
     * Writes a movement of type 'adjustment' with a required reason from
     * the v1 reason taxonomy. The InventoryService refuses empty reasons
     * via InvalidQuantityException; we surface that as a validation error.
     */
    public function adjustStock(Request $request, string $id): RedirectResponse
    {
        $tenant = tenant();
        $this->assertRetailEnabled($tenant);

        $item = TenantInventoryItem::where('tenant_id', $tenant->id)->findOrFail($id);

        // MARKER-POS-STOCK-OWNED: the next read would overwrite it, so it isn't taken here
        if (\App\Models\Tenant\TenantPosConnection::stockOwnedItems($tenant->id, [(string) $item->id])) {
            return back()->with('flash', ['type' => 'error', 'message' => 'This item\'s stock comes from your Connected POS. Change the count there and it updates here within a minute.']);
        }

        $data = $request->validate([
            'location_id' => ['required', 'uuid', \Illuminate\Validation\Rule::exists('tenant_locations', 'id')
                ->where(fn ($q) => $q->where('tenant_id', $tenant->id))],
            'new_count'   => ['required', 'integer', 'min:0'],
            'reason_code' => ['required', 'string', 'in:damaged,expired,theft_shrinkage,count_correction,found,vendor_credit,donation,internal_use,display,sample,other'],
            'reason_text' => ['nullable', 'string', 'max:500'],
            'notes'       => ['nullable', 'string', 'max:1000'],
            'unit_cost'   => ['nullable', 'numeric', 'min:0'],
        ]);

        // 'other' requires a reason_text
        if ($data['reason_code'] === 'other' && empty(trim((string) ($data['reason_text'] ?? '')))) {
            return back()->withInput()->withErrors([
                'reason_text' => 'Please provide a reason when selecting "Other".',
            ]);
        }

        $location = $tenant->activeLocations()->where('id', $data['location_id'])->firstOrFail();

        // Build the reason string: if 'other', use the typed text; otherwise use the code
        $reasonString = $data['reason_code'] === 'other'
            ? trim($data['reason_text'])
            : $data['reason_code'];

        try {
            $this->inventory->adjustStock(
                tenant: $tenant,
                item: $item,
                location: $location,
                newCount: (int) $data['new_count'],
                reason: $reasonString,
                tenantUser: Auth::guard('tenant')->user(),
                notes: $data['notes'] ?? null,
                unitCostCents: isset($data['unit_cost']) && $data['unit_cost'] !== '' && $data['unit_cost'] !== null
                    ? (int) round(((float) $data['unit_cost']) * 100) : null,
            );
        } catch (InvalidQuantityException $e) {
            return back()->withInput()->withErrors(['reason_code' => $e->getMessage()]);
        }

        return redirect()->route('tenant.inventory.show', $item->id)
            ->with('flash', ['type' => 'success', 'message' => 'Stock adjusted.']);
    }

    /**
     * undo an archive.
     *
     * destroy() does two things, so this undoes both: the soft delete and
     * the is_active flag. Nothing else is touched by either, so the item
     * returns exactly as it was — stock, vendor sources and history
     * included.
     */
    /**
     * MARKER-INV-BULK: the list's selection bar. Set category, hide from or show
     * on the online store, archive, restore. Each one can be undone once from
     * the banner that follows (session 'inv_undo').
     */
    public function bulk(Request $request): RedirectResponse
    {
        $tenant = tenant();
        $this->assertRetailEnabled($tenant);
        $data = $request->validate([
            'action'      => ['required', 'in:category,hide,show,archive,restore,pos_send'], // MARKER-POS-ITEM-SEND
            'item_ids'    => ['required', 'array', 'min:1', 'max:1000'],
            'item_ids.*'  => ['uuid'],
            'category_id' => ['nullable', 'uuid'],
        ]);
        $ids = array_values(array_unique($data['item_ids']));
        $base = fn () => TenantInventoryItem::where('tenant_id', $tenant->id)->whereIn('id', $ids);
        $n = 0;
        $undo = null;

        switch ($data['action']) {
            case 'category':
                $category = TenantInventoryCategory::where('tenant_id', $tenant->id)->where('id', $data['category_id'] ?? '')->first();
                if (! $category) {
                    return back()->with('flash', ['type' => 'error', 'message' => 'Pick a category first.']);
                }
                // same ledger as Uncategorized, so the same Undo works
                $rows = $base()->get(['id', 'category_id']);
                $assignmentId = (string) \Illuminate\Support\Str::uuid();
                \Illuminate\Support\Facades\DB::transaction(function () use ($rows, $assignmentId, $tenant, $category, $base, &$n) {
                    \Illuminate\Support\Facades\DB::table('tenant_category_assignments')->insert([
                        'id' => $assignmentId, 'tenant_id' => $tenant->id, 'bucket_key' => null,
                        'category_id' => $category->id, 'category_name' => $category->name,
                        'item_count' => $rows->count(), 'source' => 'hand',
                        'created_by' => auth('tenant')->id(), 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    foreach ($rows->chunk(500) as $chunk) {
                        \Illuminate\Support\Facades\DB::table('tenant_category_assignment_items')->insert(
                            $chunk->map(fn ($r) => ['id' => (string) \Illuminate\Support\Str::uuid(), 'assignment_id' => $assignmentId,
                                                   'item_id' => $r->id, 'prior_category_id' => $r->category_id])->all()
                        );
                    }
                    $n = $base()->update(['category_id' => $category->id]);
                });
                $msg = $n . ' ' . \Illuminate\Support\Str::plural('item', $n) . ' moved to ' . $category->name . '.';
                $undo = ['type' => 'assignment', 'id' => $assignmentId];
                break;

            case 'hide':
            case 'show':
                $on = $data['action'] === 'show';
                $changed = $base()->where('show_online', ! $on)->pluck('id')->all();
                $n = $changed ? TenantInventoryItem::where('tenant_id', $tenant->id)->whereIn('id', $changed)->update(['show_online' => $on]) : 0;
                $msg = $on
                    ? $n . ' ' . \Illuminate\Support\Str::plural('item', $n) . ' back on the online store.'
                    : $n . ' ' . \Illuminate\Support\Str::plural('item', $n) . ' hidden from the online store. Still sold at the register.';
                $undo = ['type' => $on ? 'hide' : 'show', 'ids' => $changed];
                break;

            case 'archive':
                $changed = [];
                foreach ($base()->get() as $item) {
                    $item->update(['is_active' => false]);
                    $item->delete(); // soft-delete, same as the item page's Archive
                    $changed[] = $item->id;
                }
                $n = count($changed);
                $msg = $n . ' ' . \Illuminate\Support\Str::plural('item', $n) . ' archived. Find them under the Archived stock filter.';
                $undo = ['type' => 'restore', 'ids' => $changed];
                break;

            case 'pos_send':
                // MARKER-POS-ITEM-SEND: queue the ticked items for the Connected POS; the shop's one
                // paced sender does the work, and Connected POS › Sending shows it live
                $conn = \App\Services\Pos\PosPushService::connectionFor($tenant->id);
                if (! $conn) {
                    return back()->with('flash', ['type' => 'error', 'message' => 'There is no Connected POS. Connect one under Connected POS.']);
                }
                if (! $conn->isTwoWay()) {
                    return back()->with('flash', ['type' => 'error', 'message' => 'Your Connected POS is Reading Only, so nothing is sent to it.']);
                }
                $linked = \Illuminate\Support\Facades\DB::table('tenant_pos_items')->where('tenant_id', $tenant->id)->whereNull('removed_at')->whereIn('inventory_item_id', $ids)->pluck('inventory_item_id')->all();
                $svc = app(\App\Services\Pos\PosPushService::class);
                foreach ($base()->whereNotIn('id', $linked)->get(['id', 'name']) as $item) {
                    $svc->queue($tenant->id, 'item_create', (string) $item->id, 'New item ' . $item->name, false);
                    $n++;
                }
                if ($n) {
                    \App\Services\Pos\PosPushService::kick($tenant->id);
                }
                $already = count($linked);
                $msg = 'Sending ' . $n . ' ' . \Illuminate\Support\Str::plural('item', $n) . ' to your Connected POS — follow along under Connected POS › Sending.'
                    . ($already ? ' ' . $already . ' ' . \Illuminate\Support\Str::plural('was', $already) . ' already there.' : '');
                if (! $n) {
                    return back()->with('flash', ['type' => 'info', 'message' => 'All ' . $already . ' already in your Connected POS.']);
                }
                break;

            case 'restore':
                $changed = []; $skipped = 0;
                foreach (TenantInventoryItem::withTrashed()->where('tenant_id', $tenant->id)->whereIn('id', $ids)->get() as $item) {
                    if (! $item->trashed()) continue;
                    if (! empty($item->merged_into_id ?? null)) { $skipped++; continue; } // merged away: never comes back
                    $item->restore();
                    $item->update(['is_active' => true]);
                    $changed[] = $item->id;
                }
                $n = count($changed);
                $msg = $n . ' ' . \Illuminate\Support\Str::plural('item', $n) . ' restored.' . ($skipped ? ' ' . $skipped . ' merged into other items stayed archived.' : '');
                $undo = ['type' => 'archive', 'ids' => $changed];
                break;
        }

        if ($undo && $n) {
            $request->session()->put('inv_undo', $undo + ['label' => $msg]);
        }
        return back()->with('flash', ['type' => $n ? 'success' : 'info', 'message' => $n ? $msg : 'Nothing needed changing.']);
    }

    /** MARKER-POS-ITEM-SEND: send this one item to the Connected POS (or finish what's left of an earlier send). */
    public function posSend(string $id): RedirectResponse
    {
        $tenant = tenant();
        $this->assertRetailEnabled($tenant);
        $item = TenantInventoryItem::where('tenant_id', $tenant->id)->findOrFail($id);
        $posConn = \App\Services\Pos\PosPushService::connectionFor($tenant->id);
        if (! $posConn) {
            return back()->with('flash', ['type' => 'error', 'message' => 'There is no Connected POS. Connect one under Connected POS.']);
        }
        if (! $posConn->isTwoWay()) {
            return back()->with('flash', ['type' => 'error', 'message' => 'Your Connected POS is Reading Only, so nothing is sent to it.']);
        }
        app(\App\Services\Pos\PosPushService::class)->queue($tenant->id, 'item_create', (string) $item->id, 'New item ' . $item->name);
        \Illuminate\Support\Facades\DB::table('tenant_pos_pushes')->where('tenant_id', $tenant->id)->where('kind', 'item_create')->where('ref_id', $item->id)->where('status', 'done')
            ->update(['status' => 'pending', 'attempts' => 0, 'last_error' => null, 'updated_at' => now()]); // a finished item can be sent again to fill in what's missing (price, photo)
        \App\Services\Pos\PosPushService::kick($tenant->id);

        return back()->with('flash', ['type' => 'success', 'message' => 'Sending to your Connected POS — this page shows the result.']);
    }

    /** MARKER-INV-BULK: undo the last selection-bar action, once. */
    public function bulkUndo(Request $request): RedirectResponse
    {
        $tenant = tenant();
        $this->assertRetailEnabled($tenant);
        $u = $request->session()->pull('inv_undo');
        if (! $u) {
            return back()->with('flash', ['type' => 'info', 'message' => 'Nothing to undo.']);
        }
        if ($u['type'] === 'assignment') {
            return $this->uncategorizedUndo($request, $u['id']);
        }
        $ids = (array) ($u['ids'] ?? []);
        $n = 0;
        if ($u['type'] === 'show' || $u['type'] === 'hide') {
            $n = TenantInventoryItem::where('tenant_id', $tenant->id)->whereIn('id', $ids)->update(['show_online' => $u['type'] === 'show']);
        } elseif ($u['type'] === 'restore') {
            foreach (TenantInventoryItem::withTrashed()->where('tenant_id', $tenant->id)->whereIn('id', $ids)->get() as $item) {
                if ($item->trashed()) { $item->restore(); $item->update(['is_active' => true]); $n++; }
            }
        } elseif ($u['type'] === 'archive') {
            foreach (TenantInventoryItem::where('tenant_id', $tenant->id)->whereIn('id', $ids)->get() as $item) {
                $item->update(['is_active' => false]); $item->delete(); $n++;
            }
        }
        return back()->with('flash', ['type' => 'success', 'message' => 'Undone: ' . $n . ' ' . \Illuminate\Support\Str::plural('item', $n) . ' put back.']);
    }

    public function restore(string $id): RedirectResponse
    {
        $tenant = tenant();
        $this->assertRetailEnabled($tenant);

        $item = TenantInventoryItem::withTrashed()
            ->where('tenant_id', $tenant->id)->findOrFail($id);

        $this->assertNotMerged($item);

        $item->restore();
        $item->update(['is_active' => true]);

        return redirect()->route('tenant.inventory.show', $item->id)
            ->with('flash', ['type' => 'success', 'message' => "'{$item->name}' restored."]);
    }

    public function destroy(string $id): RedirectResponse
    {
        $tenant = tenant();
        $this->assertRetailEnabled($tenant);

        $item = TenantInventoryItem::where('tenant_id', $tenant->id)->findOrFail($id);
        $item->update(['is_active' => false]);
        $item->delete(); // soft-delete

        return redirect()->route('tenant.inventory.index')
            ->with('flash', ['type' => 'success', 'message' => "Item '{$item->name}' archived."]);
    }

}
