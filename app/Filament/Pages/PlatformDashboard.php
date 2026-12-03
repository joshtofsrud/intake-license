<?php

namespace App\Filament\Pages;

use App\Models\Activation;
use App\Models\DebugLog;
use App\Models\License;
use App\Models\SystemHealth;
use App\Models\Tenant;
use App\Models\Tenant\TenantDomain;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * PlatformDashboard
 *
 * Tile-free master admin home. All data assembled here in one pass so
 * the view stays a near-pure template. Reads only — no writes.
 *
 * Replaces Filament's default Pages\Dashboard at /admin.
 */
class PlatformDashboard extends Page
{
    use \App\Support\UsesAdminNav;
    use \App\Support\GatedByAdminArea;
    protected static string $adminArea = 'dashboard';

    protected static ?string $title           = 'Dashboard';
    protected static ?string $slug            = '/';
    protected static ?string $navigationIcon  = 'heroicon-o-home';
    protected static ?string $navigationLabel = 'Dashboard';
    protected static ?int    $navigationSort  = -100;

    protected static string $view = 'filament.pages.platform-dashboard';

    // dashboard switch for 5xx alert emails.
    public bool $alert500Enabled = false;
    public ?string $alert500Email = null;

    public function mount(): void
    {
        $ps = \App\Models\PlatformSettings::current();
        $this->alert500Enabled = (bool) ($ps->alert_500_enabled ?? false);
        $this->alert500Email   = $ps->alert_500_email ?? null;
    }

    public function saveAlert500(): void
    {
        $this->validate(['alert500Email' => ['nullable', 'email']]);
        $ps = \App\Models\PlatformSettings::current();
        $ps->alert_500_enabled = $this->alert500Enabled;
        $ps->alert_500_email   = $this->alert500Email ?: null;
        $ps->save();
        \App\Models\PlatformSettings::forget();
        \Filament\Notifications\Notification::make()
            ->title($this->alert500Enabled && $this->alert500Email
                ? '500 alerts on — sending to ' . $this->alert500Email
                : '500 alerts off')
            ->success()->send();
    }

    /** MARKER-LOAD-PANEL: what the Load panel shows; polled while it is open. */
    #[\Livewire\Attributes\Renderless]
    public function loadSnapshot(): array
    {
        return app(\App\Services\Admin\ServerLoadService::class)->snapshot();
    }

    /** The views the dashboard can open on: the four headline charts, or Load. */
    public const OPEN_ON = ['signups' => 'Signups', 'tenants' => 'Total tenants', 'mrr' => 'Est. MRR', 'failed' => 'Failed jobs', 'load' => 'Server load'];

    #[\Livewire\Attributes\Renderless]
    public function setOpenOn(string $view): void
    {
        if (! array_key_exists($view, self::OPEN_ON)) return;
        $u = auth()->user();
        if (! $u || ! \Illuminate\Support\Facades\Schema::hasColumn('users', 'admin_prefs')) return;
        $prefs = (array) ($u->admin_prefs ?? []);
        $prefs['dashboard_open_on'] = $view;
        $u->forceFill(['admin_prefs' => $prefs])->save();
    }

    private function openOn(): string
    {
        $v = (string) (((array) (auth()->user()?->admin_prefs ?? []))['dashboard_open_on'] ?? 'signups');
        return array_key_exists($v, self::OPEN_ON) ? $v : 'signups';
    }

    public function getViewData(): array
    {
        return [
            'openOn'     => $this->openOn(),
            'openOnOpts' => self::OPEN_ON,
            'hero'       => $this->buildHero(),
            'health'     => $this->buildHealth(),
            'saas'       => $this->buildSaas(),
            'funnel'     => $this->buildFunnel(),
            'wp'         => $this->buildWp(),
            'domains'    => $this->buildDomains(),
            'activity'   => $this->buildActivity(),
            'series'     => $this->buildSeries(),
            'recentAlerts' => $this->buildRecentAlerts(),
            'issues'     => $this->buildIssues(),
            'generatedAt'=> now(),
        ];
    }

    // ─────────────────────────────────────────────────────────
    // headline series + cross-tenant activity
    // ─────────────────────────────────────────────────────────

