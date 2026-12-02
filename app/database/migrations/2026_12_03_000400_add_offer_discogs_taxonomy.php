<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {Schema::table('offers',function(Blueprint $t){$t->json('discogs_genres')->nullable();$t->json('discogs_styles')->nullable();$t->string('discogs_taxonomy_status',32)->nullable()->index();$t->timestamp('discogs_taxonomy_checked_at')->nullable();});}
    public function down():void {Schema::table('offers',function(Blueprint $t){$t->dropIndex(['discogs_taxonomy_status']);$t->dropColumn(['discogs_genres','discogs_styles','discogs_taxonomy_status','discogs_taxonomy_checked_at']);});}
};
