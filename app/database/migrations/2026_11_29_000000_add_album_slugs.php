<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
use App\Models\Album;

return new class extends Migration {
    public function up(): void {
        // Resume safely if a previous run stopped during the backfill.
        if(!Schema::hasColumn('albums','slug'))Schema::table('albums',function(Blueprint $table){$table->string('slug',191)->nullable()->unique();});
        Album::whereNull('slug')->orderBy('id')->chunkById(500,function($albums){
            DB::transaction(function()use($albums){foreach($albums as $album)$album->ensureSlug();});
        });
        \Illuminate\Support\Facades\Cache::forget('seo:sitemap:count');
    }
    public function down(): void {
        Schema::table('albums',function(Blueprint $table){$table->dropUnique(['slug']);$table->dropColumn('slug');});
    }
};