    /**
     * One 30-day daily series per headline metric, plus a headline value and
     * a delta line, so the metric column can chart any of them.
     */
    protected function buildSeries(): array
    {
        $days  = 30;
        $start = now()->subDays($days - 1)->startOfDay();
        $end   = now()->endOfDay();
        $labels = [];
        for ($cur = $start->copy(); $cur <= $end; $cur->addDay()) {
            $labels[] = $cur->toDateString();
        }

        // Signups per day, and the prior window for the delta.
        $signups    = $this->dailySignups($start, $end);
        $priorSign  = array_sum($this->dailySignups(now()->subDays(2 * $days - 1)->startOfDay(), now()->subDays($days)->endOfDay()));
        $signTotal  = array_sum($signups);

        // Total tenants as of each day = total now minus signups after that day.
        $totalNow = Tenant::count();
        $tenants  = [];
        $after    = 0;
        for ($i = $days - 1; $i >= 0; $i--) {
            $tenants[$i] = $totalNow - $after;
            $after += $signups[$i];
        }
        ksort($tenants);
        $tenants = array_values($tenants);

        // Est. MRR (list) as of each day: active tenants that existed then.
        $plans  = \App\Support\PlanPricing::all() ?? [];
        // a demo shop is not revenue.
        $active = Tenant::where('subscription_status', 'active')
            ->where('is_demo', false)
            ->get(['created_at', 'plan_tier', 'licensed_locations']);
        $mrr = [];
        foreach ($labels as $d) {
            $dayEnd = \Carbon\Carbon::parse($d)->endOfDay();
            $cents  = 0;
            foreach ($active as $t) {
                if ($t->created_at && $t->created_at->lte($dayEnd)) {
                    $cents += (int) ($plans[$t->plan_tier] ?? 0) * max(1, (int) ($t->licensed_locations ?: 1));
                }
            }
            $mrr[] = (int) round($cents / 100);
        }
        $mrrNow   = end($mrr) ?: 0;
        $mrrStart = $mrr[0] ?? 0;

        // Failed jobs per day, if the table exists.
        $failed = array_fill(0, $days, 0);
        $failedTotal = null;
        if (Schema::hasTable('failed_jobs')) {
            $rows = DB::table('failed_jobs')->where('failed_at', '>=', $start)
                ->selectRaw('DATE(failed_at) as d, COUNT(*) as c')->groupBy('d')->pluck('c', 'd');
            foreach ($labels as $i => $d) { $failed[$i] = (int) ($rows[$d] ?? 0); }
            $failedTotal = (int) DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
        }

        $signDelta = $signTotal - $priorSign;
        return [
            'labels' => $labels,
            'metrics' => [
                'signups' => ['k' => 'Signups · 30 days', 'v' => (string) $signTotal,
                    'd' => ($signDelta >= 0 ? '+' : '') . $signDelta . ' vs prior 30', 'tone' => $signDelta > 0 ? 'up' : ($signDelta < 0 ? 'down' : ''),
                    'series' => $signups, 'mode' => 'cumulative', 'legend' => 'Cumulative signups over the last 30 days.'],
                'tenants' => ['k' => 'Total tenants', 'v' => (string) $totalNow,
                    'd' => $signTotal . ' new in 30 days', 'tone' => '',
                    'series' => $tenants, 'mode' => 'level', 'legend' => 'Total tenants on each day.'],
                'mrr' => ['k' => 'Est. MRR', 'v' => '$' . number_format($mrrNow),
                    'd' => ($mrrNow - $mrrStart >= 0 ? '+' : '-') . '$' . number_format(abs($mrrNow - $mrrStart)) . ' in 30 days', 'tone' => $mrrNow > $mrrStart ? 'up' : ($mrrNow < $mrrStart ? 'down' : ''),
                    'series' => $mrr, 'mode' => 'level', 'legend' => 'List-price MRR of active tenants existing on each day. Discounts and gifts are not netted here — the SaaS card is.'],
                'failed' => ['k' => 'Failed jobs · 24h', 'v' => $failedTotal === null ? 'n/a' : (string) $failedTotal,
                    'd' => $failedTotal === null ? 'no failed_jobs table' : ($failedTotal === 0 ? 'queue clear' : 'see health'), 'tone' => ($failedTotal ?? 0) > 0 ? 'down' : '',
                    'series' => $failed, 'mode' => 'level', 'legend' => 'Failed jobs per day over the last 30 days.'],
            ],
        ];
    }

    /**
     * unresolved errors grouped by fingerprint: one line
     * per distinct failure, not one per occurrence. Top five, newest first.
     */
    protected function buildIssues(): array
    {
        $rows = DebugLog::query()
            ->issues()->where('is_resolved', false)
            ->whereNotNull('fingerprint')
            ->where('created_at', '>=', now()->subDays(7))
            ->selectRaw('fingerprint, COUNT(*) as n, MAX(created_at) as last_at, MIN(created_at) as first_at, MAX(id) as last_id')
            ->groupBy('fingerprint')
            ->orderByDesc('last_at')->limit(5)->get();

        if ($rows->isEmpty()) return [];

        $latest = DebugLog::whereIn('id', $rows->pluck('last_id'))->with('tenant:id,subdomain')->get()->keyBy('id');

        return $rows->map(function ($g) use ($latest) {
            $l = $latest[$g->last_id] ?? null;
            $ctx = (array) ($l->context ?? []);
            return [
                'title'   => $l ? ($ctx['summary'] ?? $l->message) : 'Error',
                'detail'  => $l ? \Illuminate\Support\Str::limit($ctx['error'] ?? '', 120) : '',
                'job'     => $l && $l->job_class ? class_basename($l->job_class) : ($l->channel ?? 'error'),
                'tenant'  => $l?->tenant?->subdomain,
                'n'       => (int) $g->n,
                'last'    => \Carbon\Carbon::parse($g->last_at)->diffForHumans(null, true),
                'ref'     => $ctx['ref_id'] ?? null,
                'href'    => '/admin/debug-logs/' . $g->last_id,
            ];
        })->all();
    }

