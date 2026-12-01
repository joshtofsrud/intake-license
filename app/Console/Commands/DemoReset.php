<?php

namespace App\Console\Commands;

use App\Models\DemoSetting;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * restore a demo tenant from its frozen template.
 *
 * Runs hourly on the hour, and on demand. Everything visitors did is discarded;
 * the template is never modified. Dates are shifted by whole weeks so the demo
 * always reads as a live, busy shop rather than a museum piece.
 */
class DemoReset extends Command
{
    protected $signature   = 'demo:reset {--slug=demo : Which demo tenant} {--force : Ignore the pause}';
    protected $description = 'Restore the demo tenant from its frozen template';

    /**
     * MARKER-DEMO-RESET-SAFE: one reset at a time (the hourly run and the Reset
     * button used to be able to overlap, one wiping while the other restored),
     * and the wipe + restore is one transaction, so a failed reset leaves the
     * demo as it was instead of empty.
     */
    public function handle(): int
    {
        $slug = (string) $this->option('slug');
        $lock = \Illuminate\Support\Facades\Cache::lock('demo-reset:' . $slug, 1800);
        if (! $lock->get()) {
            $this->info("A reset of '{$slug}' is already running — skipping.");
            return self::SUCCESS;
        }
        try {
            return $this->runReset($slug);
        } finally {
            $lock->release();
        }
    }

