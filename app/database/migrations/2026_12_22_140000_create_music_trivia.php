<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('cover_game_scores', fn (Blueprint $table) => $table->unsignedSmallInteger('points')->nullable()->index());
        Schema::create('trivia_questions', function (Blueprint $table) {
            $table->id();
            $table->string('question',500);
            $table->json('options');
            $table->unsignedTinyInteger('correct_index');
        });
        Schema::create('trivia_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trivia_question_id')->constrained();
            $table->date('played_on');
            $table->unsignedTinyInteger('slot');
            $table->decimal('deadline',16,6);
            $table->unsignedSmallInteger('points')->nullable();
            $table->unsignedTinyInteger('choice')->nullable();
            $table->unique(['customer_account_id','played_on','slot']);
            $table->index(['customer_account_id','trivia_question_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trivia_answers');
        Schema::dropIfExists('trivia_questions');
        Schema::table('cover_game_scores', function (Blueprint $table) {
            $table->dropIndex(['points']);
            $table->dropColumn('points');
        });
    }
};
