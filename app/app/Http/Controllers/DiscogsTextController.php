<?php

namespace App\Http\Controllers;

use App\Jobs\TranslateDiscogsText;
use App\Models\{Album,ApiIntegration};
use App\Services\{DiscogsClient,DiscogsWait};
use Illuminate\Support\Facades\DB;

class DiscogsTextController extends Controller
{
    public function show(Album $album, string $kind)
    {
        abort_unless($album->offers()->discoverable()->exists(),404);
        $resource = $this->resource($album,$kind);
        $entry = $resource ? DB::table('discogs_texts')->where('resource',$resource)->where('expires_at','>',now())->first() : null;
        $source = $entry && $entry->status === 'ready'
            ? 'https://www.discogs.com/'.str_replace(['artists/','masters/','releases/'],['artist/','master/','release/'],$resource)
            : null;

        return response()->view('discogs-text', compact('album','kind','entry','resource','source'))
            ->header('X-Robots-Tag','noindex, follow')->header('Cache-Control','private, no-store');
    }

    public function requestText(Album $album, string $kind, DiscogsClient $discogs)
    {
        abort_unless($album->offers()->discoverable()->exists(),404);
        $resource = $this->resource($album,$kind);
        if ($resource && filled(config('services.argos.python')) && ApiIntegration::discogs()->enabled) {
            $claim = now()->addSeconds(90)->toDateTimeString();
            $values = ['status'=>'processing','body'=>null,'expires_at'=>$claim];
            $claimed = DB::transaction(function () use ($resource,$values) {
                if (DB::table('discogs_texts')->insertOrIgnore(['resource'=>$resource]+$values)) return true;
                return DB::table('discogs_texts')->where('resource',$resource)
                    ->where(fn ($query) => $query->where('expires_at','<=',now())->orWhere('status','pending'))
                    ->update($values) > 0;
            });
            if ($claimed) {
                try {
                    (new TranslateDiscogsText($resource,$claim))->translateAndSave($discogs,'processing');
                } catch (DiscogsWait $wait) {
                    $this->markFailed($resource,$claim,$wait->seconds);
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

        return redirect()->route('albums.info',[$album->slug,$kind]);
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
