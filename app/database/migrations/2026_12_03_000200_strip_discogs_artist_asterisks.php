<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB,Cache};
use Illuminate\Support\Str;

return new class extends Migration {
    public function up():void {
        $clean=fn($name)=>trim(preg_replace('/\s+/u',' ',str_replace('*','',html_entity_decode($name,ENT_QUOTES|ENT_HTML5,'UTF-8'))));
        DB::table('catalog_artists')->whereNotNull('discogs_id')->where('name','like','%*%')->orderBy('id')->chunkById(500,function($rows)use($clean){
            foreach($rows as $row)DB::table('catalog_artists')->where('id',$row->id)->update(['name'=>$clean($row->name),'updated_at'=>now()]);
        });
        DB::table('catalog_artist_aliases')->whereIn('artist_id',DB::table('catalog_artists')->whereNotNull('discogs_id')->select('id'))->where('name','like','%*%')->orderBy('id')->chunkById(500,function($rows)use($clean){
            foreach($rows as $row){
                $name=$clean($row->name);$text=trim(preg_replace('/[^a-z0-9]+/',' ',strtolower(Str::ascii($name))));$key=hash('sha256',$text);
                if($name===''||DB::table('catalog_artist_aliases')->where('artist_id',$row->artist_id)->where('name_key',$key)->where('id','!=',$row->id)->exists())DB::table('catalog_artist_aliases')->where('id',$row->id)->delete();
                else DB::table('catalog_artist_aliases')->where('id',$row->id)->update(['name'=>$name,'name_key'=>$key]);
            }
        });
        // Preserve slugs and match keys: cleaning display names must not change
        // existing URLs or merge unrelated records.
        DB::table('albums')->where('identity_source_url','like','https://www.discogs.com/%')->where('artist','like','%*%')->orderBy('id')->chunkById(500,function($rows)use($clean){
            foreach($rows as $row)DB::table('albums')->where('id',$row->id)->update(['artist'=>$clean($row->artist),'updated_at'=>now()]);
        });
        Cache::forget('seo:discovery:artists:v2');
    }
    public function down():void {
        // Discogs display markers have no reliable reverse mapping.
    }
};
