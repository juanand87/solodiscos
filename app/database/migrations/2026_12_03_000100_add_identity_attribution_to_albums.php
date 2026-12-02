<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {Schema::table('albums',fn(Blueprint $t)=>$t->string('identity_source_url',500)->nullable());}
    public function down():void {Schema::table('albums',fn(Blueprint $t)=>$t->dropColumn('identity_source_url'));}
};
