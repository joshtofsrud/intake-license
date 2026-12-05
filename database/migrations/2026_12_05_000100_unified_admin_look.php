<?php

use App\Support\AdminLook;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MARKER-UNIFIED-ADMIN: move the admin colours to the one Intake look.
 *
 * theme_settings rows win over the CSS file, and the table was seeded with
 * the old Dark Premium values, so without this the new stylesheet would be
 * overridden by the old colours on every page. Each changed colour is written
 * to the audit table first, so the previous value is still on record in
 * master admin › Themes › Recent changes.
 *
 * Data only: no columns are added or dropped. Text sizes are not touched.
 * The light theme's rows ('b') are left in place; nothing reads them now.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('theme_settings')) {
            return;
        }

        $now = now();
        $hasAudit = Schema::hasTable('theme_settings_audits');

        foreach (AdminLook::defaults() as $key => $value) {
            $row = DB::table('theme_settings')
                ->where('theme', AdminLook::THEME)->where('token_key', $key)->first();

            if ($row && (string) $row->published_value === $value && $row->draft_value === null) {
                continue;
            }

            if ($row) {
                if ($hasAudit) {
                    DB::table('theme_settings_audits')->insert([
                        'theme'      => AdminLook::THEME,
                        'token_key'  => $key,
                        'old_value'  => $row->published_value,
                        'new_value'  => $value,
                        'action'     => 'unified_look',
                        'user_id'    => null,
                        'created_at' => $now,
                    ]);
                }
                DB::table('theme_settings')->where('id', $row->id)->update([
                    'published_value' => $value,
                    'draft_value'     => null,
                    'published_at'    => $now,
                    'updated_at'      => $now,
                ]);
            } else {
                DB::table('theme_settings')->insert([
                    'theme'           => AdminLook::THEME,
                    'token_key'       => $key,
                    'published_value' => $value,
                    'published_at'    => $now,
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ]);
            }
        }

        try {
            app(\App\Services\ThemeSettingsService::class)->bustCaches();
        } catch (\Throwable $e) {
            // the deploy clears the cache anyway
        }
    }

    public function down(): void
    {
        // The previous colours are in theme_settings_audits (action
        // 'unified_look'). Rollback of a release does not reverse migrations,
        // so nothing is restored automatically here.
    }
};
