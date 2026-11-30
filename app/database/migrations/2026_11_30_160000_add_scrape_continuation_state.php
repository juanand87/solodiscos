<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {Schema::table('scrape_runs',fn(Blueprint $table)=>$table->json('continuation_state')->nullable());}
    public function down():void {Schema::table('scrape_runs',fn(Blueprint $table)=>$table->dropColumn('continuation_state'));}
};
