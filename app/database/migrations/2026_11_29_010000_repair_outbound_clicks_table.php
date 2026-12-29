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
            // A later repair can run after the follow-up migrations were already recorded.
            $applied = app('migrator')->getRepository()->getRan();
            foreach (['2026_11_29_020000_add_location_to_outbound_clicks','2026_12_30_120000_add_visible_time_to_outbound_clicks'] as $name) {
                if (in_array($name,$applied,true)) {
                    (require __DIR__.'/'.$name.'.php')->up();
                }
            }
        }
    }

    public function down(): void
    {
        // This repair does not own the table: rolling it back must preserve click history.
    }
};
