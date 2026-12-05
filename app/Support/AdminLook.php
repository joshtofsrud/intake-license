<?php

namespace App\Support;

use App\Services\ThemeSettingsService;

/**
 * MARKER-UNIFIED-ADMIN: the one Intake admin look.
 *
 * Every shop's admin uses the same colours. This class is the single list of
 * the colour tokens, their labels in master admin › Themes, and the values the
 * look ships with. public/css/tenant/theme-c.css carries the same values so a
 * page still draws correctly with no database rows; a row in theme_settings
 * (theme 'c') wins when present, which is how master admin changes a colour.
 *
 * A shop's own brand colour (tenants.accent_color) is not read here. It
 * belongs to the shop's website, booking form and customer emails.
 */
class AdminLook
{
    /** The theme key every admin page uses. The body class is ia-theme-c. */
    public const THEME = 'c';

    /**
     * group => [token => [label, shipped value]]
     * A token is written to CSS as --{token}.
     */
    public const GROUPS = [
        'Backdrop' => [
            'ia-bg'     => ['Page background',            '#07110b'],
            'ia-glow-1' => ['Glow, top left',             'rgba(120,190,60,.24)'],
            'ia-glow-2' => ['Glow, top right',            'rgba(190,242,100,.07)'],
            'ia-glass'  => ['Top bar and floating panels', 'rgba(10,22,15,.72)'],
        ],
        'Surfaces' => [
            'ia-surface'   => ['Panel surface',          '#0c1a11'],
            'ia-surface-2' => ['Surface (hover / fill)', '#132619'],
        ],
        'Borders' => [
            'ia-border'        => ['Default border', 'rgba(255,255,255,.08)'],
            'ia-border-strong' => ['Strong border',  'rgba(255,255,255,.14)'],
        ],
        'Text' => [
            'ia-text'       => ['Primary text',      '#f1f5f0'],
            'ia-text-muted' => ['Muted text',        '#93a698'],
            'ia-text-dim'   => ['Dim text (labels)', '#74877a'],
            'ia-link'       => ['Links',             '#b9d6a3'],
        ],
        'Controls' => [
            'ia-accent'      => ['Primary button and selected item', '#eef3ea'],
            'ia-accent-text' => ['Text on the primary button',       '#07110b'],
            'ia-accent-soft' => ['Soft highlight',                   'rgba(150,200,120,.14)'],
            'ia-tint'        => ['Shading (calendar, charts)',       '#96c878'],
            'ia-switch-on'   => ['Switch, turned on',                '#5a9a2e'],
            'ia-hover'       => ['Hover overlay',                    'rgba(255,255,255,.05)'],
            'ia-input-bg'    => ['Input background',                 'rgba(255,255,255,.05)'],
        ],
        // MARKER-SCHEDULE-STATUS: one colour per appointment status, used by every
        // Schedule screen (calendar, list, work order, drawer) and the dashboard.
        'Status colors' => [
            'ia-good'          => ['Good (paid, ready, done)',  '#4ade80'],
            'ia-warn'          => ['Needs attention',           '#fbbf24'],
            'ia-bad'           => ['Problem (late, cancelled)', '#f87171'],
            'ia-info'          => ['Information',               '#8fb4f5'],
            'ia-st-pending'    => ['Appointment: Pending',      '#fbbf24'],
            'ia-st-confirmed'  => ['Appointment: Confirmed',    '#5eead4'],
            'ia-st-progress'   => ['Appointment: In progress',  '#8fb4f5'],
            'ia-st-completed'  => ['Appointment: Completed',    '#4ade80'],
            'ia-st-cancelled'  => ['Appointment: Cancelled',    '#f87171'],
        ],
        'Sidebar' => [
            'ia-side-bg'          => ['Sidebar panel (floating and phone)', '#0c1a11'],
            'ia-side-text'        => ['Sidebar text',                      '#93a698'],
            'ia-side-hover'       => ['Sidebar hover',                     'rgba(255,255,255,.04)'],
            'ia-side-active-bg'   => ['Selected item background',          '#eef3ea'],
            'ia-side-active-text' => ['Selected item text',                '#07110b'],
            'ia-side-border'      => ['Sidebar border',                    'rgba(255,255,255,.08)'],
            'ia-side-section'     => ['Section label',                     '#5f7265'],
        ],
        'Staff emails' => [
            'ia-email-accent'      => ['Button in team invite and password emails', '#BEF264'],
            'ia-email-accent-text' => ['Text on that button',                       '#0a0a0a'],
        ],
    ];

    /** token => shipped value */
    public static function defaults(): array
    {
        $out = [];
        foreach (self::GROUPS as $tokens) {
            foreach ($tokens as $key => [$label, $value]) {
                $out[$key] = $value;
            }
        }
        return $out;
    }

    /** Tokens whose shipped value is a plain hex colour get a colour picker. */
    public static function isHex(string $key): bool
    {
        $v = self::defaults()[$key] ?? '';
        return (bool) preg_match('/^#[0-9a-fA-F]{6}$/', $v);
    }

    /** The live value of one token: master admin's, else the shipped one. */
    public static function value(string $key): string
    {
        $default = self::defaults()[$key] ?? '';
        try {
            $published = app(ThemeSettingsService::class)->published();
        } catch (\Throwable $e) {
            return $default;
        }
        $v = trim((string) ($published[self::THEME][$key] ?? ''));
        return $v !== '' ? $v : $default;
    }

    /**
     * Button colours for emails that go to a shop's staff (team invite,
     * password resets). Always a hex pair: an email cannot use rgba or a
     * CSS variable, so anything else falls back to the shipped value.
     *
     * @return array{0:string,1:string} [background, text]
     */
    public static function emailAccent(): array
    {
        $d = self::defaults();
        $hex = fn (string $v, string $fallback) => preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? $v : $fallback;
        return [
            $hex(self::value('ia-email-accent'), $d['ia-email-accent']),
            $hex(self::value('ia-email-accent-text'), $d['ia-email-accent-text']),
        ];
    }
}
