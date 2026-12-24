<?php

namespace App\Http\Controllers;

use App\Models\{CustomerAccount,CoverFingerprint,Offer};
use App\Services\{AlbumUrl,GameScoring,StoreClient};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,Cache,DB,Hash};
use Illuminate\Support\Str;

class CoverGameController extends Controller
{
    public function index()
    {
        $player = Auth::guard('customer')->user();
        $ranking = DB::table('cover_game_scores')->join('customer_accounts','customer_accounts.id','=','cover_game_scores.customer_account_id')
            ->whereNotNull('points')->orderByDesc('points')->orderBy('cover_game_scores.updated_at')->limit(20)
            ->get(['customer_accounts.name','cover_game_scores.points']);
        $finished = session('cover_game.finished') ? session('cover_game.points') : null;
        $finishedCorrect = session('cover_game.score',0);
        $finishedTotal = count(session('cover_game.rounds',[]));
        return view('games.covers',compact('player','ranking','finished','finishedTotal','finishedCorrect'));
    }

    private function records()
    {
        $ids = Cache::remember('games:cover-pool:v1', 300, function () {
            return Offer::available()->whereNotNull('image')->where('image','!=','')
                ->selectRaw('MIN(id) AS cover_id')->groupBy('album_id')
                ->orderByRaw('COUNT(DISTINCT store_id) DESC')->limit(100)->pluck('cover_id')->all();
        });

        $records = Offer::available()->whereIn('id',$ids)
            ->with('album:id,artist,title,slug')->get(['id','album_id','image','format'])
            ->filter(fn ($offer) => $offer->album && filter_var($offer->image,FILTER_VALIDATE_URL)
                && in_array(parse_url($offer->image,PHP_URL_SCHEME),['https','http'],true)
                && !preg_match('/placeholder|no[-_]?image|no[-_]?cover|default[-_]?cover/i',$offer->image))
            ->unique('image')->unique(fn ($offer) => mb_strtolower($offer->album->artist.'|'.$offer->album->title))
            ->shuffle()->values()->map(fn ($offer) => [
                'artist'=>$offer->album->artist,
                'title'=>$offer->album->title,
                'image'=>$offer->image,
                'url'=>AlbumUrl::route([$offer->album,$offer->format]),
            ]);

        return $records;
    }

    public function start(Request $request)
    {
        $records = $this->records();
        abort_if($records->count()<3,422,'Estamos preparando más portadas.');
        $rounds = $records->take(10)->map(function ($record) use ($records) {
            $choices = $records->reject(fn ($other) => $other === $record)->shuffle()->take(2)->push($record)->shuffle()->values();
            return ['record'=>$record,'choices'=>$choices->all(),'correct'=>$choices->search($record)];
        })->all();
        $request->session()->put('cover_game',['rounds'=>$rounds,'index'=>0,'score'=>0,'points'=>0,'answered'=>false,'finished'=>false]);
        return response()->json(['total'=>count($rounds)]);
    }

    public function question(Request $request, StoreClient $client)
    {
        $game = $request->session()->get('cover_game');
        abort_unless($game && !$game['finished'],409,'Inicia una partida.');
        if ($game['answered']) {
            $game['index']++;
            $game['answered'] = false;
            unset($game['token'],$game['deadline']);
        }
        if ($game['index'] >= count($game['rounds'])) {
            $game['finished'] = true;
            $request->session()->put('cover_game',$game);
            return response()->json(['finished'=>true,'score'=>$game['points']??0,'correct'=>$game['score'],'total'=>count($game['rounds'])]);
        }
        $round = $game['rounds'][$game['index']];
        $masked = $this->masked($round['record']['image'],$client);
        if (!$masked) {
            $game['answered'] = true;
            $request->session()->put('cover_game',$game);
            return response()->json(['unavailable'=>true,'index'=>$game['index']+1,'total'=>count($game['rounds']),'score'=>$game['points']??0]);
        }
        $game['token'] ??= Str::random(32);
        $request->session()->put('cover_game',$game);
        return response()->json(['token'=>$game['token'],'image'=>$masked,'index'=>$game['index']+1,
            'total'=>count($game['rounds']),'score'=>$game['points']??0,
            'choices'=>array_map(fn ($choice)=>['title'=>$choice['title'],'artist'=>$choice['artist']],$round['choices'])]);
    }

    public function begin(Request $request)
    {
        $game = $this->activeQuestion($request);
        $game['deadline'] ??= microtime(true)+GameScoring::COVER_SECONDS;
        $request->session()->put('cover_game',$game);
        return response()->json(['seconds'=>max(0,$game['deadline']-microtime(true))]);
    }

