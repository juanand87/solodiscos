<?php

namespace App\Http\Controllers;

use App\Models\Album;
use App\Services\{AlbumArtists,ArtistMaintenance,ArtistUnification,CatalogStatistics,CoverScanPlanner};
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class ArtistMaintenanceController extends Controller
{
    public function index(Request $request, ArtistMaintenance $maintenance)
    {
        $data = $request->validate([
            'q'=>'nullable|string|max:150',
            'per_page'=>'nullable|in:50,100,250,all',
        ]);
        $perPage = $data['per_page'] ?? '50';
        $query = $this->directory($maintenance, $data['q'] ?? null);

        $artists = $perPage === 'all'
            ? $query->cursor()
            : $query->paginate((int)$perPage)->withQueryString();

        return view('artist-maintenance.index', compact('artists','perPage'));
    }

    public function export(Request $request, ArtistMaintenance $maintenance)
    {
        $data = $request->validate(['q'=>'nullable|string|max:150']);
        $query = $this->directory($maintenance, $data['q'] ?? null);

        return response()->streamDownload(function () use ($query) {
            $file = fopen('php://output','w');
            try {
                fwrite($file,"\xEF\xBB\xBF");
                fputcsv($file,['Artista','Discos'],';','"','');
                foreach ($query->cursor() as $artist) {
                    fputcsv($file,[CatalogStatistics::csvCell($artist->artist),$artist->albums],';','"','');
                }
            } finally {
                fclose($file);
            }
        }, 'solodiscos-artistas-'.now()->toDateString().'.csv', ['Content-Type'=>'text/csv; charset=UTF-8']);
    }

    private function directory(ArtistMaintenance $maintenance, ?string $search): Builder
    {
        $query = $maintenance->directory();
        if (filled($search)) {
            $pattern = '%'.mb_strtolower(trim($search)).'%';
            $query->where(fn ($q)=>$q->whereRaw('LOWER(COALESCE(credits.artist,albums.artist)) LIKE ?',[$pattern])
                ->orWhereIn(DB::raw('COALESCE(credits.artist,albums.artist)'),DB::table('albums')
                    ->whereRaw('LOWER(original_artist) LIKE ?',[$pattern])->select('artist')));
        }

        return $query;
    }

    public function albums(Request $request)
    {
        $data = $request->validate(['artist'=>'nullable|string|max:255','q'=>'nullable|string|max:255']);
        $query = Album::whereNull('merged_into_album_id')
            ->whereIn('id',CoverScanPlanner::catalogueOffers()->select('album_id'));
        if (filled($data['artist'] ?? null)) {
            $query->whereIn('id',AlbumArtists::idsFor([$data['artist']]));
        }
        if (filled($data['q'] ?? null)) {
            $term = '%'.trim($data['q']).'%';
            $query->where(fn($q)=>$q->where('title','like',$term)->orWhere('artist','like',$term)
                ->orWhere('original_artist','like',$term)->orWhereIn('id',AlbumArtists::matching($term)));
        }
        $albums = $query->orderBy('title')->orderBy('id')->paginate(20)->withQueryString();
        $credits = AlbumArtists::names($albums->getCollection()->modelKeys());
        return view('artist-maintenance.albums',compact('albums','credits'));
    }

    public function credits(Album $album)
    {
        abort_if($album->merged_into_album_id,404);
        $artists = AlbumArtists::names([$album->id])[$album->id] ?? [$album->artist];
        $manual = DB::table('album_artist_links')->where('album_id',$album->id)->exists();
        return view('artist-maintenance.credits',compact('album','artists','manual'));
    }

    public function saveCredits(Request $request, Album $album)
    {
        $data = $request->validate([
            'action'=>'required|in:save,reset',
            'artists'=>'exclude_if:action,reset|required|array|list|max:100',
            'artists.*'=>'nullable|string|max:255',
        ]);
        if ($data['action']==='reset') {
            AlbumArtists::reset($album);
        } else {
            AlbumArtists::save($album,$data['artists']);
        }

        return back()->with('status',$data['action']==='reset'?'Créditos originales restaurados.':'Artistas guardados para este disco.');
    }

    public function unification(Request $request, ArtistUnification $unifier)
    {
        $filters = $request->validate(['q'=>'nullable|string|max:150','status'=>'nullable|in:pending,accepted,distinct,automatic']);
        $run = $unifier->current();
        $status = $filters['status'] ?? 'pending';
        $counts = DB::table('artist_name_reviews')->select('status')->selectRaw('COUNT(*) AS amount')
            ->groupBy('status')->pluck('amount','status');
        if ($status==='automatic') {
            $binary = DB::getDriverName()==='mysql' ? 'BINARY original_artist' : 'original_artist';
            $changes = DB::table('albums')->whereNotNull('original_artist')->whereRaw("$binary <> artist")
                ->whereNotIn('artist_rule_id',DB::table('artist_name_reviews')->where('status','accepted')
                    ->whereNotNull('chosen_id')->select('chosen_id'))
                ->select('artist')->selectRaw("$binary AS variant, COUNT(*) AS total")
                ->groupBy('artist',DB::raw($binary));
            if (filled($filters['q']??null)) {
                $search = '%'.trim($filters['q']).'%';
                $changes->where(fn ($q)=>$q->where('artist','like',$search)->orWhere('original_artist','like',$search));
            }
            $changes=$changes->orderBy('artist')->orderBy('variant')->paginate(40)->withQueryString();
            return view('artist-maintenance.unify',compact('changes','run','status','counts'));
        }
        $query = DB::table('artist_name_reviews as r')
            ->join('artist_name_rules as l','l.id','=','r.left_id')
            ->join('artist_name_rules as t','t.id','=','r.right_id')
            ->select('r.id','r.chosen_id','r.left_id','r.right_id','l.name as first','t.name as second')
            ->where('r.status',$status);
        if (filled($filters['q']??null)) {
            $search = '%'.trim($filters['q']).'%';
            $query->where(fn ($q)=>$q->where('l.name','like',$search)->orWhere('t.name','like',$search));
        }
        $reviews = $query->orderBy('r.id')->paginate(20)->withQueryString();
        $ids = $reviews->pluck('left_id')->merge($reviews->pluck('right_id'));
        $examples = DB::table('albums')->whereIn('artist_rule_id',$ids)->whereNull('merged_into_album_id')
            ->select('artist_rule_id')->selectRaw('COUNT(*) AS total, MIN(title) AS title')
            ->groupBy('artist_rule_id')->get()->keyBy('artist_rule_id');
        return view('artist-maintenance.unify',compact('reviews','run','status','examples','counts'));
    }

    public function unificationControl(Request $request, string $action, ArtistUnification $unifier)
    {
        $data = $request->validate(['run_id'=>'required|integer|min:0']);
        $id = (int)$data['run_id'];
        if ($action==='batch') {
            $unifier->tick($id);
        } else {
            $unifier->control($action,$id);
        }

        return response()->json($unifier->current())->header('Cache-Control','no-store, private');
    }

    public function decide(Request $request, int $id, ArtistUnification $unifier)
    {
        $data = $request->validate(['choice'=>'required|in:left,right,distinct']);
        $unifier->decide($id,$data['choice'],(int)$request->user()->id);
        return back()->with('status',$data['choice']==='distinct'?'Se guardó que son artistas distintos.':'Artistas unificados. Se guardó el nombre para próximas importaciones.');
    }

    public function biographies(Request $request, ArtistMaintenance $maintenance)
    {
        $data = $request->validate(['status'=>'nullable|in:pending,running,ready,missing,failed']);
        $items = $maintenance->items('biographies')
            ->leftJoin('discogs_texts','discogs_texts.resource','=','artist_maintenance_items.resource')
            ->select('artist_maintenance_items.*','discogs_texts.expires_at as biography_expires_at');
        if (filled($data['status'] ?? null)) $items->where('artist_maintenance_items.status',$data['status']);

        $integration = \App\Models\ApiIntegration::discogs();
        return view('artist-maintenance.biographies', [
            'items'=>$items->orderBy('artist_maintenance_items.artist')->paginate(40)->withQueryString(),
            'progress'=>$maintenance->progress('biographies'),
            'configured'=>$integration->enabled && filled($integration->secret) && filled(config('services.argos.python')),
        ]);
    }

    public function control(string $kind, string $action, ArtistMaintenance $maintenance)
    {
        if (!$maintenance->canRun($kind) && $action !== 'pause') {
            return redirect()->route('admin.artists.biographies')->with('status','Recorrido automático en pausa.');
        }
        $maintenance->control($kind,$action);

        return redirect()->route($kind === 'covers' ? 'covers.index' : 'admin.artists.biographies')
            ->with('status',$action === 'pause' ? 'Recorrido en pausa.' : 'Recorrido habilitado. El cron continuará desde el avance guardado.');
    }

    public function progress(string $kind, ArtistMaintenance $maintenance)
    {
        return response()->json($maintenance->progress($kind))->header('Cache-Control','no-store, private');
    }
}
