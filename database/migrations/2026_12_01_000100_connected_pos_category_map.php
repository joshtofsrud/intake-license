<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MARKER-POS-CATEGORY-MAP
 *
 *  - tenant_pos_connections.category_map: where each Connected POS category lands in
 *    Intake ({"<Connected POS category>": "<category id>" | "out" | "uncat"}). Import and
 *    every later run read it before falling back to a category of the same name.
 *  - tenant_pos_items.settled_at: a copy of a product the Connected POS has more than
 *    once, set aside when "Settle all" made another copy the one the Intake item follows.
 *  - items Import already made carry their Connected POS category as source_category,
 *    so anything left in Uncategorized groups by it in the Uncategorized mapper.
 *
 * Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_pos_connections', function (Blueprint $t) {
            if (! Schema::hasColumn('tenant_pos_connections', 'category_map')) {
                $t->json('category_map')->nullable();
            }
        });

        Schema::table('tenant_pos_items', function (Blueprint $t) {
            if (! Schema::hasColumn('tenant_pos_items', 'settled_at')) {
                $t->timestamp('settled_at')->nullable();
            }
        });

        // backfill: items a Connected POS import made or linked, that carry no source yet
        DB::statement("
            UPDATE tenant_inventory_items i
            JOIN tenant_pos_items p ON p.inventory_item_id = i.id AND p.tenant_id = i.tenant_id
            SET i.source_category = LEFT(p.category, 160), i.source_name = 'Connected POS'
            WHERE (i.source_category IS NULL OR i.source_category = '')
              AND p.category IS NOT NULL AND p.category <> ''
        ");
    }

    public function down(): void
    {
        // additive; nothing to take back
    }
};