    /** Newest staff alerts across every tenant — real platform activity. */
    protected function buildRecentAlerts(): array
    {
        if (! Schema::hasTable('tenant_staff_alerts')) return [];
        // tenant_staff_alerts holds one row per staff recipient, so a single
        // booking at a 7-person shop is 7 rows. Collapse them back to one event,
        // bucketed by minute since the per-recipient loop can cross a second.
        return DB::table('tenant_staff_alerts as a')
            ->leftJoin('tenants as t', 't.id', '=', 'a.tenant_id')
            ->groupBy('a.tenant_id', 'a.event', 'a.title', 'a.body', 't.subdomain', 't.name')
            ->groupByRaw("DATE_FORMAT(a.created_at, '%Y-%m-%d %H:%i')")
            ->orderByDesc('created_at')
            ->limit(8)
            ->selectRaw('a.title, a.body, a.event, MAX(a.is_critical) as is_critical, MAX(a.created_at) as created_at, t.subdomain, t.name as tenant_name')
            ->get()
            ->map(fn ($r) => [
                'who'  => $r->subdomain ?: ($r->tenant_name ?: '—'),
                'what' => trim($r->title . ($r->body ? ' · ' . \Illuminate\Support\Str::limit($r->body, 70) : '')),
                'tone' => $r->is_critical ? 'bad' : (str_starts_with((string) $r->event, 'payment.failed') ? 'bad' : ''),
                'time' => \Carbon\Carbon::parse($r->created_at)->diffForHumans(null, true),
            ])->all();
    }

    // ─────────────────────────────────────────────────────────
    // HERO
    // ─────────────────────────────────────────────────────────

