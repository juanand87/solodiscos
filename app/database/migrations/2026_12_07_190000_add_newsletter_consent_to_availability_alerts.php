<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::table('availability_alerts',fn(Blueprint $t)=>$t->timestamp('newsletter_requested_at')->nullable());
        Schema::table('offer_events',fn(Blueprint $t)=>$t->index(['type','offer_id','occurred_at'],'offer_events_restock_index'));
    }
    public function down():void {
        Schema::table('offer_events',fn(Blueprint $t)=>$t->dropIndex('offer_events_restock_index'));
        Schema::table('availability_alerts',fn(Blueprint $t)=>$t->dropColumn('newsletter_requested_at'));
    }
};
