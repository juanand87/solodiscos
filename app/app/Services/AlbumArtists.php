<?php

namespace App\Services;

use App\Models\Album;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\{Cache,DB};
use Illuminate\Validation\ValidationException;

class AlbumArtists
{
    // Manual credits replace the complete set for this public album. Preserve the
    // external work and its artist IDs so a reset can recover the original credits.
    private static function collaborations(): Builder
    {
        return DB::table('catalog_albums as work')
            ->join('catalog_album_artists as credit','credit.catalog_album_id','=','work.id')
            ->whereNotNull('work.public_album_id')
            ->whereExists(fn($q)=>$q->selectRaw('1')->from('catalog_album_artists as other')
                ->whereColumn('other.catalog_album_id','work.id')->whereColumn('other.artist_id','!=','credit.artist_id'));
    }

    private static function links(?array $ids = null, ?array $names = null): Builder
    {
        $manual = DB::table('album_artist_links as link')
            ->join('catalog_artists as artist','artist.id','=','link.artist_id')
            ->leftJoin('artist_name_rules as rule','rule.name_hash','=','artist.identity_key')
            ->leftJoin('artist_name_rules as target','target.id','=','rule.target_id')
            ->selectRaw('link.album_id, COALESCE(target.name,rule.name,artist.name) AS artist, link.position');
        $external = self::collaborations()
            ->join('catalog_artists as artist','artist.id','=','credit.artist_id')
            ->whereNotIn('work.public_album_id',DB::table('album_artist_links')->select('album_id'))
            ->selectRaw('work.public_album_id AS album_id, artist.name AS artist, credit.position');
        if ($ids !== null) {
            $manual->whereIn('link.album_id',$ids);
            $external->whereIn('work.public_album_id',$ids);
        }
        if ($names !== null) {
            $manual->whereIn(DB::raw('COALESCE(target.name,rule.name,artist.name)'),$names);
            $external->whereIn('artist.name',$names);
        }

        return DB::query()->fromSub($manual->unionAll($external),'credits')
            ->select('album_id','artist')->selectRaw('MIN(position) AS position')->groupBy('album_id','artist');
    }

    // Only expand the directory. Offers and comparisons always use the original album ID.
    public static function directory(Builder $publications): Builder
    {
        return DB::query()->fromSub($publications,'published')
            ->join('albums','albums.id','=','published.album_id')
            ->leftJoinSub(self::links(),'credits','credits.album_id','=','albums.id')
            ->whereRaw("COALESCE(credits.artist,albums.artist) <> ''")
            ->selectRaw('COALESCE(credits.artist,albums.artist) AS artist, COUNT(*) AS albums')
            ->groupByRaw('COALESCE(credits.artist,albums.artist)')->orderBy('artist');
    }

    public static function idsFor(array $names): Builder
    {
        // Keep the lookup bounded to the requested artists on every album page.
        $plain = DB::table('albums')->whereIn('artist',$names)
            ->whereNotIn('id',DB::table('album_artist_links')->select('album_id'))
            ->whereNotExists(self::collaborations()->whereColumn('work.public_album_id','albums.id')->selectRaw('1'))
            ->select('id');
        return $plain->unionAll(self::links(names:$names)->select('album_id'));
    }

    public static function search($offers, string $query): void
    {
        $term = '%'.$query.'%';
        $offers->where(fn($q)=>$q->whereHas('album',fn($a)=>$a->where(fn($a)=>
            $a->where('title','like',$term)->orWhere('artist','like',$term)))
            ->orWhereIn('album_id',self::matching($term)));
    }

    public static function matching(string $pattern): Builder
    {
        return DB::query()->fromSub(self::links(),'credits')->where('artist','like',$pattern)->select('album_id');
    }

    public static function names(array $ids): array
    {
        if (!$ids) return [];
        return self::links($ids)->orderBy('position')->orderBy('artist')->get()
            ->groupBy('album_id')->map(fn($rows)=>$rows->pluck('artist')->all())->all();
    }

    public static function reset(Album $album): void
    {
        self::replace($album,[]);
    }

    public static function save(Album $album, array $names): void
    {
        $credits = [];
        foreach ($names as $name) {
            if (blank($name)) continue;
            $name = CatalogNames::artist($name);
            if ($name==='') continue;
            $key = ArtistUnification::hash($name);
            $credits[$key] = $name;
        }
        if (!$credits) throw ValidationException::withMessages(['artists'=>'Escribe al menos un artista.']);

        self::replace($album,$credits);
    }

    private static function replace(Album $album, array $credits): void
    {
        DB::transaction(function () use ($album,$credits) {
            Album::whereKey($album->id)->whereNull('merged_into_album_id')->lockForUpdate()->firstOrFail();
            DB::table('album_artist_links')->where('album_id',$album->id)->delete();
            DB::afterCommit(fn()=>Cache::forget('seo:discovery:artists:v3'));
            if (!$credits) return;
            $artists = [];
            foreach ($credits as $key=>$name) {
                $artists[] = [
                    'identity_key'=>$key,'name'=>$name,'created_at'=>now(),'updated_at'=>now(),
                ];
            }
            DB::table('catalog_artists')->insertOrIgnore($artists);
            $ids = DB::table('catalog_artists')->whereIn('identity_key',array_keys($credits))->pluck('id','identity_key');
            $rows = [];
            foreach (array_keys($credits) as $key) {
                $rows[] = ['album_id'=>$album->id,'artist_id'=>$ids[$key],'position'=>count($rows)];
            }
            DB::table('album_artist_links')->insert($rows);
        },3);
    }
}
