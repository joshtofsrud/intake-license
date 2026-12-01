<?php

namespace App\Services\Pos;

use App\Models\Tenant\CatalogChangeBatch;
use App\Models\Tenant\CatalogChangeItem;
use App\Models\Tenant\TenantInventoryCategory;
use App\Models\Tenant\TenantInventoryItem;
use App\Models\Tenant\TenantInventoryItemVendor;
use App\Models\Tenant\TenantPosConnection;
use App\Models\Tenant\TenantVendor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * MARKER-CONNECTED-POS-SECTION: Inventory › Import, with the shop's Connected POS as the source.
 *
 * Nothing comes into Intake from a Connected POS unless someone asks for it here.
 * The rules are the distributor importer's, in the same order:
 *
 *  - a product already linked is left alone
 *  - a product that is an item the shop already carries (same barcode, or the same part
 *    number) is LINKED to that item, never duplicated
 *  - a product that only shares a SKU with an item is a suggestion: it is linked when
 *    the shop picks it (one row, or ticked rows), never by "import everything"
 *  - anything else becomes a new item, off the online store, with the Connected POS's
 *    name, identifiers, brand, category (MARKER-POS-CATEGORY-MAP: the shop's map first,
 *    then a category of the same name; "Leave out" categories are never brought in), supplier,
 *    cost, price and stock
 *  - MARKER-POS-TWINS: a product the Connected POS has more than once (same barcode, or
 *    same part number and brand) is never decided here. Each copy may hold its own
 *    stock, so the shop picks which one the Intake item follows, or makes a copy an item
 *    of its own. "Import everything" leaves them, and says how many.
 *
 * A run works through the list in steps, keeps its place, and can be stopped and
 * resumed. Everything a run does is written to one batch in catalog history, where it
 * can be undone: links are removed, and items it made are removed unless they have
 * been sold or adjusted since.
 */
class PosImportService
{
    public const STEP = 500;

    /** MARKER-POS-CATEGORY-MAP: products between Stop checks and progress saves */
    public const CHECK_EVERY = 20;

    /** MARKER-POS-CATEGORY-MAP: duplicate groups settled per step */
    public const SETTLE_STEP = 100;

    /** MARKER-POS-CATEGORY-MAP: the source an item Import made records, beside its Connected POS category */
    public const SOURCE_NAME = 'Connected POS';

    private ?array $catMap = null;
    /** @var array<string, array{id: string, label: string}> */
    private array $catById = [];
    /** @var array<string, array<string, string>> connection id => [category key => target] */
    private array $maps = [];
    /** @var array<string, list<string>> MARKER-CONNECTED-DISTRIBUTORS: tenant => distributors it holds */
    private array $held = [];
    /** @var array<string, string> */
    private array $vendors = [];

    public function __construct(private PosCatalogSync $sync) {}

    // ── filters, counts, options ────────────────────────────────

