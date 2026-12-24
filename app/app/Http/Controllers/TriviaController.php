<?php

namespace App\Http\Controllers;

use App\Models\CustomerAccount;
use App\Services\{GameScoring,MonthlyGameRanking};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB};

class TriviaController extends Controller
{
    private const DAILY_LIMIT = 3;
    private const TIMEZONE = 'America/Santiago';

    public function index(MonthlyGameRanking $rankings)
    {
        $player = Auth::guard('customer')->user();
        $ranking = $rankings->standings('trivia',MonthlyGameRanking::month())->paginate(10,['*'],'ranking')->fragment('game-ranking');

        return view('games.trivia',compact('player','ranking'));
    }

    public function question()
    {
        $player = Auth::guard('customer')->user();
        abort_unless($player,401);

        return DB::transaction(function () use ($player) {
            CustomerAccount::whereKey($player->id)->lockForUpdate()->firstOrFail();
            $today = now(self::TIMEZONE)->toDateString();
            $answers = DB::table('trivia_answers')->where('customer_account_id',$player->id)->where('played_on',$today);
            $attempt = (clone $answers)->whereNull('points')->first();
            $score = (int)(clone $answers)->sum('points');
            if (!$attempt) {
                $used = (clone $answers)->count();
                if ($used >= self::DAILY_LIMIT) return response()->json(['finished'=>true,'score'=>$score]);
                $seen = DB::table('trivia_answers')->where('customer_account_id',$player->id)->select('trivia_question_id');
                $question = DB::table('trivia_questions')->whereNotIn('id',$seen)->inRandomOrder()->first();
                if (!$question) {
                    $todayQuestions = (clone $answers)->select('trivia_question_id');
                    $question = DB::table('trivia_questions')->whereNotIn('id',$todayQuestions)->inRandomOrder()->first();
                }
                if (!$question) return response()->json(['message'=>'La trivia se está preparando. Vuelve a intentarlo más tarde.'],422);

                $deadline = microtime(true)+GameScoring::TRIVIA_SECONDS;
                $slot = $used+1;
                $id = DB::table('trivia_answers')->insertGetId(['customer_account_id'=>$player->id,'trivia_question_id'=>$question->id,
                    'played_on'=>$today,'slot'=>$slot,'deadline'=>$deadline]);
            } else {
                $question = DB::table('trivia_questions')->find($attempt->trivia_question_id);
                $deadline = (float)$attempt->deadline;
                $slot = $attempt->slot;
                $id = $attempt->id;
            }

            return response()->json(['id'=>$id,'index'=>$slot,'score'=>$score,'question'=>$question->question,
                'options'=>json_decode($question->options,true,512,JSON_THROW_ON_ERROR),'seconds'=>max(0,$deadline-microtime(true))]);
        });
    }

    public function answer(Request $request, MonthlyGameRanking $rankings)
    {
        $player = Auth::guard('customer')->user();
        abort_unless($player,401);
        $data = $request->validate(['id'=>'required|integer','choice'=>'nullable|integer|between:0,2']);
        $receivedAt = microtime(true);

        return DB::transaction(function () use ($player,$data,$receivedAt,$rankings) {
            CustomerAccount::whereKey($player->id)->lockForUpdate()->firstOrFail();
            $answers = DB::table('trivia_answers')->where('customer_account_id',$player->id);
            $attempt = (clone $answers)->where('id',$data['id'])->lockForUpdate()->first();
            abort_unless($attempt,404);
            $question = DB::table('trivia_questions')->find($attempt->trivia_question_id);
            $choice = $data['choice'] ?? null;
            $day = (clone $answers)->where('played_on',$attempt->played_on);
            $score = (int)$day->sum('points');
            $earned = (int)$attempt->points;
            if ($attempt->points === null) {
                if ($choice !== null && $receivedAt <= (float)$attempt->deadline+GameScoring::NETWORK_GRACE) {
                    $earned = (int)$choice === (int)$question->correct_index
                        ? GameScoring::points((float)$attempt->deadline,GameScoring::TRIVIA_SECONDS,$receivedAt) : GameScoring::WRONG_ANSWER;
                }
                $updated = max(0,$score+$earned);
                (clone $answers)->where('id',$attempt->id)->update(['points'=>$updated-$score,'choice'=>$choice]);
                $rankings->update($player,'trivia',$earned);
                $score = $updated;
            }

            return response()->json(['earned'=>$earned,'correctIndex'=>(int)$question->correct_index,'score'=>$score]);
        });
    }
}
