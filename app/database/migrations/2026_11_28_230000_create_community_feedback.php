<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('community_feedback',function(Blueprint $t){
            $t->id();$t->string('response_hash',64)->unique();
            $t->unsignedTinyInteger('rating');$t->text('comment');
            $t->string('status',16)->default('pending')->index();$t->timestamps();
        });
        Schema::create('newsletter_subscribers',function(Blueprint $t){
            $t->id();$t->string('email_hash',64)->unique();$t->text('email');
            $t->timestamp('consented_at');$t->string('consent_version',20);$t->timestamp('unsubscribed_at')->nullable()->index();$t->timestamps();
        });
    }
    public function down(): void {Schema::dropIfExists('newsletter_subscribers');Schema::dropIfExists('community_feedback');}
};
