<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('cover_scans', function (Blueprint $table) {
            $table->json('artist_names')->nullable();
        });

        Schema::create('artist_maintenance_runs', function (Blueprint $table) {
            $table->string('kind', 16)->primary();
            $table->boolean('enabled')->default(false);
            $table->timestamp('seeded_at')->nullable();
            $table->timestamp('finished_at')->nullable();
        });

        Schema::create('artist_maintenance_items', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);
            $table->char('artist_key', 64);
            $table->string('artist');
            $table->json('aliases');
            $table->string('status', 16)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->foreignId('cover_scan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('resource', 60)->nullable();
            $table->timestamp('retry_at')->nullable();
            $table->string('message')->nullable();
            $table->timestamps();
            $table->unique(['kind','artist_key']);
            $table->index(['kind','status','retry_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('artist_maintenance_items');
        Schema::dropIfExists('artist_maintenance_runs');
        Schema::table('cover_scans', fn (Blueprint $table) => $table->dropColumn('artist_names'));
    }
};
