<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * MARKER-RESOURCE-TYPES: a resource is a Person (staff), Equipment (slot/space)
 * or a Pool — a calendar column for work nobody has claimed yet.
 *
 * Additive only: one enum value added, nothing renamed or removed, so the
 * release that is live while this runs keeps working.
 */
return new class extends Migration {
    public function up(): void
    {
        DB::statement("ALTER TABLE tenant_resources MODIFY type ENUM('staff','slot','space','pool') NOT NULL DEFAULT 'staff'");
    }

    public function down(): void
    {
        // Left in place: narrowing the enum would fail on any pool row.
    }
};
