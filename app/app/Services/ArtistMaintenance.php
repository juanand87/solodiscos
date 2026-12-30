<?php

namespace App\Services;

use App\Models\{Album,ApiIntegration,ArtistMaintenanceItem};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ArtistMaintenance
{
    public function __construct(
        private CoverCandidates $covers,
        private CoverScanDispatcher $coverScans,
        private DiscogsTextPreparation $texts,
    ) {}

    public function directory(bool $includeCredits = true, ?array $names = null): \Illuminate\Database\Query\Builder
    {
        $albums = CoverScanPlanner::catalogueOffers()->select('album_id')->distinct();

        if ($names !== null) $albums->whereIn('album_id',AlbumArtists::idsFor($names));
        if ($includeCredits) return AlbumArtists::directory($albums->toBase());

        // Cover and biography workers match the original catalogue label.
        return DB::query()->fromSub($albums->toBase(),'catalogue')
            ->join('albums','albums.id','=','catalogue.album_id')
            ->where('albums.artist','<>','')
            ->selectRaw('albums.artist AS artist, COUNT(*) AS albums')
            ->groupBy('albums.artist')->orderBy('albums.artist');
    }

    public function items(string $kind): Builder
    {
        return ArtistMaintenanceItem::where('kind',$kind);
    }

    public function run(string $kind): ?object
    {
        return DB::table('artist_maintenance_runs')->where('kind',$kind)->first();
    }

    public function progress(string $kind): array
    {
        $run = $this->run($kind);
        $counts = $this->items($kind)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total','status');

        return [
            'enabled'=>$this->canRun($kind) && $run?->enabled,
            'finished_at'=>$run?->finished_at,
            'total'=>(int) $counts->sum(),
            'pending'=>(int) $counts->get('pending',0),
            'running'=>(int) $counts->get('running',0),
            'completed'=>(int) $counts->get('ready',0),
            'missing'=>(int) $counts->get('missing',0),
            'failed'=>(int) $counts->get('failed',0),
            'current'=>$this->items($kind)->where('status','running')->oldest('id')->value('artist'),
        ];
    }

    public function canRun(string $kind): bool
    {
        return $kind === 'covers' || config('services.argos.scheduled_biographies',false);
    }

    public function control(string $kind, string $action): void
    {
        DB::transaction(function () use ($kind,$action) {
            DB::table('artist_maintenance_runs')->insertOrIgnore(['kind'=>$kind]);
            $run = DB::table('artist_maintenance_runs')->where('kind',$kind);
            $current = (clone $run)->lockForUpdate()->first();
            if ($action === 'pause') {
                $run->update(['enabled'=>false]);
                return;
            }
            if ($action === 'retry') {
                $this->items($kind)->whereIn('status',['failed','missing'])
                    ->update(['status'=>'pending','attempts'=>0,'retry_at'=>null,'message'=>null,'cover_scan_id'=>null]);
            }
            $run->update(['enabled'=>true,'finished_at'=>null,'seeded_at'=>$current->finished_at ? null : $current->seeded_at]);
        });
    }

    public function tick(string $kind): void
    {
        if (!$this->canRun($kind)) return;
        $run = $this->run($kind);
        if (!$run?->enabled) return;
        if (!$run->seeded_at) {
            $this->seed($kind);
            if (!$this->run($kind)?->enabled) return;
        }

        if ($kind === 'covers') $this->processCovers();
        else $this->processBiography();

        if (!$this->items($kind)->whereIn('status',['pending','running'])->exists()) {
            DB::table('artist_maintenance_runs')->where('kind',$kind)
                ->where('enabled',true)->update(['enabled'=>false,'finished_at'=>now()]);
        }
    }

    private function seed(string $kind): void
    {
        $artists = [];
        foreach ($this->directory(includeCredits:false)->cursor() as $row) {
            $name = trim($row->artist);
            if ($name === '' || preg_match('/^(?:varios|various|soundtrack|ost)\b/i',Str::ascii($name))) continue;
            $key = $this->covers->artistKey($name);
            $artists[$key] ??= ['artist'=>$name,'aliases'=>[]];
            $artists[$key]['aliases'][] = $row->artist;
        }
        $now = now();
        $items = [];
        foreach ($artists as $key=>$entry) {
            $items[] = ['kind'=>$kind,'artist_key'=>$key,'artist'=>$entry['artist'],
                'aliases'=>json_encode($entry['aliases'],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),
                'created_at'=>$now,'updated_at'=>$now];
        }
        foreach (array_chunk($items,200) as $chunk) {
            ArtistMaintenanceItem::upsert($chunk,['kind','artist_key'],['artist','aliases','updated_at']);
        }
        DB::table('artist_maintenance_runs')->where('kind',$kind)->update(['seeded_at'=>$now]);
    }

    private function processCovers(): void
    {
        $current = $this->items('covers')->where('status','running')->with('coverScan')->oldest('id')->first();
        if ($current) {
            $scan = $current->coverScan;
            if (in_array($scan?->status,['queued','running'],true)) return;
            if ($scan?->status === 'success') {
                $current->update(['status'=>'ready','message'=>"$scan->suggestions propuestas nuevas", 'retry_at'=>null]);
            } else {
                $this->retry($current,'La comparación de portadas se interrumpió.');
            }
        }

        foreach ($this->due('covers')->limit(20)->get() as $item) {
            $pairsPossible = CoverScanPlanner::catalogueOffers()->whereNotNull('image')->where('image','!=','')
                ->whereHas('album',fn ($query) => $query->whereIn('artist',$item->aliases))
                ->select('format')->groupBy('format')->havingRaw('COUNT(DISTINCT album_id) >= 2')->exists();
            if (!$pairsPossible) {
                $item->update(['status'=>'missing','message'=>'Sin portadas de discos distintos en un mismo formato.']);
                continue;
            }

            DB::transaction(function () use ($item) {
                $scan = $this->coverScans->start($item->artist,25,$item->aliases);
                if ($scan) $item->update(['cover_scan_id'=>$scan->id,'status'=>'running',
                    'attempts'=>$item->attempts+1,'retry_at'=>null,'message'=>null]);
            });
            return;
        }
    }

    private function processBiography(): void
    {
        $integration = ApiIntegration::discogs();
        if (!$integration->enabled || !$integration->secret || blank(config('services.argos.python'))
            || $integration->next_request_at?->isFuture()) return;

        $item = $this->due('biographies',true)->first();
        if (!$item) return;
        $item->update(['status'=>'running','retry_at'=>now()->addMinutes(3),'message'=>null]);

        try {
            $albums = Album::whereIn('artist',$item->aliases)
                ->whereIn('id',CoverScanPlanner::catalogueOffers()->select('album_id'))
                ->orderByRaw('CASE WHEN identity_source_url IS NULL THEN 1 ELSE 0 END')->orderBy('id')->limit(5)->get();
            $resources = $albums->map(fn (Album $album) => $this->texts->resource($album,'artista'))->filter()->unique();
            if ($resources->count() > 1) {
                $item->update(['status'=>'missing','resource'=>null,'retry_at'=>null,'message'=>'Hay referencias de artistas distintas.']);
                return;
            }
            $resource = $resources->first() ?? ($albums->isNotEmpty() ? $this->texts->resolve($albums->first(),'artista') : null);
            if (!$resource) {
                $item->update(['status'=>'missing','resource'=>null,'retry_at'=>null,'message'=>'Sin referencia de artista confirmada.']);
                return;
            }
            $item->update(['resource'=>$resource]);
            $this->texts->prepare($resource);
            $entry = $this->texts->entry($resource);
            if (in_array($entry?->status,['ready','missing'],true)) {
                $item->update(['status'=>$entry->status,'retry_at'=>null,'message'=>$entry->status === 'missing' ? 'La referencia no tiene biografía.' : null]);
                return;
            }

            $item->update(['status'=>'pending','retry_at'=>$entry?->expires_at ?? now()->addMinute(),'message'=>'Esperando a que termine una consulta anterior.']);
        } catch (DiscogsWait $pause) {
            $item->update(['status'=>'pending','retry_at'=>now()->addSeconds($pause->seconds),'message'=>'Pausa de Discogs.']);
        } catch (\Throwable $error) {
            report($error);
            $item->increment('attempts');
            $this->retry($item,'No se pudo obtener o traducir la biografía.');
        }
    }

    private function due(string $kind, bool $recoverRunning = false): Builder
    {
        return $this->items($kind)->whereIn('status',$recoverRunning ? ['pending','running'] : ['pending'])
            ->where(fn ($query) => $query->whereNull('retry_at')->orWhere('retry_at','<=',now()))->oldest('id');
    }

    private function retry(ArtistMaintenanceItem $item, string $message): void
    {
        $again = $item->attempts < 3;
        $item->update(['status'=>$again ? 'pending' : 'failed','retry_at'=>$again ? now()->addMinutes(2*$item->attempts) : null,'message'=>$message]);
    }
}
