<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {Schema::create('outbound_clicks',function(Blueprint $t){
        $t->id();$t->foreignId('store_id')->constrained()->cascadeOnDelete();$t->foreignId('offer_id')->nullable()->constrained()->nullOnDelete();
        $t->string('product_title');$t->string('format',10);$t->dateTime('clicked_at');$t->text('ip')->nullable();$t->string('masked_ip',50)->nullable();
        $t->string('source',253);$t->string('landing_path',1000)->nullable();$t->string('page_path',1000)->nullable();
        $t->string('campaign',80)->nullable();$t->string('medium',80)->nullable();$t->string('device',20);$t->string('browser',30);$t->string('os',30);
        $t->index(['store_id','clicked_at']);$t->index('clicked_at');
    });}
    public function down(): void {Schema::dropIfExists('outbound_clicks');}
};
