<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MARKER-UNIFIED-ADMIN: a note for each item on a work order (staff only),
 * kept with that item's work order details.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tenant_appointment_assets', 'note')) {
            Schema::table('tenant_appointment_assets', function (Blueprint $t) {
                $t->text('note')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tenant_appointment_assets', 'note')) {
            Schema::table('tenant_appointment_assets', function (Blueprint $t) {
                $t->dropColumn('note');
            });
        }
    }
};
