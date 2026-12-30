<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Cache,Schema};

return new class extends Migration {
    public function up(): void
    {
        // Manual credits belong to the comparison, even before a Discogs match exists.
        Schema::create('album_artist_links', function (Blueprint $table) {
            $table->foreignId('album_id')->constrained('albums')->cascadeOnDelete();
            $table->foreignId('artist_id')->constrained('catalog_artists');
            $table->unsignedSmallInteger('position');
            $table->primary(['album_id','artist_id']);
        });
        Cache::forget('seo:discovery:artists:v3');
    }

    public function down(): void
    {
        Schema::dropIfExists('album_artist_links');
        Cache::forget('seo:discovery:artists:v3');
    }
};
