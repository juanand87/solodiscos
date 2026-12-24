<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('game_monthly_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_account_id')->constrained()->cascadeOnDelete();
            $table->string('game',12);
            $table->date('month');
            $table->unsignedInteger('points')->default(0);
            $table->unsignedInteger('position')->nullable();
            $table->unique(['game','month','customer_account_id'],'game_month_player_unique');
            $table->index(['game','month','points']);
        });
        Schema::create('cover_ranking_events', function (Blueprint $table) {
            $table->char('event',32)->primary();
            $table->foreignId('customer_account_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->index('month');
        });
        Schema::table('trivia_answers', fn (Blueprint $table) => $table->smallInteger('points')->nullable()->change());
        DB::table('cover_game_scores')->whereNotNull('points')->chunkById(200,function ($scores) {
            $rows = $scores->map(fn ($score) => [
                'customer_account_id'=>$score->customer_account_id,'game'=>'covers','points'=>$score->points,
                'month'=>Carbon::parse($score->updated_at)->tz('America/Santiago')->startOfMonth()->toDateString(),
            ]);
            DB::table('game_monthly_scores')->insert($rows->all());
        },'customer_account_id');
        DB::table('trivia_answers')->whereNotNull('points')->where('points','>',0)
            ->selectRaw("customer_account_id, SUBSTR(played_on,1,7) AS period, SUM(points) AS total")
            ->groupBy('customer_account_id',DB::raw('SUBSTR(played_on,1,7)'))->orderBy('customer_account_id')->orderBy('period')
            ->chunk(200,function ($scores) {
                DB::table('game_monthly_scores')->insert($scores->map(fn ($score) => [
                    'customer_account_id'=>$score->customer_account_id,'game'=>'trivia','points'=>$score->total,'month'=>$score->period.'-01',
                ])->all());
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('cover_ranking_events');
        Schema::dropIfExists('game_monthly_scores');
        DB::table('trivia_answers')->where('points','<',0)->update(['points'=>0]);
        Schema::table('trivia_answers', fn (Blueprint $table) => $table->unsignedSmallInteger('points')->nullable()->change());
    }
};