    private function runReset(string $slug): int
    {

        if (! $this->option('force')) {
            $pausedUntil = DemoSetting::get("paused_until:{$slug}");
            if ($pausedUntil && CarbonImmutable::parse($pausedUntil)->isFuture()) {
                $this->line('paused until ' . $pausedUntil . ' — skipping');
                return self::SUCCESS;
            }
        }

        $local = Storage::disk('local');
        $dir   = "demo/{$slug}";
        if (! $local->exists("{$dir}/manifest.json") || ! $local->exists("{$dir}/template.jsonl")) {
            $this->error("No frozen template at storage/app/{$dir} — run demo:build-template first.");
            $this->reportRefusal("No frozen template at storage/app/{$dir}", $slug);
            return self::FAILURE;
        }
        $manifest = json_decode($local->get("{$dir}/manifest.json"), true);
        $tenantId = $manifest['tenant_id'] ?? null;
        $tables   = $manifest['tables'] ?? [];
        if (! $tenantId || ! $tables) {
            $this->error('Manifest is missing tenant_id or tables.');
            $this->reportRefusal('Manifest is missing tenant_id or tables', $slug);
            return self::FAILURE;
        }

        // the subdomain must belong to the manifest's tenant (or nobody), never to a stray
        $holder = Tenant::withTrashed()->where('subdomain', $slug)->where('id', '!=', $tenantId)->first();
        if ($holder) {
            $this->error("Refusing: tenant {$holder->id} holds subdomain '{$slug}' but the manifest expects {$tenantId}. Rebuild the template (demo:build-template --from=… --force).");
            $this->reportRefusal("subdomain '{$slug}' is held by {$holder->id}, not the manifest's {$tenantId} — rebuild the template", $slug, $tenantId);
            return self::FAILURE;
        }

        $tenant = Tenant::withTrashed()->find($tenantId);
        if ($tenant && ! $tenant->is_demo) {
            $this->error('Refusing: the manifest tenant is not flagged is_demo.');
            $this->reportRefusal('Manifest tenant is not flagged is_demo', $slug, $tenantId);
            return self::FAILURE;
        }

        $shiftDays = $this->shiftDays($manifest, $slug);
        $started   = microtime(true);

        // nothing to undo when nobody has been in since the last reset
        if (! $this->option('force')) {
            $lastEntry = DemoSetting::get("last_entry_at:{$slug}");
            $lastReset = DemoSetting::get("last_reset_at:{$slug}");
            if ($lastReset && (! $lastEntry || $lastEntry <= $lastReset)) {
                $this->info('No demo entries since the last reset — skipping (use --force to reset anyway).');
                return self::SUCCESS;
            }
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        // MARKER-DEMO-RESET-NOLOCK: under the default REPEATABLE READ, deleting
        // the demo's rows also locks the index GAPS beside them, so for the
        // whole reset (1.5-3 minutes) any other shop whose tenant id sorts next
        // to the demo's couldn't insert into those tables: The Bike Hub's page
        // views hit "Lock wait timeout" at 05:01 on Oct 28. READ COMMITTED locks
        // only the demo's own rows. It applies to the next transaction only.
        // Statement-based binary logging can't replicate READ COMMITTED writes,
        // so on such a server the reset keeps the old behaviour.
        $binlog = strtoupper((string) (DB::selectOne('SELECT @@binlog_format AS f')->f ?? ''));
        if ($binlog !== 'STATEMENT') {
            DB::statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        } else {
            $this->warn('binlog_format is STATEMENT: resetting with gap locks (other shops may wait on the demo).');
        }
        DB::beginTransaction();
        try {
            // wipe: child tables first is unnecessary with checks off, and the
            // manifest order is the copy order anyway
            // the manifest lists 'tenants' too (the
            // freeze records the tenant row under that name), but it has no
            // tenant_id column and is removed by id just below.
            foreach (array_reverse($tables) as $t) {
                if ($t === 'tenants') continue;
                DB::table($t)->where('tenant_id', $tenantId)->delete();
            }
            DB::table('tenants')->where('id', $tenantId)->delete();

            $rows = 0; $buffer = []; $current = null;
            $fh = fopen(storage_path("app/{$dir}/template.jsonl"), 'r');
            while (($line = fgets($fh)) !== false) {
                $line = trim($line);
                if ($line === '') continue;
                $entry = json_decode($line, true);
                if (! $entry) continue;
                $table = $entry['table'];
                // permission claims are a legal record of who
                // confirmed what; the demo's copy of the source shop's claims (its
                // owner's IPs under a made-up name) is never loaded.
                if ($table === 'tenant_consent_attestations') continue;
                // MARKER-DEMO-NO-DOMAINS: a template frozen before the build
                // stopped copying custom domains still carries the source
                // shop's; never load them (the wipe above clears the old row).
                if ($table === 'tenant_domains') continue;
                $row   = $this->shiftRow($table, $entry['row'], $shiftDays);

                if ($current !== null && $table !== $current) {
                    $this->flush($current, $buffer);
                    $buffer = [];
                }
                $current  = $table;
                $buffer[] = $row;
                $rows++;
                if (count($buffer) >= 200) {
                    $this->flush($current, $buffer);
                    $buffer = [];
                }
            }
            fclose($fh);
            if ($buffer) $this->flush($current, $buffer);
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack(); // the demo keeps whatever it had before this reset started
            \App\Support\JobFailureReporter::report(self::class, "demo:reset failed mid-restore and was rolled back — the '{$slug}' demo is unchanged", $e, ['slug' => $slug, 'rows_before_failure' => $rows ?? 0], $tenantId);
            throw $e;
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        // every communication switch off after each rebuild
        // (the template carries the source shop's settings). The mail guard
        // stops anything that ignores these switches anyway.
        DB::table('tenant_consent_attestations')->where('tenant_id', $tenantId)->delete();
        if ($demoTenant = \App\Models\Tenant::find($tenantId)) {
            $settings = (array) ($demoTenant->settings ?? []);
            foreach (array_keys($settings) as $k) {
                if (str_starts_with((string) $k, 'notify_')) {
                    $settings[$k] = false;
                }
            }
            $demoTenant->settings            = $settings;
            $demoTenant->sms_enabled         = false;
            $demoTenant->campaigns_paused_at = now();
            $demoTenant->saveQuietly();
        }

        // media: the frozen snapshot is authoritative
        $public = Storage::disk('public');
        $public->deleteDirectory('tenants/' . $tenantId);
        foreach ($local->allFiles("{$dir}/files") as $file) {
            $rel = substr($file, strlen("{$dir}/files") + 1);
            $public->put('tenants/' . $tenantId . '/' . $rel, $local->get($file));
        }

        $this->realignAppointments($tenantId);
        $this->stockShelves($tenantId);

        // sessions from before this moment are stale; the banner middleware
        // compares against this and ejects them
        DemoSetting::put("epoch:{$slug}", (string) now()->timestamp);
        DemoSetting::put("last_reset_at:{$slug}", now()->toIso8601String());
        DemoSetting::put("shift_days:{$slug}", (string) $shiftDays);

        $secs = round(microtime(true) - $started, 1);
        $this->info("demo '{$slug}' reset: {$rows} rows, dates shifted {$shiftDays} days, {$secs}s");
        Log::info('demo-reset: complete', ['slug' => $slug, 'rows' => $rows, 'shift_days' => $shiftDays, 'seconds' => $secs]);
        return self::SUCCESS;
    }

    /**
     * MARKER-DEMO-STOCK: put stock on the demo's real catalog items.
     *
     * The source shop carries a catalog with no counted stock, so the copy had
     * 0 on hand everywhere. Only items the shop already sorted into a category
     * are stocked - real products, nothing invented. The roll is taken from the
     * item's own SKU and name, so each reset lands on the same shelves. Goes
     * through InventoryService so the movement ledger and the cached counts
     * agree. A failure here is reported but never fails the reset.
     */
    private function stockShelves(string $tenantId): void
    {
        try {
            $tenant   = Tenant::find($tenantId);
            $location = \App\Models\Tenant\TenantLocation::where('tenant_id', $tenantId)
                ->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->first();
            if (! $tenant || ! $location) {
                $this->warn('demo stock: no tenant or active location, shelves left empty');
                return;
            }
            if (\App\Models\Tenant\TenantInventoryItem::where('tenant_id', $tenantId)->where('computed_stock_count', '>', 0)->exists()) {
                $this->line('demo stock: the template already carries stock, left as it is');
                return;
            }

            $svc = app(\App\Services\Pos\InventoryService::class);
            $stocked = 0; $low = 0;

            \App\Models\Tenant\TenantInventoryItem::where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->whereNotNull('category_id')
                ->whereNull('merged_into_id')
                ->orderBy('id')
                ->chunkById(200, function ($items) use ($svc, $tenant, $location, &$stocked, &$low) {
                    foreach ($items as $item) {
                        $price = $item->effectiveSellPriceCents();
                        if ($price === null || $price <= 0) {
                            continue;   // nothing to sell it for
                        }
                        $roll = crc32($item->sku . '|' . $item->name) % 100;
                        if ($roll >= 65) {
                            continue;   // about a third stay out of stock
                        }
                        $qty = $roll < 10 ? 1 : 2 + ($roll % 7);
                        if ($price > 50000) {
                            $qty = min($qty, 2);   // nobody shelves eight of a big-ticket item
                        }

                        $item->forceFill([
                            'is_stock_tracked'       => true,
                            'shop_reorder_threshold' => $item->shop_reorder_threshold ?? 2,
                        ])->saveQuietly();

                        $svc->recordInitialStock($tenant, $item, $location, $qty);
                        $stocked++;
                        if ($qty <= 2) { $low++; }
                    }
                });

            $this->info("demo stock: {$stocked} items on the shelf at {$location->name} ({$low} at or under their reorder point)");
        } catch (\Throwable $e) {
            \App\Support\JobFailureReporter::report(self::class, 'demo:reset restored the demo but could not stock its shelves', $e, [], $tenantId);
            $this->warn('demo stock: failed, shelves may be empty - ' . $e->getMessage());
        }
    }

    /**
     * status follows the calendar, not the source data.
     *
     * The shift moves dates but not meaning: an appointment that was finished
     * in the source can land three days from now and still say "completed".
     * This walks the demo's appointments and makes each one make sense where
     * it now sits. Past days are left exactly alone — that history is what
     * makes the sales and reports screens worth looking at.
     */
    private function realignAppointments(string $tenantId): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('tenant_appointments')) return;

        $today   = \Carbon\CarbonImmutable::now(config('app.timezone'))->toDateString();
        $future  = 0; $todayN = 0;

        foreach (DB::table('tenant_appointments')->where('tenant_id', $tenantId)
            ->where('appointment_date', '>=', $today)
            ->get(['id', 'appointment_date', 'status']) as $a) {

            if (in_array($a->status, ['cancelled', 'refunded'], true)) {
                continue; // a cancellation reads fine on any date
            }

            // deterministic per row: the same reset yields the same board
            $bucket = hexdec(substr(md5((string) $a->id), 0, 2)) % 3;
            $upd    = ['completed_at' => null];

            if ((string) $a->appointment_date === $today) {
                $upd['status'] = [0 => 'in_progress', 1 => 'confirmed', 2 => 'completed'][$bucket];
                if ($upd['status'] === 'completed') {
                    $upd['completed_at'] = \Carbon\CarbonImmutable::now(config('app.timezone'))->subHours(2);
                } else {
                    $upd['payment_status'] = 'unpaid';
                }
                $todayN++;
            } else {
                // still to come: open, and not yet paid for
                $upd['status']         = $bucket === 2 ? 'pending' : 'confirmed';
                $upd['payment_status'] = 'unpaid';
                $future++;
            }

            DB::table('tenant_appointments')->where('id', $a->id)->update($upd);
        }

        $this->line("  appointments realigned: {$todayN} today, {$future} upcoming");
    }

