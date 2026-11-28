<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('stores',function(Blueprint $t){
            $t->boolean('portal_limited')->default(false);
            $t->unsignedTinyInteger('catalog_visibility_percent')->default(100);
        });
    }
    public function down(): void {Schema::table('stores',fn(Blueprint $t)=>$t->dropColumn(['portal_limited','catalog_visibility_percent']));}
};
