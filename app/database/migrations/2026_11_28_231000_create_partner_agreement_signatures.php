<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('partner_agreement_signatures',function(Blueprint $t){
            $t->id();$t->foreignId('store_id')->constrained();$t->foreignId('store_account_id')->constrained();
            $t->string('representative_name');$t->string('representative_rut',12);$t->string('business_name');$t->string('business_rut',12);
            $t->string('email');$t->string('version',40);$t->longText('agreement_snapshot');$t->string('agreement_hash',64);
            $t->string('receipt_hash',64);$t->string('nonce_hash',64)->unique();$t->dateTime('signed_at');$t->timestamps();
            $t->index(['store_id','signed_at']);
        });
    }
    public function down(): void {Schema::dropIfExists('partner_agreement_signatures');}
};
