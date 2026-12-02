<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::table('discogs_runs',fn(Blueprint $t)=>$t->json('options')->nullable());
        Schema::table('discogs_run_items',function(Blueprint $t){$t->json('result')->nullable();$t->timestamp('finished_at')->nullable();});
    }
    public function down():void {
        Schema::table('discogs_run_items',fn(Blueprint $t)=>$t->dropColumn(['result','finished_at']));
        Schema::table('discogs_runs',fn(Blueprint $t)=>$t->dropColumn('options'));
    }
};
