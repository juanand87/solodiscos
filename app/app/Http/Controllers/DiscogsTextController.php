<?php

namespace App\Http\Controllers;

use App\Jobs\TranslateDiscogsText;
use App\Models\{Album,ApiIntegration};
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

    public function requestText(Album $album, string $kind)
    {
        abort_unless($album->offers()->discoverable()->exists(),404);
        $resource = $this->resource($album,$kind);
        if ($resource && filled(config('services.argos.python')) && ApiIntegration::discogs()->enabled) {
            $claim = now()->addMinutes(30)->toDateTimeString();
            $values = ['status'=>'pending','body'=>null,'expires_at'=>$claim];
            DB::transaction(function () use ($resource,$claim,$values) {
                $inserted = DB::table('discogs_texts')->insertOrIgnore(['resource'=>$resource]+$values);
                if (!$inserted) {
                    $inserted = DB::table('discogs_texts')->where('resource',$resource)->where('expires_at','<=',now())->update($values);
                }
                if ($inserted) TranslateDiscogsText::dispatch($resource,$claim)->afterCommit();
            });
        } else {
            session()->flash('status','La consulta a Discogs no está disponible en este momento.');
        }

        return redirect()->route('albums.info',[$album->slug,$kind]);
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