    // hero shows real numbers with units, sourced from ServerHealthService.
    protected function buildHero(): array
    {
        $snap = app(\App\Services\Admin\ServerHealthService::class)->snapshot();

        // Tile definitions. Each maps to a status (ok/warn/bad/idle), a
        // formatted big value, a one-line meta, and a fill 0..100 for
        // the tiny progress bar at the bottom. unavailable -> idle/n/a.
        $tiles = [];

        // CPU
        $c = $snap['cpu'] ?? ['available' => false];
        $tiles['cpu'] = $c['available']
            ? ['label'=>'CPU load', 'value'=>$c['load_1m'].' / '.$c['cores'].' cores',
               'meta'=>'5m '.$c['load_5m'].' · 15m '.$c['load_15m'],
               'pct'=>$c['load_pct'], 'state'=>$this->mapStatus($c['status'])]
            : ['label'=>'CPU load','value'=>'n/a','meta'=>'unreadable','pct'=>0,'state'=>'idle'];

        // Memory
        $m = $snap['memory'] ?? ['available' => false];
        $tiles['memory'] = $m['available']
            ? ['label'=>'Memory', 'value'=>$m['used_gb'].' of '.$m['total_gb'].' GB',
               'meta'=>$m['pct'].'% used',
               'pct'=>$m['pct'], 'state'=>$this->mapStatus($m['status'])]
            : ['label'=>'Memory','value'=>'n/a','meta'=>'unreadable','pct'=>0,'state'=>'idle'];

        // Disk
        $d = $snap['disk'] ?? ['available' => false];
        $tiles['disk'] = $d['available']
            ? ['label'=>'Disk', 'value'=>$d['used_gb'].' of '.$d['total_gb'].' GB',
               'meta'=>$d['pct'].'% used',
               'pct'=>$d['pct'], 'state'=>$this->mapStatus($d['status'])]
            : ['label'=>'Disk','value'=>'n/a','meta'=>'unreadable','pct'=>0,'state'=>'idle'];

        // PHP-FPM
        $f = $snap['php_fpm'] ?? ['available' => false];
        $tiles['fpm'] = $f['available']
            ? ['label'=>'PHP-FPM', 'value'=>$f['workers'].' of '.$f['max'].' workers',
               'meta'=>'running, incl. idle spares',
               'pct'=>$f['pct'], 'state'=>$this->mapStatus($f['status'])]
            : ['label'=>'PHP-FPM','value'=>'n/a','meta'=>'unreadable','pct'=>0,'state'=>'idle'];

        // Database
        $b = $snap['db'] ?? ['available' => false];
        $tiles['db'] = $b['available']
            ? ['label'=>'Database', 'value'=>$b['connections'].' conn · '.$b['query_ms'].'ms',
               'meta'=>'cap '.$b['max'],
               'pct'=>$b['pct'], 'state'=>$this->mapStatus($b['status'])]
            : ['label'=>'Database','value'=>'n/a','meta'=>'unreadable','pct'=>0,'state'=>'idle'];

        // Queue
        $pending = 0; $qOk = true;
        try { $pending = (int) \Illuminate\Support\Facades\Redis::llen('queues:default'); }
        catch (\Throwable $e) { $qOk = false; }
        $tiles['queue'] = $qOk
            ? ['label'=>'Queue', 'value'=>$pending.' pending',
               'meta'=>$pending === 0 ? 'idle' : ($pending > 50 ? 'backed up' : 'working'),
               'pct'=>min(100, $pending * 2),
               'state'=>$pending > 50 ? 'bad' : ($pending > 5 ? 'warn' : 'ok')]
            : ['label'=>'Queue','value'=>'n/a','meta'=>'redis unreachable','pct'=>0,'state'=>'bad'];

        // Backup — written by `artisan backup:record`,
        // which /usr/local/bin/intake-backup.sh calls at the end of every run.
        $bk = \App\Support\BackupStatus::read();
        if ($bk['state'] === 'none') {
            $tiles['backup'] = ['label'=>'Backup', 'value'=>'no report',
                'meta'=>'intake-backup.sh has not reported yet', 'pct'=>0, 'state'=>'warn'];
        } elseif ($bk['failed_at']) {
            $tiles['backup'] = ['label'=>'Backup', 'value'=>'failed',
                'meta'=>$bk['failed_at']->diffForHumans(null, true) . ' ago · ' . \Illuminate\Support\Str::limit($bk['reason'], 60),
                'pct'=>100, 'state'=>'bad'];
        } else {
            $tiles['backup'] = [
                'label'=>'Backup',
                'value'=>$bk['at']->diffForHumans(null, true) . ' ago',
                'meta'=>$bk['mb'] !== null ? $bk['mb'] . ' MB' : 'size unknown',
                'pct'=> min(100, ($bk['age_hours'] / 36) * 100),
                'state'=>$bk['state'],
            ];
        }

        // Roll up into single status
        $states = array_column($tiles, 'state');
        $bads  = array_keys(array_filter($tiles, fn ($t) => $t['state'] === 'bad'));
        $warns = array_keys(array_filter($tiles, fn ($t) => $t['state'] === 'warn'));
        if (! empty($bads)) {
            $state = 'bad';
            $headline = $this->headlineWith($tiles, $bads, 'critical');
        } elseif (! empty($warns)) {
            $state = 'warn';
            $headline = $this->headlineWith($tiles, $warns, 'attention');
        } else {
            $state = 'ok';
            $headline = 'All systems normal';
        }

        return [
            'state'    => $state,
            'headline' => $headline,
            'uptime'   => $snap['uptime'] ?? null,
            'tiles'    => $tiles,
        ];
    }

    /** Map ServerHealthService status names to our token. */
    protected function mapStatus(?string $s): string
    {
        return match ($s) {
            'ok'   => 'ok',
            'warn' => 'warn',
            'err'  => 'bad',
            default => 'idle',
        };
    }

    /** Build a plain-English headline naming the affected subsystems. */
    protected function headlineWith(array $tiles, array $keys, string $verb): string
    {
        $names = array_map(fn ($k) => $tiles[$k]['label'], $keys);
        if (count($names) === 1) {
            $first = reset($keys);
            $t = $tiles[$first];
            return "{$t['label']} needs {$verb} — {$t['value']}";
        }
        $last = array_pop($names);
        return ucfirst($verb) . ': ' . implode(', ', $names) . ' and ' . $last;
    }

    // pulse helpers replaced; mapStatus + headlineWith live in buildHero block above.

    // ─────────────────────────────────────────────────────────
    // HEALTH ROWS
    // ─────────────────────────────────────────────────────────

