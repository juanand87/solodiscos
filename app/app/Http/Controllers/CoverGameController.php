<?php

namespace App\Http\Controllers;

use App\Models\{CustomerAccount,CoverFingerprint,Offer};
use App\Services\{AlbumUrl,GameCoverFilter,GameScoring,MonthlyGameRanking,StoreClient};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,Cache,Hash};
use Illuminate\Support\Str;

class CoverGameController extends Controller
{
    public function index(MonthlyGameRanking $rankings)
    {
        $player = Auth::guard('customer')->user();
        $month = MonthlyGameRanking::month();
        $ranking = $rankings->standings('covers',$month)->paginate(10,['*'],'ranking')->fragment('game-ranking');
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
            ->unique('image')->unique(fn ($offer) => mb_strtolower($offer->album->artist.'|'.$offer->album->title));
        $known = Cache::many($records->map(fn ($offer) => $this->imageKey($offer->image))->all());

        return $records->reject(fn ($offer) => ($known[$this->imageKey($offer->image)] ?? null) === false)
            ->shuffle()->sortByDesc(fn ($offer) => filled($known[$this->imageKey($offer->image)] ?? null))
            ->values()->map(fn ($offer) => [
                'artist'=>$offer->album->artist,
                'title'=>$offer->album->title,
                'image'=>$offer->image,
                'url'=>AlbumUrl::route([$offer->album,$offer->format]),
            ]);

    }

    public function start(Request $request)
    {
        $records = $this->records();
        abort_if($records->count()<3,422,'Estamos preparando más portadas.');
        $rounds = $records->take(10)->map(function ($record) use ($records) {
            $choices = $records->reject(fn ($other) => $other === $record)->shuffle()->take(2)->push($record)->shuffle()->values();
            return ['record'=>$record,'choices'=>$choices->all(),'correct'=>$choices->search($record)];
        })->all();
        $request->session()->put('cover_game',['rounds'=>$rounds,'reserves'=>$records->slice(10,15)->values()->all(),
            'index'=>0,'score'=>0,'points'=>0,'answered'=>false,'finished'=>false]);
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
        // Bound the number of remote downloads in a single request on shared hosting.
        for ($attempt=0; !$masked && $attempt<2 && !empty($game['reserves']); $attempt++) {
            $replacement = array_pop($game['reserves']);
            if (in_array($replacement,$round['choices'],true)) continue;
            $round['record'] = $round['choices'][$round['correct']] = $replacement;
            $game['rounds'][$game['index']] = $round;
            $masked = $this->masked($replacement['image'],$client);
        }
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

    public function answer(Request $request, MonthlyGameRanking $rankings)
    {
        $data = $request->validate(['token'=>'required|string','choice'=>'nullable|integer|between:0,2']);
        $game = $this->activeQuestion($request);
        abort_unless(isset($game['deadline']),409);
        $round = $game['rounds'][$game['index']];
        $choice = $data['choice'] ?? null;
        $receivedAt = microtime(true);
        $earned = 0;
        if ($choice !== null && $receivedAt <= $game['deadline']+GameScoring::NETWORK_GRACE) {
            $earned = (int)$choice === $round['correct']
                ? GameScoring::points($game['deadline'],GameScoring::COVER_SECONDS,$receivedAt) : GameScoring::WRONG_ANSWER;
        }
        if ($earned > 0) $game['score']++;
        $game['points'] = max(0,($game['points']??0)+$earned);
        if ($player = Auth::guard('customer')->user()) {
            $rankings->update($player,'covers',$earned,$game['token']);
        } else {
            $game['guest_events'][$game['token']] = ['delta'=>$earned,'month'=>MonthlyGameRanking::month()];
        }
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

    private function imageKey(string $url): string
    {
        return 'games:masked:v2:'.hash('sha256',$url);
    }

    private function masked(string $url, StoreClient $client): ?string
    {
        $masked = Cache::remember($this->imageKey($url), now()->addDay(), function () use ($url,$client) {
            try {
                $cover = CoverFingerprint::where('url_hash',hash('sha256',$url))->where('status','ready')->first();
                $thumbnail = $cover && $cover->width && $cover->height && is_file($cover->thumbnailPath());
                $bytes = $thumbnail ? file_get_contents($cover->thumbnailPath()) : $client->imageBytes($url);
                $original = @imagecreatefromstring($bytes);
                if (!$original) return null;
                if (!app(GameCoverFilter::class)->accepts($original,$thumbnail ? $cover->width : imagesx($original),
                    $thumbnail ? $cover->height : imagesy($original))) {
                    imagedestroy($original);
                    return false;
                }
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
        return $masked ?: null;
    }

    public function account(Request $request, MonthlyGameRanking $rankings)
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
        $events = $request->session()->get('cover_game.guest_events',[]);
        foreach ($events as $event=>$data) {
            if ($data['month'] === MonthlyGameRanking::month()) $rankings->update($guard->user(),'covers',$data['delta'],$event);
        }
        $request->session()->forget('cover_game.guest_events');
        return redirect()->route($request->input('return_to') === 'trivia' ? 'games.trivia' : 'games.covers');
    }

    public function logout(Request $request)
    {
        Auth::guard('customer')->logout();
        $request->session()->forget('cover_game');
        $request->session()->regenerate();
        return redirect()->route('games.covers');
    }
}
