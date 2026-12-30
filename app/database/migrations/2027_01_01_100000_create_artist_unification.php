<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('artist_unification_runs', function (Blueprint $table) {
            $table->id();
            $table->boolean('enabled')->default(true);
            $table->string('phase',20)->default('catalog');
            $table->unsignedBigInteger('last_id')->default(0);
            $table->unsignedBigInteger('max_id');
            $table->unsignedInteger('total');
            $table->unsignedInteger('processed')->default(0);
            $table->unsignedInteger('changed')->default(0);
            $table->timestamps();
        });
        Schema::create('artist_name_rules', function (Blueprint $table) {
            $table->id();
            $table->char('name_hash',64)->unique();
            $table->string('name');
            $table->string('prefix',4);
            $table->string('suffix',4);
            $table->unsignedSmallInteger('size');
            $table->unsignedBigInteger('target_id')->nullable()->index();
            $table->unsignedBigInteger('run_id')->index();
            $table->index(['prefix','size']);
            $table->index(['suffix','size']);
        });
        Schema::create('artist_name_reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('left_id');
            $table->unsignedBigInteger('right_id');
            $table->string('status',16)->default('pending')->index();
            $table->unsignedBigInteger('chosen_id')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamps();
            $table->unique(['left_id','right_id']);
        });
        Schema::table('albums', function (Blueprint $table) {
            $table->string('original_artist')->nullable();
            $table->unsignedBigInteger('artist_rule_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        DB::table('albums')->whereNotNull('original_artist')->update(['artist'=>DB::raw('original_artist')]);
        Schema::table('albums', function (Blueprint $table) {
            $table->dropIndex(['artist_rule_id']);
            $table->dropColumn(['original_artist','artist_rule_id']);
        });
        Schema::dropIfExists('artist_name_reviews');
        Schema::dropIfExists('artist_name_rules');
        Schema::dropIfExists('artist_unification_runs');
    }
};
