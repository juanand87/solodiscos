<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Repair installations where the original migration is recorded but its table is absent.
        if (!Schema::hasTable('outbound_clicks')) {
            $original = require __DIR__.'/2026_11_28_235000_create_outbound_clicks.php';
            $original->up();
        }
    }

    public function down(): void
    {
        // This repair does not own the table: rolling it back must preserve click history.
    }
};