    /** The filters the Import screen sends, tidied. */
    public static function filters(array $in): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($in['ids'] ?? [])))));

        return array_filter([
            'brand'           => filled($in['brand'] ?? null) ? (string) $in['brand'] : null,
            'category'        => filled($in['category'] ?? null) ? (string) $in['category'] : null,
            'in_stock'        => ! empty($in['in_stock']),
            'new_only'        => ! empty($in['new_only']),
            'include_removed' => ! empty($in['include_removed']),
            'include_out'     => ! empty($in['include_out']), // MARKER-POS-CATEGORY-MAP
            'ids'             => $ids ?: null,
        ], fn ($v) => $v !== null && $v !== false);
    }

    /** Connected POS products matching the filters (linked ones included; callers narrow further). */
    public function base(TenantPosConnection $conn, array $f, bool $withOut = false)
    {
        $q = DB::table('tenant_pos_items as p')->where('p.tenant_id', $conn->tenant_id);
        if (empty($f['include_removed'])) {
            $q->whereNull('p.removed_at');
        }
        if (! empty($f['brand'])) {
            $q->where('p.brand', $f['brand']);
        }
        if (! empty($f['category'])) {
            $q->where('p.category', $f['category']);
        }
        // MARKER-POS-CATEGORY-MAP: categories set to Leave out stay out, unless asked for
        if (! $withOut && empty($f['include_out']) && empty($f['ids']) && ($out = $this->outCategories($conn))) {
            $q->where(fn ($w) => $w->whereNull('p.category')->orWhereNotIn('p.category', $out));
        }
        if (! empty($f['new_only'])) {
            $q->whereNull('p.inventory_item_id');
            if ($conn->items_marked_at) {
                $q->where('p.first_seen_at', '>', $conn->items_marked_at);
            }
        }
        if (! empty($f['in_stock'])) {
            $q->whereExists(fn ($e) => $e->selectRaw('1')->from('tenant_pos_stock as s')
                ->whereColumn('s.tenant_id', 'p.tenant_id')->whereColumn('s.external_item_id', 'p.external_id')->where('s.qty', '>', 0));
        }
        if (! empty($f['ids'])) {
            $q->whereIn('p.id', $f['ids']);
        }

        return $q;
    }

    /** The numbers the Connected POS pages show. */
    public function counts(TenantPosConnection $conn): array
    {
        $t = DB::table('tenant_pos_items')->where('tenant_id', $conn->tenant_id);
        $live = fn () => (clone $t)->whereNull('removed_at');

        // MARKER-POS-CATEGORY-MAP: settled copies and categories set to Leave out are not waiting
        $waiting = fn () => $live()->whereNull('inventory_item_id')->whereNull('settled_at');
        $out = $this->outCategories($conn);
        $leftOut = $out ? $waiting()->whereIn('category', $out)->count() : 0;

        return [
            'total'    => $live()->count(),
            'linked'   => $live()->whereNotNull('inventory_item_id')->count(),
            'waiting'  => $waiting()->count() - $leftOut,
            'left_out' => $leftOut,
            'new'     => $this->newQuery($conn)->count(),
            'removed' => (clone $t)->whereNotNull('removed_at')->count(),
        ];
    }

    /** Products first seen since the shop's last import (or since it last marked them seen), still waiting. */
    public function newQuery(TenantPosConnection $conn)
    {
        $q = DB::table('tenant_pos_items as p')->where('p.tenant_id', $conn->tenant_id)->whereNull('p.removed_at')->whereNull('p.inventory_item_id')->whereNull('p.settled_at');

        return $conn->items_marked_at ? $q->where('p.first_seen_at', '>', $conn->items_marked_at) : $q->whereRaw('1 = 0');
    }

    /** Brands and categories the waiting products carry, for the two pickers. */
    public function options(TenantPosConnection $conn): array
    {
        $col = fn (string $c) => DB::table('tenant_pos_items')->where('tenant_id', $conn->tenant_id)->whereNull('removed_at')
            ->whereNotNull($c)->where($c, '!=', '')->distinct()->orderBy($c)->limit(3000)->pluck($c)->all();

        return ['brands' => $col('brand'), 'categories' => $col('category')];
    }

    // ── products the Connected POS has more than once ───────────

    /**
     * Every live product, and which of them are the same thing as another.
     *
     * @return array{0: array<int, list<int>>, 1: \Illuminate\Support\Collection} twins by product id, all products by id
     */
    public function twinMap(TenantPosConnection $conn): array
    {
        $all = DB::table('tenant_pos_items')->where('tenant_id', $conn->tenant_id)->whereNull('removed_at')
            ->get(['id', 'external_id', 'inventory_item_id', 'name', 'sku', 'upc', 'ean', 'mpn', 'brand', 'track_stock', 'settled_at'])->keyBy('id');

        return [PosMatcher::twins($all), $all];
    }

    // ── preview ─────────────────────────────────────────────────

    /**
     * What Import would do with each product, in the order it would do it.
     *
     * @return array{counts: array<string,int>, rows: list<array<string,mixed>>}
     */
    public function plan(TenantPosConnection $conn, array $f): array
    {
        if ((int) ini_get('memory_limit') > 0 && (int) ini_get('memory_limit') < 512) {
            @ini_set('memory_limit', '512M');
        }
        $tenantId = $conn->tenant_id;
        $matcher = PosMatcher::forTenant($tenantId);
        $stock = DB::table('tenant_pos_stock')->where('tenant_id', $tenantId)->selectRaw('external_item_id, SUM(qty) q')->groupBy('external_item_id')->pluck('q', 'external_item_id');
        $marked = $conn->items_marked_at;
        [$twins, $all] = $this->twinMap($conn);

        $rows = [];
        $counts = ['new' => 0, 'merge' => 0, 'linked' => 0, 'check' => 0, 'twin' => 0, 'out' => 0, 'settled' => 0];
        $outSet = empty($f['include_out']) ? array_flip($this->outCategories($conn)) : [];
        foreach ($this->base($conn, $f, true)->orderBy('p.id')->cursor() as $p) {
            $row = [
                'id'       => (int) $p->id,
                'name'     => (string) ($p->name ?: $p->sku ?: 'Unnamed product'),
                'brand'    => (string) ($p->brand ?? ''),
                'part'     => (string) ($p->sku ?? ''),
                'mpn'      => (string) ($p->mpn ?? ''),
                'code'     => (string) ($p->upc ?: $p->ean ?: ''),
                'price'    => $p->price_cents !== null ? (int) $p->price_cents : null,
                'stock'    => $p->track_stock ? (int) ($stock[$p->external_id] ?? 0) : null,
                'is_new'   => ! $p->inventory_item_id && $marked && $p->first_seen_at && $p->first_seen_at > $marked->toDateTimeString(),
                'removed'  => $p->removed_at !== null,
                'category' => (string) ($p->category ?? ''),
                'item'     => null, 'item_name' => null, 'kind' => null, 'cat_to' => null, 'twins' => [],
            ];

            if ($p->inventory_item_id) {
                $row['action'] = 'linked';
                $row['item'] = (string) $p->inventory_item_id;
                $row['item_name'] = $matcher->name((string) $p->inventory_item_id);
            } elseif (! empty($p->settled_at)) {
                // MARKER-POS-CATEGORY-MAP: set aside by "Settle all": the item follows another copy
                $row['action'] = 'settled';
                foreach ($twins[$p->id] ?? [] as $tid) {
                    if (($t = $all[$tid] ?? null) && $t->inventory_item_id) {
                        $row['item'] = (string) $t->inventory_item_id;
                        $row['item_name'] = $matcher->name($row['item']);
                        break;
                    }
                }
            } elseif ($p->category !== null && isset($outSet[$p->category])) {
                $row['action'] = 'out'; // MARKER-POS-CATEGORY-MAP: its category is set to Leave out
            } elseif (! empty($twins[$p->id])) {
                // MARKER-POS-TWINS: in the Connected POS more than once. Shown with every copy and
                // its stock; the shop chooses.
                $row['action'] = 'twin';
                foreach ($twins[$p->id] as $tid) {
                    $t = $all[$tid] ?? null;
                    if (! $t) {
                        continue;
                    }
                    $row['twins'][] = [
                        'id'     => (int) $t->id,
                        'name'   => (string) ($t->name ?: $t->sku ?: 'Unnamed product'),
                        'sku'    => (string) ($t->sku ?? ''),
                        'stock'  => $t->track_stock ? (int) ($stock[$t->external_id] ?? 0) : null,
                        'linked' => (bool) $t->inventory_item_id,
                    ];
                    if ($t->inventory_item_id && ! $row['item']) {
                        $row['item'] = (string) $t->inventory_item_id;       // the item one of its copies has now
                        $row['kind'] = 'held';
                    }
                }
                if (! $row['item'] && ($hit = $matcher->findAny((array) $p))) {
                    $row['item'] = $hit['id'];                               // an item of the shop's no copy has yet
                    $row['kind'] = 'free';
                }
                $row['item_name'] = $row['item'] ? $matcher->name($row['item']) : null;
            } elseif ($hit = $matcher->find((array) $p)) {
                $row['action'] = 'merge';
                $row['item'] = $hit['id'];
                $row['item_name'] = $matcher->name($hit['id']);
                $row['kind'] = $hit['how'];
                if (in_array($hit['how'], PosMatcher::STRONG, true)) {
                    $matcher->take($hit['id']);
                } else {
                    $counts['check']++;
                }
            } else {
                $row['action'] = 'new';
                $land = $this->landing($conn, $p->category, true);
                $row['cat_to'] = $land['cat']['label'] ?? null;
                $row['cat_how'] = $land['how'];
            }
            $counts[$row['action']]++;
            $rows[] = $row;
        }

        return ['counts' => $counts, 'rows' => $rows];
    }

    // ── a run ───────────────────────────────────────────────────

    /** Begin a run over every waiting product the filters match. */
    public function start(TenantPosConnection $conn, array $f, ?string $runBy): void
    {
        $batch = CatalogChangeBatch::create([
            'tenant_id'  => $conn->tenant_id,
            'action'     => 'pos_import',
            'filter'     => $f,
            'item_count' => 0,
            'run_by'     => $runBy,
        ]);

        $total = $this->base($conn, $f)->whereNull('p.inventory_item_id')->whereNull('p.settled_at')->count();
        $conn->forceFill(['import_state' => [
            'running' => true, 'stopped' => false, 'error' => null, 'mode' => 'import',
            'batch_id' => $batch->id, 'filters' => $f, 'explicit' => ! empty($f['ids']),
            'total' => $total,
            'left_out' => empty($f['include_out']) && empty($f['ids'])
                ? max(0, $this->base($conn, $f, true)->whereNull('p.inventory_item_id')->whereNull('p.settled_at')->count() - $total) : 0,
            'done' => 0, 'last_id' => 0,
            'created' => 0, 'linked' => 0, 'uncategorized' => 0, 'check' => 0, 'twins' => 0, 'skipped' => 0, 'errors' => 0,
            'started_at' => now()->toIso8601String(), 'finished_at' => null,
        ]])->save();
    }

    /** Do one step from where the run stands. Returns true when there is more to do. */
    public function step(TenantPosConnection $conn): bool
    {
        $st = (array) $conn->import_state;
        if (($st['mode'] ?? 'import') === 'settle') {
            return $this->settleStep($conn); // MARKER-POS-CATEGORY-MAP
        }
        $f = (array) ($st['filters'] ?? []);
        $rows = $this->base($conn, $f)->whereNull('p.inventory_item_id')->whereNull('p.settled_at')->where('p.id', '>', (int) ($st['last_id'] ?? 0))
            ->orderBy('p.id')->limit(self::STEP)->get();

        $matcher = $rows->isEmpty() ? null : PosMatcher::forTenant($conn->tenant_id);
        $twins = $rows->isEmpty() ? [] : $this->twinMap($conn)[0];
        // MARKER-POS-CATEGORY-MAP: Stop is checked, and progress saved, every CHECK_EVERY products
        // rather than twice per product; a Stop still lands within a few products, place kept.
        $n = 0;
        foreach ($rows as $p) {
            if ($n > 0 && $n % self::CHECK_EVERY === 0) {
                if ($this->stopped($conn)) {
                    return $this->keepStop($conn, $st);
                }
                $conn->forceFill(['import_state' => $st])->save();
            }
            $n++;
            try {
                $did = ! empty($twins[$p->id])
                    ? 'twin' // in the Connected POS more than once: the shop picks, one at a time
                    : $this->importRow($conn, $p, $matcher, (string) $st['batch_id'], ! empty($st['explicit']));
            } catch (\Throwable $e) {
                $did = 'error';
                if (($st['errors'] ?? 0) === 0) {
                    \App\Support\JobFailureReporter::report(self::class, 'Connected POS import is skipping products it cannot bring in', $e, ['pos_item' => $p->id], $conn->tenant_id);
                }
            }
            $key = ['created' => 'created', 'created_uncat' => 'created', 'linked' => 'linked', 'check' => 'check', 'twin' => 'twins', 'skip' => 'skipped', 'error' => 'errors'][$did] ?? null;
            if ($key) {
                $st[$key] = ($st[$key] ?? 0) + 1;
            }
            if ($did === 'created_uncat') {
                $st['uncategorized'] = ($st['uncategorized'] ?? 0) + 1;
            }
            $st['done'] = ($st['done'] ?? 0) + 1;
            $st['last_id'] = (int) $p->id;
        }
        if ($rows->isNotEmpty()) {
            if ($this->stopped($conn)) {
                return $this->keepStop($conn, $st);
            }
            $conn->forceFill(['import_state' => $st])->save();
        }

        if ($rows->count() < self::STEP) {
            $st['running'] = false;
            $st['finished_at'] = now()->toIso8601String();
            $st['done'] = max((int) $st['done'], (int) ($st['total'] ?? 0));
            $fill = ['import_state' => $st];
            if (empty($st['explicit'])) {
                $fill['items_marked_at'] = now(); // what was new has now been looked at
            }
            $conn->forceFill($fill)->save();
            CatalogChangeBatch::where('id', $st['batch_id'])->update(['item_count' => (int) $st['created'] + (int) $st['linked']]);
            if ((int) $st['created'] > 0) {
                \App\Jobs\FindDuplicateItemsJob::dispatch($conn->tenant_id);
            }

            return false;
        }

        return true;
    }

    /** Has the shop pressed Stop since this step read its state? */
    private function stopped(TenantPosConnection $conn): bool
    {
        $raw = DB::table('tenant_pos_connections')->where('id', $conn->id)->value('import_state');

        return empty(((array) json_decode((string) $raw, true))['running']);
    }

    /** MARKER-POS-CATEGORY-MAP: Stop arrived mid-step: keep the stop, and the place. */
    private function keepStop(TenantPosConnection $conn, array $st): bool
    {
        $st['running'] = false;
        $st['stopped'] = true;
        $st['finished_at'] = now()->toIso8601String();
        $conn->forceFill(['import_state' => $st])->save();
        CatalogChangeBatch::where('id', $st['batch_id'])->update(['item_count' => (int) ($st['created'] ?? 0) + (int) ($st['linked'] ?? 0)]);

        return false;
    }

    public function fail(TenantPosConnection $conn, string $message): void
    {
        $st = (array) ($conn->import_state ?? []);
        $st['running'] = false;
        $st['error'] = Str::limit($message, 400);
        $st['finished_at'] = now()->toIso8601String();
        $conn->forceFill(['import_state' => $st])->save();
        if (! empty($st['batch_id'])) {
            CatalogChangeBatch::where('id', $st['batch_id'])->update(['item_count' => (int) ($st['created'] ?? 0) + (int) ($st['linked'] ?? 0)]);
        }
    }

    /**
     * Bring in one product the shop picked from the list.
     *
     * $as only matters for a product the Connected POS has more than once:
     *   'follow'  the Intake item follows THIS copy (taken off whichever copy has it now)
     *   'own'     this copy becomes an Intake item of its own
     *
     * @return array{did: string, item: ?string}
     */
    public function importOne(TenantPosConnection $conn, int $posItemId, ?string $runBy, ?string $as = null): array
    {
        $p = DB::table('tenant_pos_items as p')->where('p.tenant_id', $conn->tenant_id)->where('p.id', $posItemId)->first();
        if (! $p) {
            return ['did' => 'missing', 'item' => null];
        }
        if ($p->inventory_item_id) {
            return ['did' => 'already', 'item' => (string) $p->inventory_item_id];
        }

        [$twins, $all] = $p->removed_at ? [[], collect()] : $this->twinMap($conn);
        $isTwin = ! empty($twins[$p->id]);
        if ($isTwin && ! in_array($as, ['follow', 'own'], true)) {
            return ['did' => 'choose', 'item' => null];
        }

        // picks made one after another share a batch, so they can be undone together
        $batch = CatalogChangeBatch::where('tenant_id', $conn->tenant_id)->where('action', 'pos_import')->whereNull('undone_at')
            ->where('run_by', $runBy)->where('created_at', '>', now()->subMinutes(30))->orderByDesc('created_at')->get()
            ->first(fn ($b) => ! empty(($b->filter ?? [])['picked']));
        $batch ??= CatalogChangeBatch::create([
            'tenant_id' => $conn->tenant_id, 'action' => 'pos_import', 'filter' => ['picked' => true], 'item_count' => 0, 'run_by' => $runBy,
        ]);

        $matcher = PosMatcher::forTenant($conn->tenant_id);
        $did = $isTwin
            ? $this->importTwin($conn, $p, $matcher, (string) $batch->id, $as, array_map(fn ($id) => $all[$id] ?? null, $twins[$p->id]))
            : $this->importRow($conn, $p, $matcher, (string) $batch->id, true);
        if (in_array($did, ['created', 'created_uncat', 'linked', 'moved'], true)) {
            $batch->increment('item_count');
        }

        return [
            'did'  => $did === 'created_uncat' ? 'created' : $did,
            'item' => DB::table('tenant_pos_items')->where('id', $p->id)->value('inventory_item_id'),
        ];
    }

    /**
     * MARKER-POS-TWINS: a product the Connected POS has more than once, as the shop chose.
     *
     * @param  list<?object> $copies the other copies of this product
     * @return string created | created_uncat | linked | moved
     */
    private function importTwin(TenantPosConnection $conn, object $p, PosMatcher $matcher, string $batchId, string $as, array $copies, array $settled = []): string
    {
        $tenantId = $conn->tenant_id;

        return DB::transaction(function () use ($conn, $p, $matcher, $batchId, $as, $copies, $tenantId, $settled) {
            $was = PosCatalogSync::$applying;
            PosCatalogSync::$applying = true;
            try {
                $item = null;
                $kind = null;
                $from = null;

                if ($as === 'follow') {
                    // the copy that has the item now gives it up
                    foreach (array_filter($copies) as $c) {
                        if ($c->inventory_item_id && ($item = TenantInventoryItem::where('tenant_id', $tenantId)->find($c->inventory_item_id))) {
                            DB::table('tenant_pos_items')->where('id', $c->id)->update(['inventory_item_id' => null, 'snapshot' => null, 'conflict' => null]);
                            $kind = 'moved';
                            $from = (int) $c->id;
                            break;
                        }
                    }
                    // or an item of the shop's that no copy has yet
                    if (! $item && ($hit = $matcher->find((array) $p)) && in_array($hit['how'], PosMatcher::STRONG, true)) {
                        $item = TenantInventoryItem::where('tenant_id', $tenantId)->find($hit['id']);
                        $kind = $item ? 'linked' : null;
                    }
                    if ($item) {
                        $this->fillBlanks($item, $p);
                    }
                }

                if (! $item) {
                    $cat = $this->landing($conn, $p->category, true)['cat'];
                    $item = $this->create($tenantId, $p, $cat['id'] ?? null);
                    $kind = ($cat['id'] ?? null) ? 'created' : 'created_uncat';
                }

                DB::table('tenant_pos_items')->where('id', $p->id)->update(['inventory_item_id' => $item->id, 'snapshot' => null, 'conflict' => null, 'settled_at' => null]);
                $this->supplier($tenantId, $item, $p);
                // the item now follows this copy: its price and its count
                $this->sync->levelWith($conn, $item, $p, in_array($kind, ['created', 'created_uncat'], true));

                CatalogChangeItem::create([
                    'batch_id'  => $batchId,
                    'tenant_id' => $tenantId,
                    'item_id'   => $item->id,
                    'before'    => array_filter([
                        '_pos'    => $kind === 'moved' ? 'moved' : ($kind === 'linked' ? 'linked' : 'created'),
                        'product' => (string) ($p->name ?: $p->sku),
                        'ext'     => (string) $p->external_id,
                        'pos_id'  => (int) $p->id,
                        'from'    => $from, // the copy it followed before
                        'settled' => $settled ?: null, // MARKER-POS-CATEGORY-MAP: copies "Settle all" set aside
                    ], fn ($v) => $v !== null),
                    'after'     => null,
                ]);

                return $kind;
            } finally {
                PosCatalogSync::$applying = $was;
            }
        });
    }

    /**
     * One product: link it to the item it is, or make the item.
     *
     * @return string created | created_uncat | linked | check | skip (its item has gone)
     */
    private function importRow(TenantPosConnection $conn, object $p, PosMatcher $matcher, string $batchId, bool $explicit): string
    {
        $tenantId = $conn->tenant_id;
        $hit = $matcher->find((array) $p);

        if ($hit && ! $explicit && ! in_array($hit['how'], PosMatcher::STRONG, true)) {
            return 'check'; // shares only a SKU with an item: left for the shop to decide
        }

        return DB::transaction(function () use ($conn, $p, $matcher, $batchId, $hit, $tenantId) {
            $was = PosCatalogSync::$applying;
            PosCatalogSync::$applying = true; // what comes from the Connected POS is never sent back to it
            try {
                if ($hit) {
                    $item = TenantInventoryItem::where('tenant_id', $tenantId)->find($hit['id']);
                    if (! $item) {
                        return 'skip';
                    }
                    $this->fillBlanks($item, $p);
                    $kind = 'linked';
                } else {
                    $cat = $this->landing($conn, $p->category, true)['cat'];
                    $item = $this->create($tenantId, $p, $cat['id'] ?? null);
                    $matcher->learn((string) $item->id, (string) $item->name, $item->sku, $item->catalog_upc, $item->catalog_ean, $item->catalog_mpn, $item->shop_brand);
                    $kind = ($cat['id'] ?? null) ? 'created' : 'created_uncat';
                }

                DB::table('tenant_pos_items')->where('id', $p->id)->update(['inventory_item_id' => $item->id]);
                $matcher->take((string) $item->id);
                $this->supplier($tenantId, $item, $p);
                $this->sync->levelWith($conn, $item, $p, $kind !== 'linked');

                CatalogChangeItem::create([
                    'batch_id'  => $batchId,
                    'tenant_id' => $tenantId,
                    'item_id'   => $item->id,
                    'before'    => ['_pos' => $kind === 'linked' ? 'linked' : 'created', 'product' => (string) ($p->name ?: $p->sku), 'ext' => (string) $p->external_id, 'pos_id' => (int) $p->id],
                    'after'     => null,
                ]);

                return $kind;
            } finally {
                PosCatalogSync::$applying = $was;
            }
        });
    }

    private function create(string $tenantId, object $p, ?string $categoryId): TenantInventoryItem
    {
        $sku = $this->freeSku($tenantId, $p->sku ?: 'POS-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string) $p->external_id), 0, 12)));
        $code = $p->upc ?: $p->ean;
        // the shared catalog's content (photos, specs) when the barcode is one it knows, from a
        // distributor this shop holds. MARKER-CONNECTED-DISTRIBUTORS: never from one it doesn't.
        $held = $this->held[$tenantId] ??= \App\Support\ConnectedDistributors::codes($tenantId); // once per run, not per item
        $catalogId = $code && $held ? DB::table('platform_distributor_catalogs')->where('upc', $code)->where('is_active', true)
            ->whereIn('distributor_code', $held)->value('id') : null;

        $item = new TenantInventoryItem([
            'tenant_id'              => $tenantId,
            'category_id'            => $categoryId,
            'sku'                    => $sku,
            'name'                   => \App\Services\Distributors\CatalogTitleComposer::collapseRepeats((string) ($p->name ?: $sku)),
            'catalog_upc'            => $p->upc ? substr((string) $p->upc, 0, 20) : null,
            'catalog_ean'            => $p->ean ?: null,
            'catalog_mpn'            => $p->mpn ?: null,
            'shop_brand'             => $p->brand ?: null,
            'description'            => $p->description ?: null,
            'shop_sell_price_cents'  => $p->price_cents,
            'shop_cost_cents'        => $p->cost_cents,
            'distributor_catalog_id' => $catalogId,
            'is_active'              => true,
            'show_online'            => false,
            'allow_oversell'         => false,
            'is_stock_tracked'       => (bool) $p->track_stock,
            'computed_stock_count'   => 0,
        ]);
        // MARKER-POS-CATEGORY-MAP: where it came from, so Uncategorized can group it by its Connected POS category
        $item->forceFill([
            'source_category' => filled($p->category ?? null) ? Str::limit((string) $p->category, 160, '') : null,
            'source_name'     => self::SOURCE_NAME,
        ]);
        $item->save();

        return $item;
    }

    /** An item the shop already had: only what it left blank is filled. */
    private function fillBlanks(TenantInventoryItem $item, object $p): void
    {
        $fill = [];
        if (blank($item->catalog_upc) && filled($p->upc)) {
            $fill['catalog_upc'] = substr((string) $p->upc, 0, 20);
        }
        if (blank($item->catalog_ean) && filled($p->ean)) {
            $fill['catalog_ean'] = (string) $p->ean;
        }
        if (blank($item->catalog_mpn) && filled($p->mpn)) {
            $fill['catalog_mpn'] = (string) $p->mpn;
        }
        if (blank($item->shop_brand) && filled($p->brand)) {
            $fill['shop_brand'] = (string) $p->brand;
        }
        if ($item->shop_cost_cents === null && $p->cost_cents) {
            $fill['shop_cost_cents'] = (int) $p->cost_cents;
        }
        if ($fill) {
            $item->forceFill($fill)->save();
        }
    }

    /** The Connected POS's supplier for this product, as one of the shop's vendors. */
    private function supplier(string $tenantId, TenantInventoryItem $item, object $p): void
    {
        $name = trim((string) ($p->supplier ?? ''));
        if ($name === '') {
            return;
        }
        $key = mb_strtolower($name);
        if (! isset($this->vendors[$key])) {
            $v = TenantVendor::where('tenant_id', $tenantId)->whereRaw('LOWER(name) = ?', [$key])->first()
                ?? TenantVendor::create(['tenant_id' => $tenantId, 'name' => Str::limit($name, 190, ''), 'is_active' => true]);
            $this->vendors[$key] = (string) $v->id;
        }
        TenantInventoryItemVendor::firstOrCreate(
            ['inventory_item_id' => $item->id, 'vendor_id' => $this->vendors[$key]],
            ['vendor_sku' => $p->supplier_code ?: null, 'unit_cost_cents' => $p->cost_cents ?: null],
        );
        if (! $item->default_vendor_id) {
            $item->forceFill(['default_vendor_id' => $this->vendors[$key]])->save();
        }
    }

    /**
     * The shop's own category with the same name (or the same path) as the Connected POS's.
     * No match means Uncategorized, where the shop's usual tools sort it.
     *
     * @return array{id: string, label: string}|null
     */
    public function categoryFor(string $tenantId, ?string $posCategory): ?array
    {
        $want = self::catKey($posCategory);
        if ($want === '') {
            return null;
        }
        if ($this->catMap === null) {
            $this->catMap = [];
            $cats = TenantInventoryCategory::where('tenant_id', $tenantId)->get(['id', 'parent_id', 'name'])->keyBy('id');
            $leaf = [];
            foreach ($cats as $c) {
                $path = [$c->name];
                for ($up = $c, $i = 0; $up->parent_id && isset($cats[$up->parent_id]) && $i < 6; $i++) {
                    $up = $cats[$up->parent_id];
                    array_unshift($path, $up->name);
                }
                $hit = ['id' => (string) $c->id, 'label' => implode(' › ', $path)];
                $this->catById[(string) $c->id] = $hit;
                $this->catMap[self::catKey(implode('/', $path))] ??= $hit;
                $leaf[self::catKey($c->name)][] = $hit;
            }
            // a bare name counts only when exactly one of the shop's categories has it
            foreach ($leaf as $k => $hits) {
                if (count($hits) === 1) {
                    $this->catMap[$k] ??= $hits[0];
                }
            }
        }
        if (isset($this->catMap[$want])) {
            return $this->catMap[$want];
        }
        // "Parts / Tyres" in the Connected POS, "Tyres" here
        $last = self::catKey(Str::afterLast(str_replace(['>', '›', '\\'], '/', (string) $posCategory), '/'));

        return $last !== '' && $last !== $want ? ($this->catMap[$last] ?? null) : null;
    }

    private static function catKey(?string $v): string
    {
        $parts = array_filter(array_map(fn ($s) => mb_strtolower(trim(preg_replace('/\s+/', ' ', $s))), preg_split('#[/>›\\\\]+#u', (string) $v) ?: []), fn ($s) => $s !== '');

        return implode('/', $parts);
    }

    /** SKUs are unique per shop, archived items included. */
    private function freeSku(string $tenantId, string $want): string
    {
        $want = Str::limit($want, 60, '');
        $sku = $want;
        for ($n = 2; TenantInventoryItem::withTrashed()->where('tenant_id', $tenantId)->where('sku', $sku)->exists(); $n++) {
            $sku = Str::limit($want, 56, '') . '-' . $n;
        }

        return $sku;
    }

    // ── MARKER-POS-CATEGORY-MAP: where each Connected POS category lands ──

    /**
     * Where a product in this Connected POS category lands: the shop's map first, then a
     * category of the same name (or path).
     *
     * @return array{cat: ?array{id: string, label: string}, how: string} how: map | name | uncat | out | none
     */
    public function landing(TenantPosConnection $conn, ?string $posCategory, bool $ignoreOut = false): array
    {
        $map = $this->mapOf($conn);
        $k = self::catKey($posCategory);
        if ($k !== '' && isset($map[$k])) {
            $to = $map[$k];
            if ($to === 'out' && ! $ignoreOut) {
                return ['cat' => null, 'how' => 'out'];
            }
            if ($to === 'uncat') {
                return ['cat' => null, 'how' => 'uncat'];
            }
            if ($to !== 'out') {
                $this->categoryFor($conn->tenant_id, 'x'); // builds the index
                if (isset($this->catById[$to])) {
                    return ['cat' => $this->catById[$to], 'how' => 'map'];
                }
                // a mapped category the shop has since deleted falls back to the name
            }
        }
        $cat = $this->categoryFor($conn->tenant_id, $posCategory);

        return ['cat' => $cat, 'how' => $cat ? 'name' : 'none'];
    }

    /** The shop's map, keyed the way categories are compared. @return array<string, string> */
    private function mapOf(TenantPosConnection $conn): array
    {
        if (! isset($this->maps[$conn->id])) {
            $m = [];
            foreach ((array) ($conn->category_map ?? []) as $raw => $to) {
                if (($k = self::catKey((string) $raw)) !== '' && is_string($to) && $to !== '') {
                    $m[$k] = $to;
                }
            }
            $this->maps[$conn->id] = $m;
        }

        return $this->maps[$conn->id];
    }

    /** Connected POS categories (as that POS writes them) set to Leave out. @return list<string> */
    public function outCategories(TenantPosConnection $conn): array
    {
        if (! array_filter((array) ($conn->category_map ?? []), fn ($v) => $v === 'out')) {
            return [];
        }
        $out = [];
        $keys = array_keys(array_filter($this->mapOf($conn), fn ($v) => $v === 'out'));
        if (! $keys) {
            return [];
        }
        $keys = array_flip($keys);
        // every spelling the Connected POS uses for those categories
        foreach (DB::table('tenant_pos_items')->where('tenant_id', $conn->tenant_id)->whereNotNull('category')->distinct()->pluck('category') as $c) {
            if (isset($keys[self::catKey($c)])) {
                $out[] = (string) $c;
            }
        }

        return $out;
    }

    private function forget(TenantPosConnection $conn): void
    {
        unset($this->maps[$conn->id]);
        $this->catMap = null;
        $this->catById = [];
    }

    /**
     * One row per Connected POS category, for the map on the Import screen.
     *
     * @return list<array{category: string, n: int, linked: int, waiting: int, how: string, to: string, label: ?string}>
     */
    public function categoryRows(TenantPosConnection $conn): array
    {
        $rows = DB::table('tenant_pos_items')->where('tenant_id', $conn->tenant_id)->whereNull('removed_at')
            ->whereNotNull('category')->where('category', '!=', '')
            ->selectRaw('category, COUNT(*) n, SUM(inventory_item_id IS NOT NULL) linked, SUM(inventory_item_id IS NULL AND settled_at IS NULL) waiting')
            ->groupBy('category')->orderBy('category')->limit(1000)->get();

        $order = ['none' => 0, 'map' => 1, 'uncat' => 2, 'name' => 3, 'out' => 4];
        $out = [];
        foreach ($rows as $r) {
            $land = $this->landing($conn, $r->category);
            $out[] = [
                'category' => (string) $r->category,
                'n'        => (int) $r->n,
                'linked'   => (int) $r->linked,
                'waiting'  => (int) $r->waiting,
                'how'      => $land['how'],
                'to'       => $land['how'] === 'out' ? 'out' : ($land['how'] === 'uncat' ? 'uncat' : (string) ($land['cat']['id'] ?? '')),
                'label'    => $land['cat']['label'] ?? null,
            ];
        }
        // MARKER-POS-MAP-OUT-TOP: a left-out category that still has items in Intake sorts to the
        // top, so its Remove button is never hidden behind "show all"
        $rank = fn ($r) => $r['how'] === 'out' && $r['linked'] > 0 ? -1 : ($order[$r['how']] ?? 9);
        usort($out, fn ($a, $b) => [$rank($a), mb_strtolower($a['category'])] <=> [$rank($b), mb_strtolower($b['category'])]);

        return $out;
    }

    /** The shop's categories as path labels, for the map's pickers. @return array<string, string> id => label */
    public function categoryChoices(string $tenantId): array
    {
        $this->categoryFor($tenantId, 'x');
        $c = array_column($this->catById, 'label', 'id');
        asort($c, SORT_NATURAL | SORT_FLAG_CASE);

        return $c;
    }

    /**
     * Save the map. $pairs is [Connected POS category => target]; a target is a category id,
     * "out", "uncat", "new" (make a category by that name), or "" (same name, no entry).
     * Then the items already brought in that are still Uncategorized take their category.
     *
     * @return array{saved: int, created: int, moved: int}
     */
    public function saveMap(TenantPosConnection $conn, array $pairs): array
    {
        $map = (array) ($conn->category_map ?? []);
        $created = 0;
        $choices = $this->categoryChoices($conn->tenant_id);
        foreach ($pairs as $raw => $to) {
            $raw = Str::limit(trim((string) $raw), 190, '');
            $to = trim((string) $to);
            if ($raw === '') {
                continue;
            }
            if ($to === 'new') {
                [$id, $made] = $this->ensurePath($conn->tenant_id, $raw);
                $created += $made;
                $to = $id;
                $this->forget($conn);
                $choices = $this->categoryChoices($conn->tenant_id);
            }
            if ($to !== '' && ! in_array($to, ['out', 'uncat'], true) && ! isset($choices[$to])) {
                continue; // not one of this shop's categories
            }
            // a choice that is what the name would give anyway needs no entry
            unset($map[$raw]);
            $conn->category_map = $map;
            $this->forget($conn);
            $byName = $this->categoryFor($conn->tenant_id, $raw);
            if ($to !== '' && ! ($byName && $byName['id'] === $to)) {
                $map[$raw] = $to;
            }
        }
        $conn->forceFill(['category_map' => $map ?: null])->save();
        $this->forget($conn);

        return ['saved' => count($map), 'created' => $created, 'moved' => $this->applyToUncategorized($conn)];
    }

    /** Make a category for every Connected POS category that lands nowhere. @return array{created: int, moved: int} */
    public function createMissing(TenantPosConnection $conn): array
    {
        $created = 0;
        foreach ($this->categoryRows($conn) as $r) {
            if ($r['how'] === 'none') {
                $created += $this->ensurePath($conn->tenant_id, $r['category'])[1];
                $this->forget($conn);
            }
        }

        return ['created' => $created, 'moved' => $this->applyToUncategorized($conn)];
    }

    /**
     * The shop's category for a Connected POS path ("Helmets/Kids" → Helmets › Kids),
     * reusing each level that already exists. @return array{0: string, 1: int} id, how many made
     */
    private function ensurePath(string $tenantId, string $path): array
    {
        $parts = array_values(array_filter(array_map('trim', preg_split('#[/>›\\\\]+#u', $path) ?: []), fn ($s) => $s !== ''));
        $parent = null;
        $made = 0;
        foreach ($parts ?: [$path] as $name) {
            $name = Str::limit($name, 128, '');
            $hit = TenantInventoryCategory::where('tenant_id', $tenantId)
                ->when($parent, fn ($q) => $q->where('parent_id', $parent), fn ($q) => $q->whereNull('parent_id'))
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
            if (! $hit) {
                $base = Str::slug($name) ?: 'category';
                $slug = $base;
                for ($n = 2; TenantInventoryCategory::where('tenant_id', $tenantId)->where('slug', $slug)->exists(); $n++) {
                    $slug = $base . '-' . $n;
                }
                $hit = TenantInventoryCategory::create([
                    'tenant_id' => $tenantId, 'parent_id' => $parent, 'name' => $name,
                    'slug' => $slug, 'sort_order' => 0, 'source' => 'manual',
                ]);
                $made++;
            }
            $parent = (string) $hit->id;
        }

        return [$parent, $made];
    }

    /**
     * Items brought in from the Connected POS that are still Uncategorized take the category
     * their Connected POS category now lands in. A category the shop set is never changed.
     */
    public function applyToUncategorized(TenantPosConnection $conn): int
    {
        $this->forget($conn);
        $moved = 0;
        foreach ($this->categoryRows($conn) as $r) {
            if (! in_array($r['how'], ['map', 'name'], true) || $r['to'] === '' || $r['linked'] === 0) {
                continue;
            }
            $moved += DB::table('tenant_inventory_items as i')
                ->join('tenant_pos_items as p', 'p.inventory_item_id', '=', 'i.id')
                ->where('p.tenant_id', $conn->tenant_id)->where('i.tenant_id', $conn->tenant_id)
                ->where('p.category', $r['category'])->whereNull('i.category_id')
                ->update(['i.category_id' => $r['to'], 'i.updated_at' => now()]);
        }

        return $moved;
    }

    /**
     * For a category set to Leave out: take back the items Import already made from it, the
     * way Undo does (anything sold or adjusted since stays). Items the shop already had and
     * Import only linked are left as they are.
     *
     * @return array{removed: int, kept: int, linked: int, left: int}
     */
    public function removeImported(TenantPosConnection $conn, string $posCategory, int $limit = 500): array
    {
        $itemIds = DB::table('tenant_pos_items')->where('tenant_id', $conn->tenant_id)->where('category', $posCategory)
            ->whereNotNull('inventory_item_id')->pluck('inventory_item_id')->map(fn ($v) => (string) $v)->all();
        $made = [];
        foreach (array_chunk($itemIds, 1000) as $chunk) {
            foreach (CatalogChangeItem::where('tenant_id', $conn->tenant_id)->whereIn('item_id', $chunk)->whereNull('restored_at')->get() as $row) {
                if ((((array) $row->before)['_pos'] ?? '') === 'created') {
                    $made[(string) $row->item_id] = (string) $row->batch_id;
                }
            }
        }
        $batches = CatalogChangeBatch::where('tenant_id', $conn->tenant_id)->where('action', 'pos_import')
            ->whereIn('id', array_unique(array_values($made)))->get()->keyBy('id');
        $removed = $kept = $done = 0;
        foreach ($made as $itemId => $batchId) {
            if ($done >= $limit) {
                break;
            }
            $done++;
            if (! ($b = $batches[$batchId] ?? null)) {
                continue;
            }
            $res = $this->undo($b, $itemId);
            $removed += $res['restored'];
            $kept += $res['kept'];
        }

        return ['removed' => $removed, 'kept' => $kept, 'linked' => count($itemIds) - count($made), 'left' => max(0, count($made) - $done)];
    }

    // ── MARKER-POS-CATEGORY-MAP: settle every product the Connected POS has more than once ──

    /**
     * Groups of copies of one product, oldest copy first, with what "Settle all" would do.
     *
     * @return array{0: array<int, array{ids: list<int>, win: ?int, rule: string}>, 1: \Illuminate\Support\Collection}
     *         rule: stock | barcode | oldest | conflict (two copies have stock) | held (the item follows one copy already) | own (two copies are items already)
     */
    public function settleGroups(TenantPosConnection $conn): array
    {
        [$twins, $all] = $this->twinMap($conn);
        $stock = DB::table('tenant_pos_stock')->where('tenant_id', $conn->tenant_id)->selectRaw('external_item_id, SUM(qty) q')->groupBy('external_item_id')->pluck('q', 'external_item_id');
        $groups = [];
        $seen = [];
        foreach ($twins as $id => $others) {
            if (isset($seen[$id])) {
                continue;
            }
            $ids = array_merge([(int) $id], array_map('intval', $others));
            sort($ids);
            foreach ($ids as $i) {
                $seen[$i] = true;
            }
            $copies = array_values(array_filter(array_map(fn ($i) => $all[$i] ?? null, $ids)));
            if (count($copies) < 2) {
                continue;
            }
            $linked = array_values(array_filter($copies, fn ($c) => $c->inventory_item_id));
            $open = array_filter($copies, fn ($c) => ! $c->inventory_item_id && ! $c->settled_at);
            if (! $open) {
                continue; // nothing left to decide
            }
            if (count($linked) > 1) {
                $groups[$ids[0]] = ['ids' => $ids, 'win' => null, 'rule' => 'own'];
                continue;
            }
            if (count($linked) === 1) {
                $groups[$ids[0]] = ['ids' => $ids, 'win' => (int) $linked[0]->id, 'rule' => 'held'];
                continue;
            }
            $withStock = array_values(array_filter($copies, fn ($c) => $c->track_stock && (int) ($stock[$c->external_id] ?? 0) > 0));
            if (count($withStock) > 1) {
                $groups[$ids[0]] = ['ids' => $ids, 'win' => null, 'rule' => 'conflict'];
            } elseif (count($withStock) === 1) {
                $groups[$ids[0]] = ['ids' => $ids, 'win' => (int) $withStock[0]->id, 'rule' => 'stock'];
            } elseif ($withCode = array_values(array_filter($copies, fn ($c) => filled($c->upc) || filled($c->ean)))) {
                $groups[$ids[0]] = ['ids' => $ids, 'win' => (int) $withCode[0]->id, 'rule' => 'barcode'];
            } else {
                $groups[$ids[0]] = ['ids' => $ids, 'win' => (int) $copies[0]->id, 'rule' => 'oldest'];
            }
        }
        ksort($groups);

        return [$groups, $all];
    }

    /** What "Settle all" would do, in numbers. */
    public function settlePlan(TenantPosConnection $conn): array
    {
        $c = ['groups' => 0, 'products' => 0, 'stock' => 0, 'barcode' => 0, 'oldest' => 0, 'held' => 0, 'conflict' => 0, 'own' => 0];
        foreach ($this->settleGroups($conn)[0] as $g) {
            $c['groups']++;
            $c['products'] += count($g['ids']);
            $c[$g['rule']]++;
        }
        $c['will'] = $c['stock'] + $c['barcode'] + $c['oldest'] + $c['held'];

        return $c;
    }

    /** Begin a settle run. Same live progress, Stop and Resume as an import, on one undoable batch. */
    public function settleStart(TenantPosConnection $conn, ?string $runBy): int
    {
        $plan = $this->settlePlan($conn);
        $batch = CatalogChangeBatch::create([
            'tenant_id' => $conn->tenant_id, 'action' => 'pos_import', 'filter' => ['settle' => true], 'item_count' => 0, 'run_by' => $runBy,
        ]);
        $conn->forceFill(['import_state' => [
            'running' => true, 'stopped' => false, 'error' => null, 'mode' => 'settle',
            'batch_id' => $batch->id, 'filters' => [], 'explicit' => false,
            'total' => $plan['groups'], 'done' => 0, 'last_id' => 0,
            'by_stock' => 0, 'by_barcode' => 0, 'by_oldest' => 0, 'held' => 0, 'conflict' => 0, 'own' => 0,
            'created' => 0, 'linked' => 0, 'uncategorized' => 0, 'errors' => 0,
            'started_at' => now()->toIso8601String(), 'finished_at' => null,
        ]])->save();

        return $plan['groups'];
    }

    private function settleStep(TenantPosConnection $conn): bool
    {
        $st = (array) $conn->import_state;
        [$groups, $all] = $this->settleGroups($conn);
        $todo = array_slice(array_filter($groups, fn ($k) => $k > (int) ($st['last_id'] ?? 0), ARRAY_FILTER_USE_KEY), 0, self::SETTLE_STEP, true);
        $matcher = $todo ? PosMatcher::forTenant($conn->tenant_id) : null;
        $n = 0;
        foreach ($todo as $min => $g) {
            if ($n > 0 && $n % 10 === 0) {
                if ($this->stopped($conn)) {
                    return $this->keepStop($conn, $st);
                }
                $conn->forceFill(['import_state' => $st])->save();
            }
            $n++;
            $losers = array_values(array_filter($g['ids'], fn ($i) => $i !== $g['win'] && ($c = $all[$i] ?? null) && ! $c->inventory_item_id && ! $c->settled_at));
            try {
                if ($g['rule'] === 'held') {
                    $item = (string) $all[$g['win']]->inventory_item_id;
                    DB::transaction(function () use ($conn, $losers, $item, $st, $all, $g) {
                        DB::table('tenant_pos_items')->where('tenant_id', $conn->tenant_id)->whereIn('id', $losers)->update(['settled_at' => now()]);
                        CatalogChangeItem::create([
                            'batch_id' => $st['batch_id'], 'tenant_id' => $conn->tenant_id, 'item_id' => $item, 'after' => null,
                            'before' => ['_pos' => 'settled', 'product' => (string) ($all[$g['win']]->name ?: $all[$g['win']]->sku), 'settled' => $losers],
                        ]);
                    });
                    $st['held']++;
                } elseif (in_array($g['rule'], ['stock', 'barcode', 'oldest'], true)) {
                    $p = DB::table('tenant_pos_items')->where('tenant_id', $conn->tenant_id)->where('id', $g['win'])->first();
                    if ($p && ! $p->inventory_item_id) {
                        $copies = array_map(fn ($i) => $all[$i] ?? null, array_values(array_diff($g['ids'], [$g['win']])));
                        $did = $this->importTwin($conn, $p, $matcher, (string) $st['batch_id'], 'follow', $copies, $losers);
                        DB::table('tenant_pos_items')->where('tenant_id', $conn->tenant_id)->whereIn('id', $losers)->update(['settled_at' => now()]);
                        if ($itemId = DB::table('tenant_pos_items')->where('id', $p->id)->value('inventory_item_id')) {
                            $matcher->take((string) $itemId);
                        }
                        $st['by_' . $g['rule']]++;
                        $st[$did === 'linked' ? 'linked' : 'created']++;
                        if ($did === 'created_uncat') {
                            $st['uncategorized']++;
                        }
                    }
                } else {
                    $st[$g['rule']]++; // conflict / own: left for the shop
                }
            } catch (\Throwable $e) {
                if (($st['errors'] ?? 0) === 0) {
                    \App\Support\JobFailureReporter::report(self::class, 'Settling Connected POS duplicates is skipping products it cannot settle', $e, ['pos_item' => $g['win']], $conn->tenant_id);
                }
                $st['errors']++;
            }
            $st['done']++;
            $st['last_id'] = (int) $min;
        }

        if ($this->stopped($conn)) {
            return $this->keepStop($conn, $st);
        }
        $more = count($todo) >= self::SETTLE_STEP;
        if (! $more) {
            $st['running'] = false;
            $st['finished_at'] = now()->toIso8601String();
            $st['done'] = max((int) $st['done'], (int) ($st['total'] ?? 0));
        }
        $conn->forceFill(['import_state' => $st])->save();
        CatalogChangeBatch::where('id', $st['batch_id'])->update(['item_count' => (int) $st['created'] + (int) $st['linked'] + (int) $st['held']]);

        return $more;
    }

    // ── undo ────────────────────────────────────────────────────

    /**
     * Put a Connected POS import back. A link is removed. An item the import made is
     * removed, with the stock the Connected POS gave it, unless it has been sold or had
     * its stock changed in Intake since — those are kept and counted.
     *
     * @return array{restored: int, kept: int, keptItems: list<string>}
     */
    public function undo(CatalogChangeBatch $batch, ?string $onlyItemId = null, ?string $by = null): array
    {
        $restored = 0;
        $kept = 0;
        $keptItems = [];

        $rows = CatalogChangeItem::where('batch_id', $batch->id)->whereNull('restored_at')
            ->when($onlyItemId, fn ($q) => $q->where('item_id', $onlyItemId))->cursor();

        foreach ($rows as $row) {
            $b = (array) ($row->before ?? []);
            // MARKER-POS-CATEGORY-MAP: copies set aside by "Settle all" come back to the list
            if (! empty($b['settled'])) {
                DB::table('tenant_pos_items')->where('tenant_id', $batch->tenant_id)->whereIn('id', array_map('intval', (array) $b['settled']))->update(['settled_at' => null]);
            }
            if (($b['_pos'] ?? '') === 'settled') {
                // only copies were set aside; the item and its link were the shop's already
                $row->restored_at = now();
                $row->save();
                $restored++;
                continue;
            }
            $made = ($b['_pos'] ?? '') === 'created';
            $moved = ($b['_pos'] ?? '') === 'moved';
            $item = TenantInventoryItem::withTrashed()->where('tenant_id', $batch->tenant_id)->find($row->item_id);

            if ($made && $item && $this->usedSince($item)) {
                $kept++;
                if (count($keptItems) < 20) {
                    $keptItems[] = $item->name;
                }
                continue;
            }

            try {
              DB::transaction(function () use ($batch, $row, $item, $made, $moved, $b) {
                DB::table('tenant_pos_items')->where('tenant_id', $batch->tenant_id)->where('inventory_item_id', $row->item_id)
                    ->update(['inventory_item_id' => null, 'snapshot' => null, 'conflict' => null]);
                // MARKER-POS-TWINS: the item goes back to following the copy it followed before
                if ($moved && $item && ! empty($b['from'])) {
                    DB::table('tenant_pos_items')->where('tenant_id', $batch->tenant_id)->where('id', (int) $b['from'])
                        ->whereNull('inventory_item_id')->update(['inventory_item_id' => $item->id]);
                }
                if ($made && $item) {
                    DB::table('tenant_inventory_movements')->where('tenant_id', $batch->tenant_id)->where('inventory_item_id', $item->id)->delete();
                    DB::table('tenant_inventory_item_locations')->where('inventory_item_id', $item->id)->delete();
                    TenantInventoryItemVendor::where('inventory_item_id', $item->id)->delete();
                    DB::table('tenant_pos_pushes')->where('tenant_id', $batch->tenant_id)->whereIn('kind', ['item_create', 'item_update', 'item_details'])->where('ref_id', $item->id)->delete();
                    $item->forceDelete();
                }
                $row->restored_at = now();
                $row->save();
              });
            } catch (\Throwable $e) {
                // something else in Intake now depends on this item: it stays, and is counted as kept
                \App\Support\JobFailureReporter::report(self::class, 'Connected POS import undo kept an item it could not remove', $e, ['item' => $row->item_id], $batch->tenant_id);
                $kept++;
                if ($item && count($keptItems) < 20) {
                    $keptItems[] = $item->name;
                }
                continue;
            }
            $restored++;
        }

        if ($onlyItemId === null) {
            $batch->undone_at = now();
            $batch->undone_by = $by;
            $batch->restored_count = $restored;
            $batch->kept_count = $kept;
            $batch->save();
        }

        return ['restored' => $restored, 'kept' => $kept, 'keptItems' => $keptItems];
    }

    /** Sold, or its stock changed by anything other than the Connected POS's own counts. */
    public function usedSince(TenantInventoryItem $item): bool
    {
        return DB::table('tenant_sale_items')->where('inventory_item_id', $item->id)->exists()
            || DB::table('tenant_inventory_movements')->where('inventory_item_id', $item->id)->where('movement_type', '!=', 'pos_sync')->exists();
    }
}
