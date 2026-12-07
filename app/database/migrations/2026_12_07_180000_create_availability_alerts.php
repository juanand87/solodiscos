<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {Schema::create('availability_alerts',function(Blueprint $t){
        $t->id();$t->foreignId('album_id')->constrained()->cascadeOnDelete();$t->string('format',10);
        $t->text('email');$t->string('email_hash',64);$t->timestamp('consented_at');$t->timestamp('confirmed_at')->nullable();
        $t->timestamp('notified_at')->nullable();$t->timestamp('cancelled_at')->nullable();$t->timestamps();
        $t->unique(['album_id','format','email_hash']);
    });}
    public function down(): void {Schema::dropIfExists('availability_alerts');}
};
