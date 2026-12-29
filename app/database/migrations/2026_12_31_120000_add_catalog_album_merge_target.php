<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('albums',function (Blueprint $table) {
            $table->foreignId('merged_into_album_id')->nullable()->constrained('albums')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('albums',fn (Blueprint $table)=>$table->dropConstrainedForeignId('merged_into_album_id'));
    }
};
