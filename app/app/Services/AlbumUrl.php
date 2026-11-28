<?php
namespace App\Services;

use App\Models\Album;

class AlbumUrl {
    public static function route(array $parameters): string {
        $album=$parameters[0];
        if(!$album instanceof Album)$album=Album::findOrFail($album);
        $parameters[0]=$album->ensureSlug();
        if(($parameters[1]??null)==='vinyl')$parameters[1]='vinilo';
        return route('album',$parameters);
    }
    public static function path(Album $album,string $format): string {
        return '/album/'.$album->ensureSlug().'/'.($format==='vinyl'?'vinilo':$format);
    }
}
