<?php
namespace App\Services;
use App\Models\{Album,Offer};
use Illuminate\Support\Facades\{Cache,DB};
class CatalogIdentity {
    public function fingerprint(Offer $offer):string {
        $ids=app(DiscogsMatcher::class)->identifiers($offer);
        return hash('sha256',json_encode([$offer->title,$offer->format,$ids],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE));
    }
    public function confirm(Offer $offer,array $decision):array {
        return DB::transaction(function()use($offer,$decision){
            $offer=Offer::whereKey($offer->id)->lockForUpdate()->firstOrFail();
            $release=$decision['release'];$matcher=app(DiscogsMatcher::class);$artistIds=[];$names=[];
            foreach($release['artists'] as $position=>$artist) {
                if(empty($artist['id'])||empty($artist['name']))continue;
                $name=$matcher->artistName($artist['name']);$key='discogs:'.(int)$artist['id'];
                if($name==='')continue;
                DB::table('catalog_artists')->insertOrIgnore(['identity_key'=>$key,'discogs_id'=>(int)$artist['id'],'name'=>$name,'created_at'=>now(),'updated_at'=>now()]);
                if($decision['disc_scan']??false) {
                    DB::table('catalog_artists')->where('identity_key',$key)->where('name','!=',$name)
                        ->update(['name'=>mb_substr($name,0,255),'updated_at'=>now()]);
                }
                $id=DB::table('catalog_artists')->where('identity_key',$key)->value('id');$artistIds[]=$id;$names[]=$name;
                $aliases=[$name,$artist['name'],$artist['anv']??''];
                if(count($release['artists'])===1&&!($decision['artist_only']??false))$aliases[]=$offer->album?->artist??'';
                foreach($aliases as $alias){$alias=$matcher->cleanArtistMarkers($alias);if($alias==='')continue;DB::table('catalog_artist_aliases')->insertOrIgnore(['artist_id'=>$id,'name'=>mb_substr($alias,0,255),'name_key'=>hash('sha256',$matcher->text($alias))]);}
            }
            if(!$artistIds)throw new \RuntimeException('Discogs no identificó artistas válidos.');
            $artist=implode(' / ',$names);$title=$matcher->title($release['title']);
            if($decision['artist_only']??false){
                $localTitle=$offer->album?->title??$matcher->expected($offer)['title'];
                if(!$offer->album && $matcher->text($matcher->artistName($localTitle))===$matcher->text($artist.' '.$title)){
                    $localTitle=$title;
                }
                $public=Album::firstOrCreate(['match_key'=>hash('sha256',json_encode(['discogs-artist-only',$artistIds,$localTitle],JSON_UNESCAPED_UNICODE))],['artist'=>mb_substr($artist,0,255),'title'=>mb_substr($localTitle,0,255)]);
                if ($public->merged_into_album_id) $public=Album::findOrFail($public->merged_into_album_id);
                $credit='https://www.discogs.com/artist/'.(int)$release['artists'][0]['id'];
                if(!$public->identity_source_url)$public->update(['identity_source_url'=>$credit]);
                // Explicit artist normalization changes only the artist's grouping.
                // Album title, store format/condition and prices remain untouched.
                $offer->update(['album_id'=>$public->id]);Cache::forget('seo:discovery:artists:v3');
                return ['catalog_album_id'=>null,'catalog_edition_id'=>null,'resolved_album_id'=>$public->id];
            }
            $workKey=!empty($release['master_id'])?'discogs-master:'.(int)$release['master_id']:'local:'.hash('sha256',json_encode([$artistIds,$matcher->text($title)]));
            $existingWork=DB::table('catalog_albums')->where('identity_key',$workKey)->first();
            $public=$existingWork?Album::findOrFail($existingWork->public_album_id):Album::firstOrCreate(['match_key'=>app(ProductNormalizer::class)->key($artist,$title)],['artist'=>mb_substr($artist,0,255),'title'=>mb_substr($title,0,255)]);
            // A normalized local key can also belong to unverified offers. Keep them isolated.
            if (($decision['disc_scan']??false) && !$existingWork && !$public->wasRecentlyCreated
                && ($public->artist!==$artist || $public->title!==$title)) {
                $public=Album::firstOrCreate(['match_key'=>hash('sha256',$workKey)],['artist'=>mb_substr($artist,0,255),'title'=>mb_substr($title,0,255)]);
            }
            if(!$existingWork && DB::table('catalog_albums')->where('public_album_id',$public->id)->exists())$public=Album::firstOrCreate(['match_key'=>hash('sha256',$workKey)],['artist'=>mb_substr($artist,0,255),'title'=>mb_substr($title,0,255)]);
            DB::table('catalog_albums')->insertOrIgnore(['identity_key'=>$workKey,'discogs_master_id'=>($release['master_id']??0)?:null,'title'=>mb_substr($title,0,255),'genres'=>json_encode($release['genres']??[]),'styles'=>json_encode($release['styles']??[]),'public_album_id'=>$public->id,'created_at'=>now(),'updated_at'=>now()]);
            $work=DB::table('catalog_albums')->where('identity_key',$workKey)->first();
            if ($decision['disc_scan']??false) {
                $canonical=Album::whereKey($work->public_album_id)->lockForUpdate()->firstOrFail();
                $name=mb_substr($artist,0,255);
                $title=mb_substr($title,0,255);
                if (!$canonical->merged_into_album_id && !$canonical->artist_rule_id &&
                    ($canonical->artist!==$name || $canonical->title!==$title) &&
                    !$canonical->offers()->where('reviewed',true)->exists() &&
                    !DB::table('album_artist_links')->where('album_id',$canonical->id)->exists()) {
                    Album::whereKey($canonical->id)->update(['artist'=>$name,'title'=>$title]);
                    DB::table('catalog_albums')->where('id',$work->id)->update(['title'=>$title,'updated_at'=>now()]);
                }
            }
            $credit='https://www.discogs.com/'.(!empty($release['master_id'])?'master/'.(int)$release['master_id']:'release/'.(int)$release['id']);
            Album::whereKey($work->public_album_id)->where(fn($q)=>$q->whereNull('identity_source_url')->orWhere('identity_source_url','!=',$credit))->update(['identity_source_url'=>$credit]);
            foreach($artistIds as $position=>$id)DB::table('catalog_album_artists')->insertOrIgnore(['catalog_album_id'=>$work->id,'artist_id'=>$id,'position'=>$position]);
            $editionId=null;
            if (!($decision['work_only']??false)) {
                $format=$decision['evidence']['discogs_format'];$discCount=0;
                foreach($release['formats']??[] as $entry)if(in_array(strtolower($entry['name']??''),['vinyl','cd']))$discCount+=(int)($entry['qty']??1);
                DB::table('catalog_editions')->updateOrInsert(['discogs_release_id'=>$release['id']],[
                    'catalog_album_id'=>$work->id,'format'=>$format,'disc_count'=>$discCount?:null,'year'=>!empty($release['year'])?(int)$release['year']:null,'country'=>mb_substr($release['country']??'',0,255),
                    'labels'=>json_encode($release['labels']??[]),'identifiers'=>json_encode($release['identifiers']??[]),'characteristics'=>json_encode($release['formats']??[]),
                    'genres'=>json_encode($release['genres']??[]),'styles'=>json_encode($release['styles']??[]),'source_url'=>'https://www.discogs.com/release/'.(int)$release['id'],'retrieved_at'=>now(),'updated_at'=>now(),'created_at'=>now()]);
                $editionId=DB::table('catalog_editions')->where('discogs_release_id',$release['id'])->value('id');
            }
            // Manual classification has priority; enrich without overwriting it.
            $albumId=Album::whereKey($work->public_album_id)->value('merged_into_album_id')??$work->public_album_id;
            if(!$offer->reviewed) {
                $values=['album_id'=>$albumId];
                if (($decision['disc_scan']??false) && $offer->format==='unknown' && $decision['edition_confirmed']) {
                    $values['format']=$decision['evidence']['discogs_format'];
                }
                $offer->update($values);
            }
            Cache::forget('seo:discovery:artists:v3');
            return ['catalog_album_id'=>$work->id,'catalog_edition_id'=>$decision['edition_confirmed']?$editionId:null,'resolved_album_id'=>$offer->reviewed?$offer->album_id:$albumId];
        });
    }
    public function preserveOnImport(Offer $offer,array &$values):void {
        if(!$offer->exists||$offer->reviewed||!$offer->catalog_identity_id)return;
        $match=DB::table('discogs_identifications')->where('id',$offer->catalog_identity_id)->where('status','confirmed')->first();
        if(!$match)return;
        $candidate=clone $offer;$candidate->fill($values);
        if ($candidate->format==='unknown' && $match->catalog_edition_id) {
            $evidence=json_decode($match->evidence,true);
            if (($evidence['source_format']??null)==='unknown' && ($evidence['discogs_format']??null)===$offer->format) {
                $candidate->format=$offer->format;
                $resolvedFormat=$offer->format;
            }
        }
        if($match->fingerprint!==$this->fingerprint($candidate)) {
            DB::table('discogs_identifications')->where('id',$match->id)->update(['status'=>'changed','reason'=>'Cambió el título, formato o identificador de origen. Se mantiene el registro anterior para revisión.','updated_at'=>now()]);return;
        }
        if(isset($resolvedFormat))$values['format']=$resolvedFormat;
        if($match->resolved_album_id)$values['album_id']=$match->resolved_album_id;
    }
}
