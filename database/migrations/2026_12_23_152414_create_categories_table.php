<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Categories are created by the sections migration after their parent table.
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The sections migration owns this table's rollback.
    }
};
