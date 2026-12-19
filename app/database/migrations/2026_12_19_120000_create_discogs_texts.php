<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('discogs_texts', function (Blueprint $table) {
            $table->string('resource', 60)->primary();
            $table->string('status', 20);
            $table->text('body')->nullable();
            $table->timestamp('expires_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discogs_texts');
    }
};
