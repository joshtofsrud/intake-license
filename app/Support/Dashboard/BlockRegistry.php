<?php

namespace App\Support\Dashboard;

/**
 * The dashboard blocks that come from code.
 *
 * Each one is a Blade partial that draws one part of a dashboard, plus the
 * extra data it needs beyond what every dashboard already loads (greeting,
 * today, attention, growth, launcher, progress). Templates arrange these by
 * key; the dashboard_blocks table holds the master-admin side of each one
 * (its name, and whether it's hidden everywhere).
 *
 * Adding a built-in block: add an entry here and a row in dashboard_blocks
 * (see DashboardTemplates::seedBuiltIns()).
 */
class BlockRegistry
{
    /** Extra data a block can ask for, and what loads it. */
    public const NEEDS = ['week', 'jobs', 'tiles', 'studio'];

    // 'title' (MARKER-DASH-BUILDER): the block's own heading, which a template
    // can rename (Layout placement 'title'). Blocks without one have no heading.

    /**
     * MARKER-DASH-ACCESS: the areas (SectionRegistry keys) a block's data
     * comes from — see BlockAccess. Blocks made of links and counts from
     * several areas show if the person can open any of them, then leave out
     * the parts they can't.
     */
    private const QUEUE_AREAS = ['any' => ['schedule', 'waitlist', 'special_orders', 'transfer_requests', 'inventory', 'customers', 'register']];
    private const LINK_AREAS  = ['any' => ['schedule', 'register', 'customers', 'waitlist', 'inventory', 'special_orders', 'reports', 'services', 'resources', 'pages', 'settings', 'rentals', 'inbox', 'team', 'gift_cards']];

