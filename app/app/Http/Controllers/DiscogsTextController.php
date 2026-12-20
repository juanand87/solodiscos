<?php

namespace App\Http\Controllers;

use App\Jobs\TranslateDiscogsText;
use App\Models\{Album,ApiIntegration};
use App\Services\{DiscogsClient,DiscogsMatcher,DiscogsWait,ProductIdentifiers,ReviewedAlbumRedirect};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache,DB};

class DiscogsTextController extends Controller
{
    public function show(Album $album, string $kind)
    {
        $target = $this->publicAlbum($album);
        if (!$target->is($album)) return redirect()->route('albums.info',[$target->slug,$kind],301);
        $resource = $this->resource($album,$kind);
        $entry = $resource ? DB::table('discogs_texts')->where('resource',$resource)->where('expires_at','>',now())->first() : null;
        $source = $this->source($entry,$resource);

        return response()->view('discogs-text', compact('album','kind','entry','resource','source'))
            ->header('X-Robots-Tag','noindex, follow')->header('Cache-Control','private, no-store');
    }

    public function requestText(Request $request, Album $album, string $kind, DiscogsClient $discogs)
    {
        $album = $this->publicAlbum($album);
        $resource = $this->resource($album,$kind);
        if ($kind === 'artista' && $resource && $request->expectsJson()) {
            $entry = DB::table('discogs_texts')->where('resource',$resource)->where('status','ready')->where('expires_at','>',now())->first();
            if ($entry) return $this->renderContent($entry,$this->source($entry,$resource));
        }
        $enabled = ApiIntegration::discogs()->enabled && ($kind === 'disco' || filled(config('services.argos.python')));
        $retryAfter = null;
        if ($enabled && !$resource) {
            try {
                $matcher = app(DiscogsMatcher::class);
                $resource = $kind === 'artista'
                    ? $this->findArtist($album,$discogs,$matcher)
                    : $this->findMaster($album,$discogs,$matcher);
                if ($resource) Cache::put($this->lookupKey($album,$kind),$resource,now()->addHours(6));
            } catch (DiscogsWait $wait) {
                if ($request->expectsJson()) return response()->json(['message'=>'La consulta está en pausa.','retry_after'=>$wait->seconds],429);
                return redirect()->route('albums.info',[$album->slug,$kind])
                    ->with('status',"La consulta está en pausa. Vuelve a intentar en $wait->seconds segundos.");
            } catch (\Throwable $error) {
                report($error);
                $message = 'No se pudo completar la búsqueda en este momento.';
                if ($request->expectsJson()) return response()->json(['message'=>$message],503);
                return redirect()->route('albums.info',[$album->slug,$kind])->with('status',$message);
            }
        }
        if ($resource && $enabled) {
            $claim = now()->addSeconds(90)->toDateTimeString();
            $values = ['status'=>'processing','expires_at'=>$claim];
            if (!str_starts_with($resource,'artists/')) $values['body'] = null;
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
                    session()->flash('status',"La consulta está en pausa. Vuelve a intentar en $wait->seconds segundos.");
                } catch (\Throwable $error) {
                    report($error);
                    $this->markFailed($resource,$claim,30);
                    session()->flash('status','No pudimos completar la consulta. Vuelve a intentar en 30 segundos.');
                }
            }
        } elseif (!$enabled) {
            session()->flash('status','La consulta no está disponible en este momento.');
        } else {
            session()->flash('status','No encontramos una referencia identificada para esta información.');
        }

        if ($request->expectsJson()) {
            $entry = $resource ? DB::table('discogs_texts')->where('resource',$resource)->where('expires_at','>',now())->first() : null;
            if ($source = $this->source($entry,$resource)) {
                return $this->renderContent($entry,$source);
            }
            if ($entry?->status === 'failed') {
                $retryAfter ??= max(1,strtotime($entry->expires_at) - now()->timestamp);
                return response()->json(['message'=>'La consulta no está disponible por el momento.','retry_after'=>$retryAfter],429);
            }
            if ($entry?->status === 'processing') {
                return response()->json(['message'=>'Ya hay una consulta en curso.','retry_after'=>2],409);
            }
            $message = match (true) {
                !$enabled => 'La consulta no está disponible en este momento.',
                !$resource => 'No encontramos una referencia identificada para esta información.',
                default => 'Aún no hay información adicional para esta referencia.',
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

    private function renderContent(object $entry, string $source): \Illuminate\Http\JsonResponse
    {
        return response()->json(['html'=>view('storefront.discogs-info-content',compact('entry','source'))->render()]);
    }

    private function publicAlbum(Album $album): Album
    {
        if ($album->offers()->discoverable()->exists()) return $album;

        return app(ReviewedAlbumRedirect::class)->target($album,null)[0] ?? abort(404);
    }

    private function findArtist(Album $album, DiscogsClient $discogs, DiscogsMatcher $matcher): ?string
    {
        $artist = $matcher->artistName($album->artist);
        $expected = $matcher->text($artist);
        if ($expected === '') return null;

        $matches = fn (string $name) => $matcher->text($matcher->artistName($name)) === $expected;
        $data = $discogs->get('/database/search',['q'=>$artist,'type'=>'artist','per_page'=>10]);
        $ids = $this->matchingIds($data,'artist',$matches);
        if (count($ids) === 1) return 'artists/'.$ids[0];

        // Album credits can disambiguate artist searches that span several pages or contain namesakes.
        $record = $this->resource($album,'disco') ?? $this->findMaster($album,$discogs,$matcher);
        if (!$record) return null;

        $data = $discogs->get('/'.$record);
        $credits = collect($data['artists'] ?? [])
            ->filter(fn ($credit) => (int)($credit['id'] ?? 0) > 0 && $matches((string)($credit['name'] ?? '')))
            ->pluck('id')->map(fn ($id) => (int)$id)->unique()->values();

        return $credits->count() === 1 ? 'artists/'.$credits->first() : null;
    }

    private function findMaster(Album $album, DiscogsClient $discogs, DiscogsMatcher $matcher): ?string
    {
        $title = trim(preg_replace('/\s*\(\s*\+\s*[^)]+\)\s*$/u','',$matcher->title($album->title)));
        $artist = $matcher->artistName($album->artist);
        $expectedArtist = $matcher->text($artist);
        $expectedTitle = $matcher->albumMatchText($title);
        if ($expectedTitle === '' || $expectedArtist === '') return null;

        $withoutArticle = fn (string $value) => preg_replace('/^(?:el|la|los|las|the) /','',$value);
        $matches = function (string $name, bool $allowArticle) use ($matcher,$expectedArtist,$expectedTitle,$withoutArticle): bool {
            [$artist,$title] = array_pad(explode(' - ',$name,2),2,'');
            if ($matcher->text($matcher->artistName($artist)) !== $expectedArtist) return false;

            $title = $matcher->albumMatchText($title);
            return $allowArticle ? $withoutArticle($title) === $withoutArticle($expectedTitle) : $title === $expectedTitle;
        };

        $options = ['type'=>'master','per_page'=>10];
        $data = $discogs->get('/database/search',['artist'=>$artist,'release_title'=>$title]+$options);
        $ids = $this->matchingIds($data,'master',fn ($name) => $matches($name,false));
        if (!$ids) $ids = $this->matchingIds($data,'master',fn ($name) => $matches($name,true));
        if (!$ids) {
            $data = $discogs->get('/database/search',['q'=>$artist.' '.$withoutArticle($expectedTitle)]+$options);
            $ids = $this->matchingIds($data,'master',fn ($name) => $matches($name,true));
        }
        if (count($ids) === 1) return 'masters/'.$ids[0];

        return $this->findMasterByIdentifier($album,$discogs,$matches);
    }

    private function findMasterByIdentifier(Album $album, DiscogsClient $discogs, callable $matches): ?string
    {
        $identifiers = app(ProductIdentifiers::class);
        $offers = $album->offers()->discoverable()->latest('checked_at')->orderBy('id')->limit(5)
            ->get(['source_metadata','description']);
        $candidates = $offers->flatMap(fn ($offer) => $identifiers->extract($offer->source_metadata ?? [],$offer->description ?? ''));
        $candidate = $candidates->first(fn ($candidate) => filled($candidate['gtin']))
            ?? $candidates->firstWhere('type','catalog_number')
            ?? $candidates->firstWhere('type','description');
        if (!$candidate) return null;

        $queryField = $candidate['gtin'] ? 'barcode' : 'catno';
        $data = $discogs->get('/database/search',[
            'type'=>'release',$queryField=>$candidate['value'],'per_page'=>10,
        ]);
        if (($data['pagination']['pages'] ?? 1) > 1) return null;

        $catalogNumber = fn (string $value) => strtoupper(preg_replace('/[^a-z0-9]/i','',$value));
        $ids = collect($data['results'] ?? [])->filter(function ($result) use ($matches,$candidate,$identifiers,$catalogNumber) {
            if (($result['type'] ?? null) !== 'release' || !$matches((string)($result['title'] ?? ''),true)) return false;

            if ($candidate['gtin']) {
                return collect((array)($result['barcode'] ?? []))
                    ->contains(fn ($barcode) => $identifiers->gtin((string)$barcode) === $candidate['gtin']);
            }

            return $catalogNumber($result['catno'] ?? '') === $catalogNumber($candidate['value']);
        })->pluck('master_id')->map(fn ($id) => (int)$id)->unique()->values();

        return $ids->count() === 1 && $ids->first() > 0 ? 'masters/'.$ids->first() : null;
    }

    private function matchingIds(array $data, string $type, callable $matches): array
    {
        if (($data['pagination']['pages'] ?? 1) > 1) return [];

        return collect($data['results'] ?? [])->filter(
            fn ($result) => ($result['type'] ?? '') === $type && (int)($result['id'] ?? 0) > 0
                && $matches((string)($result['title'] ?? ''))
        )->pluck('id')->map(fn ($id) => (int)$id)->unique()->values()->all();
    }

    private function markFailed(string $resource, string $claim, int $seconds): void
    {
        DB::table('discogs_texts')->where('resource',$resource)->where('status','processing')
            ->where('expires_at',$claim)->update(['status'=>'failed','expires_at'=>now()->addSeconds($seconds)]);
    }

    private function resource(Album $album, string $kind): ?string
    {
        $resource = $this->knownResource($album,$kind);
        if ($resource) return $resource;

        $inherited = collect(app(ReviewedAlbumRedirect::class)->sources($album))
            ->map(fn (Album $source) => $this->knownResource($source,$kind))->filter()->unique();

        return $inherited->count() === 1 ? $inherited->first() : null;
    }

    private function lookupKey(Album $album, string $kind): string
    {
        return 'discogs:info:'.hash('sha256',serialize([$kind,$album->artist,$kind === 'disco' ? [$album->id,$album->title] : null]));
    }

    private function knownResource(Album $album, string $kind): ?string
    {
        if (preg_match('~^https://(?:www\.)?discogs\.com/(?:[a-z]{2}(?:-[a-z]{2})?/)?(artist|master|release)/([1-9][0-9]*)(?:-[^/?#]+)?/?(?:[?#].*)?$~iD',$album->identity_source_url ?? '',$match)) {
            $match[1] = strtolower($match[1]);
            if (($kind === 'artista') === ($match[1] === 'artist')) return $match[1].'s/'.$match[2];
        }
        if ($kind === 'artista') {
            $ids = DB::table('catalog_albums')->where('public_album_id',$album->id)
                ->join('catalog_album_artists','catalog_album_artists.catalog_album_id','=','catalog_albums.id')
                ->join('catalog_artists','catalog_artists.id','=','catalog_album_artists.artist_id')
                ->whereNotNull('catalog_artists.discogs_id')->distinct()->pluck('catalog_artists.discogs_id');
            if ($ids->count() === 1) return 'artists/'.$ids->first();
        } else {
            $ids = DB::table('catalog_albums')->where('public_album_id',$album->id)
                ->whereNotNull('discogs_master_id')->limit(2)->pluck('discogs_master_id');
            if ($ids->count() === 1) return 'masters/'.$ids->first();
        }

        return Cache::get($this->lookupKey($album,$kind));
    }
}