    /** @var array<string, array<string,true>> table => column set */
    private array $columnsOf = [];
    /** @var array<string, true> "table.column" already reported */
    private array $driftReported = [];

    /** pre-flight refusals have no exception, so build one for the reporter. */
    private function reportRefusal(string $why, string $slug, ?string $tenantId = null): void // not alert(): that name is Command::alert()
    {
        \App\Support\JobFailureReporter::report(self::class, "demo:reset refused — the '{$slug}' demo will not restore: {$why}", new \RuntimeException($why), ['slug' => $slug], $tenantId);
    }

    /**
     * the frozen template can carry columns a later
     * migration dropped; keep only what the live table has, and say so once.
     */
    private function flush(string $table, array $rows): void
    {
        if (! $rows) return;
        $this->columnsOf[$table] ??= array_fill_keys(\Illuminate\Support\Facades\Schema::getColumnListing($table), true);
        $keep = $this->columnsOf[$table];
        foreach ($rows as &$row) {
            foreach (array_keys($row) as $col) {
                if (! isset($keep[$col])) {
                    if (! isset($this->driftReported["$table.$col"])) {
                        $this->driftReported["$table.$col"] = true;
                        $this->warn("  {$table}.{$col} is in the template but not the table — dropped (rebuild the template to clear this)");
                    }
                    unset($row[$col]);
                }
            }
        }
        unset($row);
        DB::table($table)->insert($rows);
    }