    protected function buildHealth(): array
    {
        $rows = [];

        // Unresolved errors
        // exactly what Debug Logs can resolve.
        $unresolved = DebugLog::issues()->where('is_resolved', false)->count();
        $last7 = DebugLog::issues()->where('created_at', '>=', now()->subDays(7))->count();
        $recent = DebugLog::issues()->orderByDesc('created_at')->first();
        $rows[] = [
            'name'  => 'Unresolved errors',
            'meta'  => "{$unresolved} unresolved · {$last7} over last 7d" . ($recent ? ' · most recent ' . $recent->created_at->diffForHumans() : ''),
            'value' => "<b>{$unresolved}</b> open",
            'state' => $unresolved > 10 ? 'bad' : ($unresolved > 0 ? 'warn' : 'ok'),
            'href'  => '/admin/debug-logs?activeTab=errors',
        ];

        // Slow requests
        $slow = DebugLog::where('channel', 'perf')->where('created_at', '>=', now()->subDay())->count();
        $rows[] = [
            'name'  => 'Slow requests',
            'meta'  => 'over 1500ms · trailing 24h',
            'value' => "<b>{$slow}</b> in 24h",
            'state' => $slow > 10 ? 'warn' : 'ok',
            'href'  => '/admin/debug-logs?activeTab=perf',
        ];

        // Failed jobs (table may not exist)
        $failed = null;
        try {
            if (Schema::hasTable('failed_jobs')) {
                $failed = (int) DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
            }
        } catch (Throwable $e) { /* leave $failed null */ }
        $rows[] = $failed === null
            ? ['name' => 'Failed jobs', 'meta' => 'failed_jobs table not yet created', 'value' => 'n/a', 'state' => 'idle', 'href' => null]
            : ['name' => 'Failed jobs', 'meta' => 'trailing 24h', 'value' => "<b>{$failed}</b> in 24h", 'state' => $failed > 0 ? 'bad' : 'ok', 'href' => null];

        // jobs that caught their own failure and reported
        // it. These never reach failed_jobs; before this row they reached
        // nothing at all.
        $caught = (int) DebugLog::where('event', 'job.failed')->where('created_at', '>=', now()->subDay())->count();
        $rows[] = ['name' => 'Background jobs', 'meta' => 'caught failures, trailing 24h',
                   'value' => "<b>{$caught}</b> reported", 'state' => $caught > 0 ? 'bad' : 'ok',
                   'href' => '/admin/debug-logs?activeTab=errors'];

        // MARKER-VELOCITY-SWEEP: the distributor stock sweep. Amber
        // when the last run skipped or failed a distributor, red when it
        // has missed two runs of its most frequent distributor.
        try {
            if (Schema::hasTable('distributor_velocity_runs')) {
                $run = DB::table('distributor_velocity_runs')->whereNotNull('finished_at')->orderByDesc('finished_at')->first();
                $open = DB::table('distributor_velocity_runs')->whereNull('finished_at')->where('started_at', '>=', now()->subHours(4))->exists();
                if (! $run) {
                    $rows[] = ['name' => 'Distributor sweeps', 'meta' => $open ? 'first sweep running now' : 'no sweep has run yet · every 4 hours',
                               'value' => $open ? 'running' : 'not run', 'state' => 'idle', 'href' => '/admin/distributor-velocity'];
                } else {
                    $res   = json_decode((string) $run->results, true) ?: [];
                    $read  = array_sum(array_column($res, 'read'));
                    // two missed runs of the most frequent distributor (MARKER-VELOCITY-FETCH)
                    $minH = collect(\App\Support\VelocityFetch::all(\App\Support\VelocityFetch::codes()))->filter()->min() ?: 24;
                    $stale = \Carbon\Carbon::parse($run->finished_at)->lt(now()->subHours($minH * 2 + 1));
                    $rows[] = [
                        'name'  => 'Distributor sweeps',
                        'meta'  => 'last finished ' . \Carbon\Carbon::parse($run->finished_at)->diffForHumans()
                            . ' · ' . implode(' · ', array_map(fn ($x) => $x['code'] . ' ' . number_format($x['read'] ?? 0), $res))
                            . ($run->problems ? ' · ' . $run->problems . ' with a problem' : '') . ($open ? ' · one running now' : ''),
                        'value' => ($stale ? '<b>Stopped</b>' : '<b>' . number_format($read) . '</b> read') . ' · ' . e(\Carbon\Carbon::parse($run->finished_at)->diffForHumans(null, true, true)) . ' ago',
                        'state' => $stale ? 'bad' : ($run->problems ? 'warn' : 'ok'),
                        'href'  => '/admin/distributor-velocity',
                    ];
                }
            }
        } catch (Throwable $e) {}

        // Queue backlog. MARKER-QUEUE-WATCHDOG: a count alone said "OK" for
        // 36 hours while both workers were dead, so the row now also says
        // whether a worker has actually run anything lately.
        $pending = 0;
        try { $pending = (int) Redis::llen('queues:default'); }
        catch (Throwable $e) {}
        $wd = ['state' => 'unknown', 'heartbeat' => null];
        try { $wd = \App\Support\QueueWatchdog::status(); } catch (Throwable $e) {}
        $last = $wd['heartbeat'] ? 'last job ran ' . $wd['heartbeat']->diffForHumans() : 'no job run yet';
        $rows[] = [
            'name'  => 'Queue',
            'meta'  => $wd['state'] === 'down'
                ? 'workers not running · ' . $last
                : ($wd['state'] === 'unknown' ? 'watchdog not run yet · Redis queues:default' : 'workers running · ' . $last),
            'value' => $wd['state'] === 'down' ? '<b>Stopped</b> · ' . $pending . ' waiting' : "<b>{$pending}</b> pending",
            'state' => $wd['state'] === 'down' ? 'bad' : ($pending > 50 ? 'bad' : ($pending > 5 ? 'warn' : 'ok')),
            'href'  => null,
        ];

        // Stripe webhooks
        $stuck = 0;
        try {
            $stuck = (int) DB::table('stripe_webhook_events')
                ->whereNull('processed_at')
                ->where('received_at', '<', now()->subMinutes(5))->count();
        } catch (Throwable $e) {}
        $lastWebhook = null;
        try {
            $lastWebhook = DB::table('stripe_webhook_events')->orderByDesc('received_at')->value('received_at');
        } catch (Throwable $e) {}
        $rows[] = [
            'name'  => 'Stripe webhooks',
            'meta'  => $stuck === 0
                ? ('all processed' . ($lastWebhook ? ' · last fired ' . \Carbon\Carbon::parse($lastWebhook)->diffForHumans() : ''))
                : "{$stuck} unprocessed > 5 min",
            'value' => "<b>{$stuck}</b> unprocessed",
            'state' => $stuck > 0 ? 'bad' : 'ok',
            'href'  => null,
        ];

        // Failed logins
        $loginFails = DebugLog::where('channel', 'auth')
            ->where('event', 'auth.login_failed')
            ->where('created_at', '>=', now()->subDay())->count();
        $rows[] = [
            'name'  => 'Failed logins',
            'meta'  => 'trailing 24h · alert threshold > 20',
            'value' => "<b>{$loginFails}</b> in 24h",
            'state' => $loginFails > 20 ? 'warn' : 'ok',
            'href'  => null,
        ];

        // Outbound mail (idle until live)
        $mailSent = DebugLog::where('channel', 'mail')->where('event', 'mail.sent')
            ->where('created_at', '>=', now()->subDay())->count();
        $rows[] = [
            'name'  => 'Outbound mail',
            'meta'  => $mailSent > 0 ? "{$mailSent} sent in last 24h" : 'surface activates when tenant mail goes live',
            'value' => $mailSent > 0 ? "<b>{$mailSent}</b> sent" : 'not yet wired',
            'state' => $mailSent > 0 ? 'ok' : 'idle',
            'href'  => null,
        ];

        // Backups
        $bk = \App\Support\BackupStatus::read();
        if ($bk['state'] === 'none') {
            $rows[] = ['name' => 'Last backup', 'meta' => 'intake-backup.sh has not reported yet',
                       'value' => 'no report', 'state' => 'warn', 'href' => null];
        } elseif ($bk['failed_at']) {
            $rows[] = ['name' => 'Last backup', 'meta' => e($bk['reason']),
                       'value' => '<b>failed</b> ' . e($bk['failed_at']->diffForHumans()),
                       'state' => 'bad', 'href' => '/admin/debug-logs?activeTab=errors'];
        } else {
            $rows[] = [
                'name'  => 'Last backup',
                'meta'  => ($bk['mb'] !== null ? $bk['mb'] . ' MB' : '?') . ' · ' . ($bk['duration'] ?? '?') . 's · 30-day retention',
                'value' => '<b>' . e($bk['at']->diffForHumans()) . '</b>',
                'state' => $bk['state'],
                'href'  => null,
            ];
        }

        // Custom domains rollup
        $active = TenantDomain::where('status', 'active')->count();
        $inSetup = TenantDomain::whereIn('status', ['pending_dns', 'verifying', 'issuing_cert'])->count();
        $errored = TenantDomain::where('status', 'error')->count();
        $rollupState = ($errored > 0) ? 'bad' : ($inSetup > 0 ? 'warn' : 'ok');
        $rows[] = [
            'name'  => 'Custom domains',
            'meta'  => "{$active} active · {$inSetup} in setup · {$errored} errored",
            'value' => $rollupState === 'ok' ? 'all healthy' : 'see panel below',
            'state' => $rollupState,
            'href'  => '/admin/tenant-domains',
        ];

        return $rows;
    }

