<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {Schema::create('store_discogs_usage',function(Blueprint $t){
        $t->id();$t->foreignId('store_id')->constrained()->cascadeOnDelete();$t->uuid('installation_id');$t->date('day');$t->unsignedBigInteger('total');$t->timestamps();
        $t->unique(['store_id','installation_id','day'],'store_discogs_usage_identity');$t->index(['store_id','day']);
    });}
    public function down():void {Schema::dropIfExists('store_discogs_usage');}
};
