<?php

namespace App\Console\Commands;

use App\Models\HelpCategory;
use App\Models\Tenant;
use App\Models\Tenant\TenantPage;
use App\Models\Tenant\TenantPageSection;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * MARKER-GUIDE-SYNC: writes the captured screen guides into the help articles.
 *
 * tools/help-guides/capture.py re-shoots each guide from a running copy of
 * Intake and writes resources/help-guides/<slug>.json (screenshots ship in
 * public/help-guides/). This command puts each one into its article:
 *
 *   - the article is found by its id, then by its screen key; if neither
 *     exists it is created as a DRAFT in the guide's category (created too
 *     if new), locked for shops without its add-ons, like a hand-made one
 *   - the article's screen guide (screens, steps, intro) is replaced
 *   - nothing else changes: an existing article keeps its title, category,
 *     plan and add-on gates and whether it is live, so edits made in master
 *     admin aren't undone, and nothing goes live without you publishing it
 *
 *   php artisan help:sync-guides              every guide
 *   php artisan help:sync-guides dashboard    just these
 *   php artisan help:sync-guides --dry        say what would change
 */
class HelpSyncGuides extends Command
{
    protected $signature = 'help:sync-guides {slugs?*} {--dry : Show what would change without saving}';

    protected $description = 'Write the captured screen guides (resources/help-guides) into the help articles';

    public function handle(): int
    {
        $platform = Tenant::where('is_platform', true)->first();
        if (! $platform) {
            $this->error('No platform tenant: help articles live on it.');
            return self::FAILURE;
        }

        $dir   = resource_path('help-guides');
        $only  = (array) $this->argument('slugs');
        $files = collect(glob($dir . '/*.json'))
            ->filter(fn ($f) => ! $only || in_array(basename($f, '.json'), $only, true))
            ->values();
        if ($files->isEmpty()) {
            $this->warn($only ? 'No guide named ' . implode(', ', $only) . ' in resources/help-guides.' : 'No guides in resources/help-guides.');
            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry');
        $made = $updated = $same = 0;

        foreach ($files as $file) {
            $slug = basename($file, '.json');
            $g    = json_decode((string) file_get_contents($file), true);
            if (! is_array($g) || empty($g['screens']) || empty($g['steps'])) {
                $this->warn("skip  {$slug}: not a complete guide");
                continue;
            }

            // every screenshot must have shipped, or the guide would show a broken picture
            foreach ($g['screens'] as $sc) {
                $path = public_path(ltrim(strtok((string) $sc['u'], '?'), '/'));
                if (! is_file($path)) {
                    $this->error("skip  {$slug}: missing screenshot {$sc['u']}");
                    continue 2;
                }
            }

            $art = null;
            if (! empty($g['article_id'])) {
                $art = TenantPage::where('tenant_id', $platform->id)->howTo()->find($g['article_id']);
            }
            if (! $art && ! empty($g['help_key'])) {
                $art = TenantPage::where('tenant_id', $platform->id)->howTo()->where('help_key', $g['help_key'])->first();
            }

            $content = [
                'screens'   => json_encode($g['screens'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                // the first screen also fills the single-screen fields, as the guide editor saves them
                'image_url' => $g['screens'][0]['u'],
                'image_w'   => (int) $g['screens'][0]['w'],
                'image_h'   => (int) $g['screens'][0]['h'],
                'intro'     => (string) ($g['intro'] ?? ''),
                'steps'     => json_encode($g['steps'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ];

            if (! $art) {
                $this->line("new   {$slug}: \"{$g['title']}\" as a draft in " . ($g['category'] ?? 'Getting around')
                    . ' · ' . count($g['screens']) . ' screens, ' . count($g['steps']) . ' steps');
                $made++;
                if ($dry) {
                    continue;
                }
                $cat = HelpCategory::firstOrCreate(
                    ['name' => $g['category'] ?? 'Getting around'],
                    ['sort' => (int) HelpCategory::max('sort') + 1]
                );
                $art = TenantPage::create([
                    'tenant_id'        => $platform->id,
                    'title'            => $g['title'],
                    'slug'             => 'help-' . Str::random(8),
                    'kind'             => 'howto',
                    'help_category_id' => $cat->id,
                    'help_key'         => $g['help_key'] ?? null,
                    'help_min_tier'    => $g['min_tier'] ?? null,
                    'help_addons'      => $g['addons'] ?? [],
                    'help_locked_mode' => 'lock',
                    'help_sort'        => (int) TenantPage::where('help_category_id', $cat->id)->max('help_sort') + 1,
                    'is_published'     => false,
                    'is_in_nav'        => false,
                ]);
            }

            $section = TenantPageSection::where('page_id', $art->id)->where('section_type', 'screen_guide')
                ->orderBy('sort_order')->first();
            $old = (array) ($section->content ?? []);
            $unchanged = $section && ($old['screens'] ?? null) === $content['screens']
                && ($old['steps'] ?? null) === $content['steps'] && ($old['intro'] ?? null) === $content['intro'];

            if ($unchanged) {
                $same++;
                $this->line("same  {$slug}: \"{$art->title}\"");
                continue;
            }
            if ($art->exists && ! $art->wasRecentlyCreated) {
                $updated++;
                $this->line("save  {$slug}: \"{$art->title}\"" . ($art->is_published ? ' (live)' : ' (draft)')
                    . ' · ' . count($g['screens']) . ' screens, ' . count($g['steps']) . ' steps');
            }
            if ($dry) {
                continue;
            }

            if ($section) {
                $section->update(['content' => $content, 'is_visible' => true]);
            } else {
                TenantPageSection::create([
                    'page_id'      => $art->id,
                    'tenant_id'    => $platform->id,
                    'section_type' => 'screen_guide',
                    'content'      => $content,
                    'padding'      => 'normal',
                    'is_visible'   => true,
                    'sort_order'   => 0,
                ]);
            }
        }

        $this->info(($dry ? 'Would change: ' : 'Done: ') . "{$made} new (drafts), {$updated} updated, {$same} unchanged.");

        return self::SUCCESS;
    }
}