    // ─────────────────────────────────────────────────────────
    // SAAS BUSINESS
    // ─────────────────────────────────────────────────────────

    protected function buildSaas(): array
    {
        $totalTenants = Tenant::count();
        $newThisWeek  = Tenant::where('is_demo', false)->where('created_at', '>=', now()->subDays(7))->count();
        $newLastWeek  = Tenant::where('is_demo', false)->whereBetween('created_at', [now()->subDays(14), now()->subDays(7)])->count();
        $weekDelta    = $newLastWeek > 0
            ? (int) round((($newThisWeek - $newLastWeek) / $newLastWeek) * 100)
            : ($newThisWeek > 0 ? 100 : 0);
        // precompute trend so the view doesn't need inline @elseif comparisons.
        $weekTrend       = $weekDelta > 0 ? 'up' : ($weekDelta < 0 ? 'down' : 'flat');
        $weekDeltaLabel  = $weekDelta > 0 ? "+{$weekDelta}%" : ($weekDelta < 0 ? "{$weekDelta}%" : 'flat');

        // what is actually being charged, not list price by
        // tier. Gifted shops carry subscription_status 'active', so the old sum
        // reported five free shops as $875 of revenue.
        $plans = \App\Support\PlanPricing::all() ?? [];
        $activeTenants = Tenant::where('subscription_status', 'active')
            ->get(['id', 'plan_tier', 'licensed_locations']);

        $discounts = class_exists(\App\Services\Billing\DiscountService::class)
            ? app(\App\Services\Billing\DiscountService::class)
            : null;

        $mrrCents  = 0;   // after discounts: money
        $listCents = 0;   // before discounts: potential
        $byTier    = [];
        $giftedCount = 0;
        $payingCount = 0;

        foreach ($activeTenants as $t) {
            $unit      = (int) ($plans[$t->plan_tier] ?? 0);
            $locations = max(1, (int) ($t->licensed_locations ?: 1));
            $list      = $unit * $locations;
            $listCents += $list;

            $net = $list;
            if ($discounts) {
                // Same path the shop's own statement uses, so the dashboard and
                // the statement cannot disagree about what a shop pays.
                $applied = $discounts->apply($t, \Carbon\CarbonImmutable::now(), $list, 0);
                $net = (int) ($applied['platform_cents'] ?? $list);
            }

            $mrrCents += $net;
            $net > 0 ? $payingCount++ : $giftedCount++;

            // per-tier rollup for the SaaS card.
            $tier = (string) ($t->plan_tier ?: 'other');
            $byTier[$tier] = $byTier[$tier] ?? ['tenants' => 0, 'cents' => 0];
            $byTier[$tier]['tenants']++;
            $byTier[$tier]['cents'] += $net;
        }

        $mrr        = $mrrCents / 100;
        $mrrList    = $listCents / 100;

        // Trials were all priced at Branded regardless of the plan being
        // trialled; use each tenant's own tier.
        $trialTenants = Tenant::where('subscription_status', '!=', 'active')
            ->where('trial_ends_at', '>', now())
            ->get(['plan_tier', 'licensed_locations']);

        $inTrial        = $trialTenants->count();
        $trialPotential = $trialTenants->sum(function ($t) use ($plans) {
            $unit = (int) ($plans[$t->plan_tier] ?? 0);
            return ($unit * max(1, (int) ($t->licensed_locations ?: 1))) / 100;
        });

        // Sparkline: tenants per week, 12 weeks
        $weekly = [];
        for ($i = 11; $i >= 0; $i--) {
            $start = now()->startOfWeek()->subWeeks($i);
            $end   = (clone $start)->addWeek();
            $weekly[] = Tenant::whereBetween('created_at', [$start, $end])->count();
        }

        // platform-wide last-minute extension line.
        $extSince    = now()->subDays(30);
        $extSent     = \App\Models\Tenant\TenantRentalExtensionOffer::where('sent_at', '>=', $extSince)->count();
        $extAccepted = \App\Models\Tenant\TenantRentalExtensionOffer::where('status', 'paid')->where('sent_at', '>=', $extSince)->count();
        $extRevenue  = (int) \App\Models\Tenant\TenantRentalExtensionOffer::where('status', 'paid')->where('sent_at', '>=', $extSince)->sum('total_cents');
        $extTenants  = \App\Models\Tenant\TenantRentalExtensionOffer::where('sent_at', '>=', $extSince)->distinct('tenant_id')->count('tenant_id');

        return [
            'totalTenants'      => $totalTenants,
            'newThisWeek'       => $newThisWeek,
            'weekDelta'         => $weekDelta,
            'weekTrend'         => $weekTrend,
            'weekDeltaLabel'    => $weekDeltaLabel,
            'mrr'               => $mrr,
            'mrrList'      => $mrrList,
            'payingCount'  => $payingCount,
            'giftedCount'  => $giftedCount,
            'paidCount'         => $payingCount,   // shops actually paying
            'inTrial'           => $inTrial,
            'trialPotential'    => $trialPotential,
            'weekly'            => $weekly,
            'extSent'           => $extSent,
            'extAccepted'       => $extAccepted,
            'extRevenue'        => $extRevenue,
            'extTenants'        => $extTenants,
            'byTier'            => $byTier,
        ];
    }

