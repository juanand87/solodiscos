<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('artist_csv_imports',function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedInteger('total');
            $table->timestamp('created_at');
            $table->timestamp('ranked_at')->nullable();
        });
        Schema::create('artist_csv_rows',function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('artist_csv_imports')->cascadeOnDelete();
            $table->unsignedInteger('line');
            $table->string('artist');
            $table->char('artist_hash',64)->index();
            $table->unsignedInteger('discs');
            $table->char('snapshot',64);
            $table->string('action',10);
            $table->text('proposal');
            $table->text('reason');
            $table->unsignedSmallInteger('ranking')->nullable();
            $table->string('status',16);
            $table->string('note')->nullable();
            $table->unsignedBigInteger('album_id')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->index(['import_id','status','id']);
            $table->unique(['import_id','ranking']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('artist_csv_rows');
        Schema::dropIfExists('artist_csv_imports');
    }
};
