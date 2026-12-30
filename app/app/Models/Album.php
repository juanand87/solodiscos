<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Album extends Model {
    protected $guarded = [];
    protected static function booted(): void {
        static::saving(function (Album $album) {
            if (!$album->isDirty('artist')) return;
            if ($album->exists) {
                $album->original_artist=null;
                $album->artist_rule_id=null;
            }
            \App\Services\ArtistUnification::assign($album);
        });
        static::creating(function(Album $album){$album->slug=null;});
        static::created(fn(Album $album)=>$album->ensureSlug());
    }
    public function ensureSlug(): string {
        if($this->slug)return $this->slug;
        $base=rtrim(substr(\Illuminate\Support\Str::slug($this->artist.' '.$this->title),0,180),'-')?:'disco';
        if(ctype_digit($base))$base='disco-'.$base;
        // The unique database index also resolves concurrent imports of colliding names.
        for($number=1;;$number++){
            $candidate=$base.($number===1?'':'-'.$number);
            try {
                $assigned=static::whereKey($this->id)->whereNull('slug')->update(['slug'=>$candidate]);
                $this->slug=$assigned?$candidate:static::whereKey($this->id)->value('slug');
                return $this->slug;
            }catch(\Illuminate\Database\UniqueConstraintViolationException $e){continue;}
        }
    }
    public function offers() { return $this->hasMany(Offer::class); }
}