    // ─────────────────────────────────────────────────────────
    // FUNNEL
    // ─────────────────────────────────────────────────────────

    // Signed-up row becomes a chart; downstream stays as bars.
    protected function buildFunnel(): array
    {
        $window = now()->subDays(30);
        $signedUp     = Tenant::where('created_at', '>=', $window)->count();
        $onboarded    = Tenant::where('created_at', '>=', $window)
            ->where('onboarding_status', 'complete')->count();
        $firstBooking = Tenant::where('created_at', '>=', $window)
            ->whereHas('appointments')->count();
        $paid         = Tenant::where('created_at', '>=', $window)
            ->where('subscription_status', 'active')->count();

        $base = max($signedUp, 1);

        // Daily series for the chart: 30 days current + 30 days prior.
        $current = $this->dailySignups(now()->subDays(29)->startOfDay(), now()->endOfDay());
        $prior   = $this->dailySignups(now()->subDays(59)->startOfDay(), now()->subDays(30)->endOfDay());
        $priorTotal = array_sum($prior);
        $delta = $priorTotal > 0
            ? (int) round((($signedUp - $priorTotal) / $priorTotal) * 100)
            : ($signedUp > 0 ? 100 : 0);

        return [
            'signups' => [
                'current'    => $current,
                'prior'      => $prior,
                'total'      => $signedUp,
                'priorTotal' => $priorTotal,
                'delta'      => $delta,
            ],
            'stages' => [
                ['label' => 'Completed onboarding','count' => $onboarded,    'pct' => (int) round($onboarded / $base * 100)],
                ['label' => 'Took 1st booking',    'count' => $firstBooking, 'pct' => (int) round($firstBooking / $base * 100)],
                ['label' => 'Converted to paid',   'count' => $paid,         'pct' => (int) round($paid / $base * 100)],
            ],
        ];
    }