    public function answer(Request $request)
    {
        $data = $request->validate(['token'=>'required|string','choice'=>'nullable|integer|between:0,2']);
        $game = $this->activeQuestion($request);
        abort_unless(isset($game['deadline']),409);
        $round = $game['rounds'][$game['index']];
        $choice = $data['choice'] ?? null;
        $earned = $choice !== null && (int)$choice === $round['correct']
            ? GameScoring::points($game['deadline'],GameScoring::COVER_SECONDS,microtime(true)) : 0;
        if ($earned) $game['score']++;
        $game['points'] = ($game['points']??0)+$earned;
        $game['answered'] = true;
        $request->session()->put('cover_game',$game);
        return response()->json(['correct'=>$earned>0,'correctIndex'=>$round['correct'],'record'=>$round['record'],'score'=>$game['points'],'earned'=>$earned]);
    }

    private function activeQuestion(Request $request): array
    {
        $game = $request->session()->get('cover_game');
        abort_unless($game && !$game['finished'] && !$game['answered'] && isset($game['token'])
            && is_string($request->input('token')) && hash_equals($game['token'],$request->input('token')),409);
        return $game;
    }

    private function masked(string $url, StoreClient $client): ?string
    {
        return Cache::remember('games:masked:v1:'.hash('sha256',$url), now()->addDay(), function () use ($url,$client) {
            try {
                $cover = CoverFingerprint::where('url_hash',hash('sha256',$url))->where('status','ready')->first();
                $bytes = $cover && is_file($cover->thumbnailPath()) ? file_get_contents($cover->thumbnailPath()) : $client->imageBytes($url);
                $original = @imagecreatefromstring($bytes);
                if (!$original) return null;
                $small = imagecreatetruecolor(18,18);
                imagecopyresampled($small,$original,0,0,0,0,18,18,imagesx($original),imagesy($original));
                imagedestroy($original);
                ob_start();
                imagejpeg($small,null,80);
                $masked = ob_get_clean();
                imagedestroy($small);
                return 'data:image/jpeg;base64,'.base64_encode($masked);
            } catch (\Throwable $error) {
                return null;
            }
        });
    }

    public function account(Request $request)
    {
        $data = $request->validate(['email'=>'required|email|max:255','password'=>'required|string|max:128','mode'=>'required|in:login,register']);
        $email = strtolower($data['email']);
        $guard = Auth::guard('customer');
        if ($data['mode'] === 'register') {
            $request->validate(['name'=>'required|string|max:60','password'=>'required|string|min:8|max:128|confirmed']);
            if (CustomerAccount::where('email',$email)->exists()) return back()->withErrors(['email'=>'Ya existe una cuenta con ese correo.']);
            $player = CustomerAccount::create(['name'=>$request->name,'email'=>$email,'password'=>Hash::make($data['password'])]);
            $guard->login($player);
        } elseif (!$guard->attempt(['email'=>$email,'password'=>$data['password']])) {
            return back()->withErrors(['email'=>'Correo o contraseña incorrectos.']);
        }
        $request->session()->regenerate();
        return redirect()->route($request->input('return_to') === 'trivia' ? 'games.trivia' : 'games.covers');
    }

    public function save(Request $request)
    {
        $player = Auth::guard('customer')->user();
        abort_unless($player && $request->session()->get('cover_game.finished'),403);
        $score = (int)$request->session()->get('cover_game.score');
        $points = $request->session()->get('cover_game.points');
        abort_if($points === null,422,'Juega una nueva partida para guardar los puntos.');
        abort_unless(count($request->session()->get('cover_game.rounds',[])) === 10,422,'El ranking requiere una partida de diez preguntas.');
        DB::transaction(function () use ($player,$score,$points) {
            CustomerAccount::whereKey($player->id)->lockForUpdate()->firstOrFail();
            $row = DB::table('cover_game_scores')->where('customer_account_id',$player->id);
            $previous = $row->first();
            if (!$previous) $row->insert(['customer_account_id'=>$player->id,'score'=>$score,'points'=>$points,'created_at'=>now(),'updated_at'=>now()]);
            elseif ($previous->points === null || $points > $previous->points) $row->update(['score'=>$score,'points'=>$points,'updated_at'=>now()]);
        });
        return redirect()->route('games.covers')->with('status','Tu puntaje quedó registrado en el ranking.');
    }

    public function logout(Request $request)
    {
        Auth::guard('customer')->logout();
        $request->session()->regenerate();
        return redirect()->route('games.covers');
    }
}
