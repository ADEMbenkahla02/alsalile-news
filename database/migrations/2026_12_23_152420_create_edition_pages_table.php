<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Pages are created with editions to preserve dependency order.
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Dropped by the newspaper editions migration.
    }
};