    /**
     * Return an array of integer signup counts, one per day, from $start to $end inclusive.
     */
    protected function dailySignups(\Carbon\Carbon $start, \Carbon\Carbon $end): array
    {
        $rows = Tenant::whereBetween('created_at', [$start, $end])
            ->selectRaw('DATE(created_at) as d, COUNT(*) as c')
            ->groupBy('d')
            ->pluck('c', 'd');
        $out = [];
        for ($cur = $start->copy(); $cur <= $end; $cur->addDay()) {
            $out[] = (int) ($rows[$cur->toDateString()] ?? 0);
        }
        return $out;
    }

    // ─────────────────────────────────────────────────────────
    // WP PLUGIN
    // ─────────────────────────────────────────────────────────

    protected function buildWp(): array
    {
        $total   = Activation::count();
        $active  = Activation::where('last_seen_at', '>=', now()->subDays(30))->count();
        $free    = Activation::whereNull('license_id')->count();
        $premium = Activation::whereNotNull('license_id')->count();
        $activeLicenses = class_exists(License::class)
            ? License::where('status', 'active')->count()
            : 0;
        $freePct    = $total > 0 ? round(($free / $total) * 100) : 0;
        $premiumPct = $total > 0 ? round(($premium / $total) * 100) : 0;
        return compact('total', 'active', 'free', 'premium', 'activeLicenses', 'freePct', 'premiumPct');
    }

    // ─────────────────────────────────────────────────────────
    // DOMAINS NEEDING ATTENTION + RECENT ACTIVITY
    // ─────────────────────────────────────────────────────────

    protected function buildDomains(): array
    {
        // Show every domain with status != 'active', plus those stuck.
        // When all are healthy, the view falls back to the empty state.
        $rows = TenantDomain::with('tenant:id,name')
            ->where(function ($q) {
                $q->where('status', '!=', 'active')
                  ->orWhereRaw('1=0'); // placeholder; cert-expiry filter will land here in patch 136
            })
            ->orderBy('updated_at')
            ->limit(10)
            ->get()
            ->map(function ($d) {
                $stateClass = match ($d->status) {
                    'active'                                  => 'ok',
                    'pending_dns', 'verifying', 'issuing_cert'=> 'warn',
                    'error'                                   => 'bad',
                    'suspended'                               => 'bad',
                    default                                   => 'warn',
                };
                $label = match ($d->status) {
                    'pending_dns'  => 'Waiting on DNS',
                    'verifying'    => 'Verifying ownership',
                    'issuing_cert' => 'Issuing cert',
                    'active'       => 'Active',
                    'error'        => 'Error',
                    'suspended'    => 'Suspended',
                    default        => $d->status,
                };
                return [
                    'id'       => $d->id,
                    'hostname' => $d->hostname,
                    'tenant'   => $d->tenant?->name,
                    'state'    => $stateClass,
                    'label'    => $label,
                    'age'      => 'added ' . $d->created_at->diffForHumans(null, true) . ' ago',
                    'href'     => "/admin/tenant-domains/{$d->id}/edit",
                ];
            })
            ->all();

        return $rows;
    }

    protected function buildActivity(): array
    {
        // Pull the last 12 rows from the channels we care about.
        return DebugLog::whereIn('channel', ['audit', 'webhook', 'system', 'auth'])
            ->orderByDesc('created_at')
            ->limit(12)
            ->get()
            ->map(function ($l) {
                $tone = match (true) {
                    $l->severity === 'error'   => 'bad',
                    $l->severity === 'warning' => 'warn',
                    str_starts_with($l->event ?? '', 'tenant.onboard') => 'ok',
                    default                                => 'info',
                };
                return [
                    'tone' => $tone,
                    'text' => $l->message,
                    'time' => $l->created_at->diffForHumans(null, true),
                ];
            })
            ->all();
    }
}
