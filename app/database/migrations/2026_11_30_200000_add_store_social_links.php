<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {Schema::table('stores',function(Blueprint $t){foreach(['instagram','facebook','tiktok','youtube'] as $network)$t->string($network.'_url',2000)->nullable();});}
    public function down():void {Schema::table('stores',fn(Blueprint $t)=>$t->dropColumn(['instagram_url','facebook_url','tiktok_url','youtube_url']));}
};
