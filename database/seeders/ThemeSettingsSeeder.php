<?php

namespace Database\Seeders;

use App\Models\ThemeSetting;
use App\Support\AdminLook;
use Illuminate\Database\Seeder;

/**
 * Seeds the admin look's shipped colours (App\Support\AdminLook) into the
 * theme_settings table as published_value. Idempotent: uses updateOrCreate
 * keyed on (theme, token_key).
 *
 * MARKER-UNIFIED-ADMIN: one theme now ('c'). After running, the values in the
 * DB match public/css/tenant/theme-c.css exactly, so the <style> block from
 * ThemeOverrideHelper changes nothing until master admin edits a colour.
 */
class ThemeSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $count = 0;
        foreach (AdminLook::defaults() as $key => $value) {
            ThemeSetting::updateOrCreate(
                ['theme' => AdminLook::THEME, 'token_key' => $key],
                ['published_value' => $value, 'published_at' => now()]
            );
            $count++;
        }

        // Bust the service cache so the new values are picked up immediately
        // by anything else running in the same artisan invocation.
        app(\App\Services\ThemeSettingsService::class)->bustCaches();

        $this->command->info("Seeded {$count} theme_settings rows (admin look).");
    }
}