    /**
     * Whole weeks between the anchor week and this week, so weekday-keyed data
     * (availability, capacity rules, shifts) still lines up after the shift.
     */
    private function shiftDays(array $manifest, string $slug): int
    {
        $anchor = DemoSetting::get("anchor_week:{$slug}") ?: ($manifest['busiest_week'] ?? null);
        if (! $anchor) return 0;
        $anchorMonday = CarbonImmutable::parse($anchor)->startOfWeek();
        $thisMonday   = CarbonImmutable::now(config('app.timezone'))->startOfWeek();
        return (int) $anchorMonday->diffInDays($thisMonday, false);
    }

    private array $dateCols = [];

    private function shiftRow(string $table, array $row, int $days): array
    {
        if ($days === 0) return $row;
        // the tenant's own row keeps its real dates: shifting
        // it put the demo's "Joined" date in the future and sorted it first.
        if ($table === 'tenants') return $row;
        if (! isset($this->dateCols[$table])) {
            $cols = DB::select(
                "SELECT COLUMN_NAME c FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
                   AND DATA_TYPE IN ('date','datetime','timestamp')", [DB::getDatabaseName(), $table]);
            $this->dateCols[$table] = array_map(fn ($r) => $r->c, $cols);
        }
        foreach ($this->dateCols[$table] as $col) {
            $v = $row[$col] ?? null;
            if ($v === null || $v === '' || str_starts_with((string) $v, '0000')) continue;
            try {
                $row[$col] = CarbonImmutable::parse($v)->addDays($days)->format(
                    strlen((string) $v) <= 10 ? 'Y-m-d' : 'Y-m-d H:i:s');
            } catch (\Throwable) {
                // unparseable: leave it exactly as frozen
            }
        }
        // bookings and schedules may
        // land ahead, but nothing can have already happened in the future: any
        // "…_at" stamp that isn't a plan for later is pulled back to now.
        $now = CarbonImmutable::now()->format('Y-m-d H:i:s');
        foreach ($row as $col => $val) {
            if (! is_string($col) || ! str_ends_with($col, '_at') || ! is_string($val) || strlen($val) <= 10 || $val <= $now) {
                continue;
            }
            if (preg_match('/(start|end|scheduled|expire|due|promised|window|next|until|remind|arriv|deliver_by|valid|publish|open|close|available|book)/', $col)) {
                continue; // a plan for later — leave it ahead
            }
            $row[$col] = $now;
        }
        return $row;
    }
}
