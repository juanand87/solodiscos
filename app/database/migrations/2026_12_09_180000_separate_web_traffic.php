<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('web_traffic_days', function (Blueprint $table) {
            $table->unsignedBigInteger('confirmed')->default(0);
            $table->unsignedBigInteger('bot_requests')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('web_traffic_days', function (Blueprint $table) {
            $table->dropColumn(['confirmed', 'bot_requests']);
        });
    }
};
