<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('outbound_clicks', function (Blueprint $table) {
            $table->string('city',120)->nullable();
            $table->string('region',120)->nullable();
            $table->string('country',120)->nullable();
            $table->dateTime('location_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('outbound_clicks',fn(Blueprint $table)=>$table->dropColumn(['city','region','country','location_checked_at']));
    }
};