    public static function builtIns(): array
    {
        return [
            // Overview
            'attention' => ['name' => 'Needs attention', 'origin' => 'overview', 'view' => 'tenant.dashboard._zone_triage_tiles',
                'reads' => 'Appointments, work orders, special orders, stock', 'desc' => 'The attention counts as a row of tiles.', 'access' => self::QUEUE_AREAS, 'title' => 'Needs you today', 'needs' => []],
            'today'     => ['name' => 'Today', 'origin' => 'overview', 'view' => 'tenant.dashboard._zone_today_tile',
                'reads' => 'Appointments', 'desc' => "Today's bookings and deliveries, or the next day that has some.", 'access' => ['any' => ['schedule']], 'title' => 'Today', 'needs' => []],
            'growth'    => ['name' => 'Growth', 'origin' => 'overview', 'view' => 'tenant.dashboard._zone_growth_tiles',
                'reads' => 'Sales, customers', 'desc' => 'Revenue and customer trends.', 'access' => ['any' => ['reports', 'customers', 'settings']], 'title' => 'How the business is doing', 'needs' => []],
            'launcher'  => ['name' => 'App launcher', 'origin' => 'overview', 'view' => 'tenant.dashboard._zone_launcher',
                'reads' => 'Add-ons the shop has', 'desc' => 'Shortcuts to the main areas.', 'access' => self::LINK_AREAS, 'title' => 'Jump to', 'needs' => []],

            // Tiles
            'needs_you' => ['name' => 'Needs you', 'origin' => 'tiles', 'view' => 'tenant.dashboard.blocks.needs-you',
                'reads' => 'Appointments, work orders, special orders, stock', 'desc' => 'Attention counts as tiles, collapsible.', 'access' => self::QUEUE_AREAS, 'needs' => []],
            'tiles'     => ['name' => 'Tiles', 'origin' => 'tiles', 'view' => 'tenant.dashboard.blocks.tiles',
                'reads' => 'Add-ons the shop has', 'desc' => 'Shortcut tiles each person can reorder and hide.', 'access' => self::LINK_AREAS, 'needs' => ['tiles']],

            // Brief
            'greeting'  => ['name' => 'Greeting and summary', 'origin' => 'brief', 'view' => 'tenant.dashboard.blocks.greeting',
                'reads' => 'Appointments, the queue', 'desc' => 'Greeting, then one line on what is late, due and booked.', 'access' => [], 'needs' => []],
            'actions'   => ['name' => 'Quick actions', 'origin' => 'brief', 'view' => 'tenant.dashboard.blocks.actions',
                'reads' => 'Shop settings', 'desc' => 'New appointment, plus Open register when Retail is on.', 'access' => ['any' => ['schedule', 'register']], 'needs' => []],
            'setup'     => ['name' => 'Finish setup', 'origin' => 'brief', 'view' => 'tenant.dashboard.blocks.setup',
                'reads' => 'Setup progress', 'desc' => 'Shows until services, hours and branding are done.', 'access' => ['all' => ['services', 'capacity', 'settings']], 'needs' => []],
            'queue'     => ['name' => 'The queue', 'origin' => 'brief', 'view' => 'tenant.dashboard.blocks.queue',
                'reads' => 'Appointments, work orders, special orders, stock', 'desc' => 'Late, Today and When you can. Each row opens its list.', 'access' => self::QUEUE_AREAS, 'title' => 'The queue', 'needs' => []],
            'week'      => ['name' => 'This week', 'origin' => 'brief', 'view' => 'tenant.dashboard.blocks.week',
                'reads' => 'Appointments, opening hours', 'desc' => 'Day strip and timeline. Free time links to a new appointment.', 'access' => ['any' => ['schedule']], 'title' => 'This week', 'needs' => ['week']],
            'last30'    => ['name' => 'Last 30 days', 'origin' => 'brief', 'view' => 'tenant.dashboard.blocks.last30',
                'reads' => 'Sales, work orders, customers', 'desc' => 'Sales, jobs completed and new customers against the 30 days before.', 'access' => ['any' => ['reports', 'schedule', 'customers']], 'title' => 'Last 30 days', 'needs' => ['jobs']],

            // Studio (MARKER-DASH-STUDIO)
            'studio_needs' => ['name' => 'Needs you strip', 'origin' => 'studio', 'view' => 'tenant.dashboard.blocks.studio-needs',
                'reads' => 'Appointments, work orders, special orders, stock', 'desc' => 'What needs someone as one row of chips under the greeting, worst first. Each chip opens its list; desktop folds extras into "+N more" and phones swipe the row. Shows only what each role can open.', 'access' => self::QUEUE_AREAS, 'needs' => []],
            'studio_tiles' => ['name' => 'Coloured tiles', 'origin' => 'studio', 'view' => 'tenant.dashboard.blocks.studio-tiles',
                'reads' => 'Appointments, payments, work orders, website visits', 'desc' => 'Bookings, sales, open appointments and online today as four coloured tiles with small charts (compact, without charts, on a phone). Each tile shows only to roles that can open its area.', 'access' => ['any' => ['schedule', 'reports']], 'needs' => ['studio']],
            'studio_rail'  => ['name' => 'Calendar and today', 'origin' => 'studio', 'view' => 'tenant.dashboard.blocks.studio-rail',
                'reads' => 'Appointments, opening hours, pickups and drop-offs', 'desc' => "The month shaded by how busy each day is, then today's timeline with Next up (time-slot shops) or how full today is with the drop-offs (drop-off shops).", 'access' => ['any' => ['schedule']], 'title' => 'Today', 'needs' => ['studio']],
            'studio_queue' => ['name' => 'Queue and details', 'origin' => 'studio', 'view' => 'tenant.dashboard.blocks.studio-queue',
                'reads' => 'Appointments', 'desc' => 'Open appointments by status, oldest first, with the picked one\'s details and actions beside them (under it on a tablet, in a sheet on a phone).', 'access' => ['any' => ['schedule']], 'title' => 'Queue', 'needs' => ['studio']],
            // MARKER-UNIFIED-ADMIN
            'studio_special_orders' => ['name' => 'Special orders', 'origin' => 'studio', 'view' => 'tenant.dashboard.blocks.studio-special-orders',
                'reads' => 'Special orders', 'desc' => 'The five open special orders that need someone first: late from the vendor, arrived and waiting, still to order, then on their way. Each row opens its order.', 'access' => ['any' => ['special_orders']], 'title' => 'Special orders', 'needs' => ['studio']],
            'pinned_reports' => ['name' => 'Pinned reports', 'origin' => 'studio', 'view' => 'tenant.dashboard.blocks.pinned-reports',
                'reads' => 'The reports each person pinned', 'desc' => "A person's own pinned reports as one panel: a single figure is one line, a chart or table sits under its name. Without this block the pins show under the page.", 'access' => [], 'needs' => []],
        ];
    }

    /**
     * MARKER-DASH-BUILDER: every block a template can place — the built-ins
     * above, then the ones made in master admin (CustomBlocks).
     */
    public static function all(): array
    {
        return self::builtIns() + CustomBlocks::definitions();
    }

    public static function view(string $key): ?string
    {
        return self::all()[$key]['view'] ?? null;
    }

    /** Every extra data set the blocks in these rows ask for. */
    public static function needs(array $rows): array
    {
        $defs = self::all();
        $needs = [];
        foreach (Layout::blockKeys($rows) as $key) {
            foreach ($defs[$key]['needs'] ?? [] as $n) {
                $needs[$n] = true;
            }
        }

        return array_keys($needs);
    }
}
