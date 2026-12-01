<?php

namespace App\Filament\Pages;

use App\Filament\Pages\HelpArticles;
use App\Models\Tenant;
use App\Models\Tenant\TenantPage;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * MARKER-SCREEN-GUIDE — draw a help guide on one screenshot.
 *
 * The screenshot is the editor: drag on it to add a step, drag a box to move
 * it, pull a corner to resize. Steps are titled and described in the list
 * beside it. Everything is stored as ONE `screen_guide` section on the
 * article (a platform tenant_page with kind 'howto'), saved through the same
 * builder endpoint every other section uses — there is no second save path.
 *
 * Reached from Help articles ("Edit guide"); hidden from the sidebar.
 */
class HelpGuideEditor extends Page
{
    protected static string  $view  = 'filament.pages.help-guide-editor';
    protected static ?string $slug  = 'help-articles/guide';
    protected static ?string $title = 'Screen guide';
    protected static bool $shouldRegisterNavigation = false;

    public string $articleId = '';

    public function mount(): void
    {
        $this->articleId = (string) request('article', '');
        if (! $this->article()) {
            Notification::make()->title('That article no longer exists.')->danger()->send();
            $this->redirect(HelpArticles::getUrl());
        }
    }

    protected function article(): ?TenantPage
    {
        if ($this->articleId === '') {
            return null;
        }
        $platform = Tenant::where('is_platform', true)->first();

        return $platform
            ? TenantPage::where('tenant_id', $platform->id)->where('id', $this->articleId)->howTo()->first()
            : null;
    }

    public function getTitle(): string
    {
        return optional($this->article())->title ?? 'Screen guide';
    }

    public function getHeading(): string
    {
        return '';
    }

    /** Same rule as Help articles: the saved state flips, and an empty guide never goes live. */
    public function setPublished(bool $on): void
    {
        $art = $this->article();
        if (! $art) {
            return;
        }

        if ($on && $art->sections()->count() === 0) {
            Notification::make()->title('Nothing to publish yet')
                ->body('Add a screenshot and at least one step, then Save.')->danger()->send();
            return;
        }

        $art->update([
            'is_published' => $on,
            'published_at' => $on ? ($art->published_at ?? now()) : null,
        ]);

        Notification::make()
            ->title($on ? $art->title . ' is live' : $art->title . ' is back to a draft')
            ->body($on ? 'Shops that qualify can read it on their Help page now.' : 'No shop can see it.')
            ->success()->send();
    }

    protected function getViewData(): array
    {
        $art     = $this->article();
        $section = $art?->sections()->where('section_type', 'screen_guide')->orderBy('sort_order')->first();
        $content = (array) ($section->content ?? []);
        $steps   = $content['steps'] ?? [];
        if (is_string($steps)) {
            $steps = json_decode($steps, true) ?: [];
        }

        $platform = Tenant::where('is_platform', true)->first();
        $tenants  = Tenant::where('is_platform', false)->get();
        $reach    = $art ? $tenants->filter(fn ($t) => $art->readableBy($t))->count() : 0;

        return [
            'art'       => $art,
            'sectionId' => $section?->id,
            'guide'     => [
                'image_url' => (string) ($content['image_url'] ?? ''),
                'image_w'   => (int) ($content['image_w'] ?? 0),
                'image_h'   => (int) ($content['image_h'] ?? 0),
                'intro'     => (string) ($content['intro'] ?? ''),
                'steps'     => array_values(array_filter((array) $steps, 'is_array')),
            ],
            'otherSections' => $art ? $art->sections()->where('section_type', '!=', 'screen_guide')->count() : 0,
            'reach'     => $reach,
            'total'     => $tenants->count(),
            'backUrl'   => HelpArticles::getUrl(),
            'builderUrl'=> $art ? route('admin.marketing-pages.edit-content', $art->id) : null,
            'previewUrl'=> $art ? url('/admin/marketing-pages/' . $art->id . '/preview') : null,
        ];
    }
}
