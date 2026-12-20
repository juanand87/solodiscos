<?php

namespace App\Http\Controllers;

use App\Jobs\TranslateDiscogsText;
use App\Models\{Album,ApiIntegration};
use App\Services\{DiscogsClient,DiscogsMatcher,DiscogsWait};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DiscogsTextController extends Controller
{
    public function show(Album $album, string $kind)
    {
        abort_unless($album->offers()->discoverable()->exists(),404);
        $resource = $this->resource($album,$kind);
        $entry = $resource ? DB::table('discogs_texts')->where('resource',$resource)->where('expires_at','>',now())->first() : null;
        $source = $this->source($entry,$resource);

        return response()->view('discogs-text', compact('album','kind','entry','resource','source'))
            ->header('X-Robots-Tag','noindex, follow')->header('Cache-Control','private, no-store');
    }

    public function requestText(Request $request, Album $album, string $kind, DiscogsClient $discogs)
    {
        abort_unless($album->offers()->discoverable()->exists(),404);
        $resource = $this->resource($album,$kind);
        $enabled = ApiIntegration::discogs()->enabled && ($kind === 'disco' || filled(config('services.argos.python')));
        $retryAfter = null;
        if ($enabled && !$resource && $kind === 'disco' && $request->expectsJson() && $this->resource($album,'artista')) {
            try {
                $resource = $this->findMaster($album,$discogs,app(DiscogsMatcher::class));
            } catch (DiscogsWait $wait) {
                return response()->json(['message'=>'Discogs está en pausa.','retry_after'=>$wait->seconds],429);
            } catch (\Throwable $error) {
                report($error);
                return response()->json(['message'=>'No se pudo buscar el disco en Discogs.'],503);
            }
        }
        if ($resource && $enabled) {
            $claim = now()->addSeconds(90)->toDateTimeString();
            $values = ['status'=>'processing','body'=>null,'expires_at'=>$claim];
            $claimed = DB::transaction(function () use ($resource,$values) {
                if (DB::table('discogs_texts')->insertOrIgnore(['resource'=>$resource]+$values)) return true;
                return DB::table('discogs_texts')->where('resource',$resource)
                    ->where(function ($query) use ($resource) {
                        $query->where('expires_at','<=',now())->orWhere('status','pending');
                        if (!str_starts_with($resource,'artists/')) $query->orWhereIn('status',['ready','missing']);
                    })
                    ->update($values) > 0;
            });
            if ($claimed) {
                try {
                    (new TranslateDiscogsText($resource,$claim))->translateAndSave($discogs,'processing');
                } catch (DiscogsWait $wait) {
                    $this->markFailed($resource,$claim,$wait->seconds);
                    $retryAfter = $wait->seconds;
                    session()->flash('status',"Discogs pidió una pausa. Vuelve a intentar en $wait->seconds segundos.");
                } catch (\Throwable $error) {
                    report($error);
                    $this->markFailed($resource,$claim,30);
                    session()->flash('status','No pudimos completar la consulta. Vuelve a intentar en 30 segundos.');
                }
            }
        } else {
            session()->flash('status','La consulta a Discogs no está disponible en este momento.');
        }

        if ($request->expectsJson()) {
            $entry = $resource ? DB::table('discogs_texts')->where('resource',$resource)->where('expires_at','>',now())->first() : null;
            if ($source = $this->source($entry,$resource)) {
                return response()->json(['html'=>view('storefront.discogs-info-content',compact('entry','source'))->render()]);
            }
            if ($entry?->status === 'failed') {
                $retryAfter ??= max(1,strtotime($entry->expires_at) - now()->timestamp);
                return response()->json(['message'=>'La consulta no está disponible por el momento.','retry_after'=>$retryAfter],429);
            }
            if ($entry?->status === 'processing') {
                return response()->json(['message'=>'Ya hay una consulta en curso.','retry_after'=>2],409);
            }
            $message = match (true) {
                !$enabled => 'La consulta a Discogs no está disponible en este momento.',
                !$resource => 'No encontramos una referencia identificada para esta información.',
                default => 'Discogs aún no aporta información adicional para esta referencia.',
            };
            return response()->json(['message'=>$message]);
        }

        return redirect()->route('albums.info',[$album->slug,$kind]);
    }

    private function source(?object $entry, ?string $resource): ?string
    {
        if (!$resource || !in_array($entry?->status,['ready','album_details'],true)) return null;

        return 'https://www.discogs.com/'.str_replace(['artists/','masters/','releases/'],['artist/','master/','release/'],$resource);
    }

    private function findMaster(Album $album, DiscogsClient $discogs, DiscogsMatcher $matcher): ?string
    {
        $title = trim(preg_replace('/\s*\(\s*\+\s*[^)]+\)\s*$/u','',$matcher->title($album->title)));
        $expected = $matcher->text($album->artist.' '.$title);
        if ($title === '' || blank($album->artist)) return null;
        $results = $discogs->get('/database/search', ['artist'=>$album->artist,'release_title'=>$title,'type'=>'master','per_page'=>10]);
        $ids = collect($results['results'] ?? [])->filter(
            fn ($result) => ($result['type'] ?? '') === 'master'
                && $matcher->text((string)($result['title'] ?? '')) === $expected
                && (int)($result['id'] ?? 0) > 0
        )->pluck('id')->unique();

        return $ids->count() === 1 ? 'masters/'.(int)$ids->first() : null;
    }

    private function markFailed(string $resource, string $claim, int $seconds): void
    {
        DB::table('discogs_texts')->where('resource',$resource)->where('status','processing')
            ->where('expires_at',$claim)->update(['status'=>'failed','expires_at'=>now()->addSeconds($seconds)]);
    }

    private function resource(Album $album, string $kind): ?string
    {
        if (preg_match('~^https://www\.discogs\.com/(artist|master|release)/([1-9][0-9]*)$~D',$album->identity_source_url ?? '',$match)) {
            if (($kind === 'artista') === ($match[1] === 'artist')) return $match[1].'s/'.$match[2];
        }
        if ($kind === 'artista') {
            $ids = DB::table('catalog_albums')->where('public_album_id',$album->id)
                ->join('catalog_album_artists','catalog_album_artists.catalog_album_id','=','catalog_albums.id')
                ->join('catalog_artists','catalog_artists.id','=','catalog_album_artists.artist_id')
                ->whereNotNull('catalog_artists.discogs_id')->distinct()->pluck('catalog_artists.discogs_id');
            if ($ids->count() === 1) return 'artists/'.$ids->first();
        }

        return null;
    }
}
