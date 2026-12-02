<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('web_traffic_days', function(Blueprint $table) {
            $table->date('day')->primary();
            $table->unsignedBigInteger('visitors')->default(0);
            $table->unsignedBigInteger('searches')->default(0);
        });
        Schema::create('web_search_days', function(Blueprint $table) {
            $table->char('metric_key',64)->primary();
            $table->date('day')->index();
            $table->string('term',150);
            $table->string('source',40);
            $table->unsignedBigInteger('store_id')->default(0);
            $table->string('artist_key',16)->default('');
            $table->string('format',8)->default('');
            $table->string('condition',8)->default('');
            $table->unsignedBigInteger('total')->default(0);
            $table->unsignedBigInteger('no_results')->default(0);
        });
    }
    public function down(): void {
        Schema::dropIfExists('web_search_days');
        Schema::dropIfExists('web_traffic_days');
    }
};
