<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('outbound_clicks', function (Blueprint $table) {
            $table->unsignedInteger('visible_ms')->nullable();
            $table->string('quality', 12)->default('unverified');
            $table->index(['offer_id','clicked_at']);
        });
    }

    public function down(): void
    {
        Schema::table('outbound_clicks', function (Blueprint $table) {
            $table->dropIndex(['offer_id','clicked_at']);
            $table->dropColumn(['visible_ms','quality']);
        });
    }
};
