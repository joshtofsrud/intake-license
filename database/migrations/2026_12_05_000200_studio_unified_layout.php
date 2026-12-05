<?php

use App\Support\Dashboard\DashboardTemplates;
use App\Support\Dashboard\Layout;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * MARKER-UNIFIED-ADMIN: the Studio template in the unified admin look, and two
 * new built-in blocks (Special orders, Pinned reports).
 *
 * If Studio is still laid out as it shipped, it is re-arranged as a new
 * version: the numbers across the top, Needs you under them, then the queue
 * beside the calendar, special orders and pinned reports. If master admin has
 * changed Studio, their layout is kept and the two blocks are added under the
 * calendar (or as a last row when there is no calendar). An unpublished draft
 * is left alone. Skipped if Studio already has the Special orders block.
 */
return new class extends Migration
{
    private const NOTE = 'Unified admin look: numbers across the top, Needs you as a list, special orders and pinned reports beside the queue.';

    public function up(): void
    {
        DashboardTemplates::seedBuiltIns();

        $t = DB::table('dashboard_templates')->where('key', 'studio')->first();
        if (! $t || ! $t->live_version_id) {
            return;
        }
        $live = json_decode((string) DB::table('dashboard_template_versions')->where('id', $t->live_version_id)->value('layout'), true) ?: [];
        if (in_array('studio_special_orders', Layout::blockKeys($live), true)) {
            return;
        }

        $shape = fn (array $rows) => array_map(fn ($r) => [
            $r['split'] ?? [12],
            array_map(fn ($col) => array_map(fn ($p) => $p['b'] ?? null, $col), $r['cols'] ?? []),
        ], $rows);
        $shipped = [
            [[12], [['studio_needs']]],
            [[8, 4], [['studio_tiles', 'studio_queue'], ['studio_rail']]],
        ];

        if ($shape($live) === $shipped) {
            $next = [
                ['split' => [12], 'cols' => [[['b' => 'studio_tiles']]]],
                ['split' => [12], 'cols' => [[['b' => 'studio_needs']]]],
                ['split' => [8, 4], 'cols' => [[['b' => 'studio_queue']], [['b' => 'studio_rail'], ['b' => 'studio_special_orders'], ['b' => 'pinned_reports']]]],
            ];
        } else {
            $next = $live;
            $placed = false;
            foreach ($next as $ri => $row) {
                foreach ($row['cols'] ?? [] as $ci => $col) {
                    foreach ($col as $pi => $p) {
                        if (($p['b'] ?? null) === 'studio_rail' && ! $placed) {
                            array_splice($next[$ri]['cols'][$ci], $pi + 1, 0, [['b' => 'studio_special_orders'], ['b' => 'pinned_reports']]);
                            $placed = true;
                        }
                    }
                }
            }
            if (! $placed) {
                $next[] = ['split' => [12], 'cols' => [[['b' => 'studio_special_orders'], ['b' => 'pinned_reports']]]];
            }
        }

        $now = now();
        $n = (int) DB::table('dashboard_template_versions')->where('dashboard_template_id', $t->id)->max('version') + 1;
        $vid = DB::table('dashboard_template_versions')->insertGetId([
            'dashboard_template_id' => $t->id, 'version' => $n, 'layout' => json_encode($next),
            'note' => self::NOTE,
            'published_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('dashboard_templates')->where('id', $t->id)->update(['live_version_id' => $vid, 'updated_at' => $now]);
        DashboardTemplates::flush();
    }

    public function down(): void
    {
        $t = DB::table('dashboard_templates')->where('key', 'studio')->first();
        if ($t) {
            $v = DB::table('dashboard_template_versions')->where('dashboard_template_id', $t->id)
                ->where('note', self::NOTE)->orderByDesc('version')->first();
            if ($v && (int) $t->live_version_id === (int) $v->id) {
                $prev = DB::table('dashboard_template_versions')->where('dashboard_template_id', $t->id)
                    ->where('version', '<', $v->version)->orderByDesc('version')->value('id');
                DB::table('dashboard_templates')->where('id', $t->id)->update(['live_version_id' => $prev]);
                DB::table('dashboard_template_versions')->where('id', $v->id)->delete();
            }
        }
        DB::table('dashboard_blocks')->whereIn('key', ['studio_special_orders', 'pinned_reports'])->delete();
        DashboardTemplates::flush();
    }
};
