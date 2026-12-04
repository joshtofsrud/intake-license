<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MARKER-VNW-CHANNEL: the Velo Northwest campaign theme and sender, edited on
 * Platform email. Additive only. Seeded with the look of the Velo Northwest
 * Mailchimp emails; every value can be changed there.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('platform_settings', function (Blueprint $t) {
            if (! Schema::hasColumn('platform_settings', 'vnw_from_address')) {
                $t->string('vnw_from_address', 190)->nullable();
                $t->string('vnw_from_name', 120)->nullable();
                $t->string('vnw_logo_url', 500)->nullable();
                $t->string('vnw_postal_address', 300)->nullable();
                $t->text('vnw_footer_links')->nullable();
                $t->string('vnw_footer_note', 300)->nullable();
                $t->string('vnw_accent', 9)->nullable();
                $t->string('vnw_highlight', 9)->nullable();
                $t->string('vnw_rule', 9)->nullable();
            }
        });

        DB::table('platform_settings')->whereNull('vnw_from_address')->update([
            'vnw_from_address'   => 'support@velonw.com',
            'vnw_from_name'      => 'Velo Northwest',
            'vnw_logo_url'       => 'https://velonw.com/wp-content/uploads/2026/11/velonw-multicolor-logo.png',
            'vnw_postal_address' => 'Velo Northwest · 12505 E Sprague Ave · Spokane Valley, WA 99216-0765 · USA',
            'vnw_footer_links'   => "Events | https://velonw.com/events/\nResults | https://velonw.com/results/\nInstagram | https://www.instagram.com/velo_nw/\nFacebook | https://www.facebook.com/velonw",
            'vnw_footer_note'    => "You're receiving this from Velo Northwest, the Inland Northwest's race promoter.",
            'vnw_accent'         => '#0E8A8A',
            'vnw_highlight'      => '#C48A12',
            'vnw_rule'           => '#2B82E8',
        ]);
    }

    public function down(): void
    {
        // additive; columns stay (expand/contract)
    }
};
