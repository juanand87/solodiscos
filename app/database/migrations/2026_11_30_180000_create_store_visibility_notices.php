<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::table('stores',fn(Blueprint $t)=>$t->string('contact_email',254)->nullable());
        Schema::create('store_visibility_notices',function(Blueprint $t){
            $t->id();$t->foreignId('store_id')->constrained()->cascadeOnDelete();$t->string('recipient',254)->nullable();
            $t->unsignedTinyInteger('visibility_percent');$t->json('snapshot');$t->string('status',20)->default('pending');
            $t->unsignedInteger('attempts')->default(0);$t->string('last_error',500)->nullable();$t->timestamp('sent_at')->nullable();$t->timestamps();
            $t->index(['store_id','status']);
        });
    }
    public function down():void {Schema::dropIfExists('store_visibility_notices');Schema::table('stores',fn(Blueprint $t)=>$t->dropColumn('contact_email'));}
};
