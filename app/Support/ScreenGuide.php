<?php

namespace App\Support;

/**
 * MARKER-SCREEN-GUIDE-FLIP — one reading of a screen_guide section's content,
 * shared by the guide editor and the Help page renderer so they can't disagree.
 *
 * A guide has one or more SCREENS (screenshot + label) and an ordered list of
 * STEPS; each step sits on one screen (`s`) with a box (`r` = x, y, w, h as
 * fractions of that screenshot). When the next step is on another screen the
 * guide flips to it.
 *
 * Guides saved before screens existed (a single image_url) read as one screen.
 */
class ScreenGuide
{
    public static function normalize(array $c): array
    {
        $screens = [];
        foreach (self::list($c['screens'] ?? []) as $sc) {
            $u = trim((string) ($sc['u'] ?? ''));
            if ($u === '') continue;
            $screens[] = [
                'u' => $u,
                'w' => max(0, (int) ($sc['w'] ?? 0)),
                'h' => max(0, (int) ($sc['h'] ?? 0)),
                'l' => mb_substr(trim((string) ($sc['l'] ?? '')), 0, 40),
            ];
        }
        if (! $screens && trim((string) ($c['image_url'] ?? '')) !== '') {
            $screens[] = [
                'u' => trim((string) $c['image_url']),
                'w' => max(0, (int) ($c['image_w'] ?? 0)),
                'h' => max(0, (int) ($c['image_h'] ?? 0)),
                'l' => '',
            ];
        }

        $steps = [];
        $last  = count($screens) - 1;
        if ($last >= 0) {
            foreach (self::list($c['steps'] ?? []) as $st) {
                $r = array_values(array_map('floatval', array_slice((array) ($st['r'] ?? []), 0, 4)));
                if (count($r) !== 4 || $r[2] <= 0 || $r[3] <= 0) continue;
                $steps[] = [
                    't' => mb_substr((string) ($st['t'] ?? ''), 0, 60),
                    'd' => mb_substr((string) ($st['d'] ?? ''), 0, 220), // MARKER-HELP-CLEAN: was 140, cut sentences mid-word
                    'r' => $r,
                    's' => max(0, min($last, (int) ($st['s'] ?? 0))),
                ];
            }
        }

        return [
            'screens' => $screens,
            'steps'   => $steps,
            'intro'   => mb_substr(trim((string) ($c['intro'] ?? '')), 0, 160),
        ];
    }

    /** Array fields can arrive as arrays or as JSON strings, depending on who saved them. */
    private static function list($v): array
    {
        if (is_string($v)) {
            $v = json_decode($v, true);
        }

        return is_array($v) ? array_values(array_filter($v, 'is_array')) : [];
    }
}
