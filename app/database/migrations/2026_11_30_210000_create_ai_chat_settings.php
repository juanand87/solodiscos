<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::create('ai_chat_settings',function(Blueprint $t){$t->id();$t->boolean('enabled')->default(false);$t->text('api_key')->nullable();$t->unsignedInteger('monthly_budget_cents')->default(1000);$t->unsignedInteger('daily_limit')->default(100);$t->timestamps();});
        Schema::create('ai_chat_usage',function(Blueprint $t){$t->date('day')->primary();$t->unsignedInteger('requests')->default(0);$t->unsignedBigInteger('cost_micro')->default(0);$t->timestamps();});
    }
    public function down():void {Schema::dropIfExists('ai_chat_usage');Schema::dropIfExists('ai_chat_settings');}
};
