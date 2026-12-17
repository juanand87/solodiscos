<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Offer extends Model {
    public const PUBLICATION_FRESHNESS_DAYS = 7;
    protected $guarded = [];
    protected static function booted():void {
        static::saving(function(Offer $offer){
            // Polling timestamps/quantity counts do not mean the public page changed.
            $before=$offer->getOriginal('source_metadata')??[];$after=$offer->source_metadata??[];
            $identifiersChanged=($before['barcode']??null)!==($after['barcode']??null)||($before['catalog_number']??null)!==($after['catalog_number']??null);
            if($offer->exists&&($identifiersChanged||$offer->isDirty(['title','format','album_id']))){$offer->discogs_genres=null;$offer->discogs_styles=null;$offer->discogs_taxonomy_status=null;$offer->discogs_taxonomy_checked_at=null;}
            if(!$offer->exists||$identifiersChanged||$offer->isDirty(['title','description','url','image','price','currency','availability','missing_since','album_id','format','condition','excluded_reason']))$offer->seo_updated_at=now();
        });
    }
    protected function casts(): array { return ['checked_at'=>'datetime','stock_quantity_checked_at'=>'datetime','stock_quantity'=>'integer','reviewed'=>'boolean','source_metadata'=>'array','discogs_genres'=>'array','discogs_styles'=>'array','discogs_taxonomy_checked_at'=>'datetime']; }
    public function scopeViniloteca($query)
    {
        $storeIds = Store::query()->get(['id','url'])->filter(function (Store $store) {
            $host = strtolower(parse_url($store->url, PHP_URL_HOST) ?? '');
            return in_array($host, ['viniloteca.cl','www.viniloteca.cl'], true);
        })->modelKeys();

        return $query->whereIn('store_id', $storeIds);
    }
    public function store() { return $this->belongsTo(Store::class); }
    public function album() { return $this->belongsTo(Album::class); }
    public ?bool $visibleInCatalog=null;
    public function scopeEligibleForPublication($query) {return $query->whereNull('excluded_reason')->where('availability','in_stock')->whereNull('missing_since')->whereNotNull('album_id')->whereIn('format',['cd','vinyl'])->where('price','>',0)->where('checked_at','>=',now()->subDays(self::PUBLICATION_FRESHNESS_DAYS))->whereHas('store',fn($q)=>$q->where('active',true));}
    public function scopeAvailable($query) {return app(\App\Services\CatalogVisibility::class)->apply($query->eligibleForPublication());}
    public function scopeDiscoverable($query) {
        // Retain useful album pages after stock, freshness or source availability changes.
        // A limited store's hidden catalogue must not be recovered through this fallback.
        return $query->where(function($q){
            $q->whereIn('offers.id',static::available()->select('offers.id'))
                ->orWhere(function($q){$q->whereNull('excluded_reason')->whereNotNull('album_id')->whereIn('format',['cd','vinyl'])
                    ->whereIn('availability',['in_stock','out_of_stock'])->where('price','>',0)->whereNotNull('checked_at')
                    ->whereHas('store',fn($s)=>$s->where('active',true)->where(fn($s)=>$s->where('commercial_agreement_active',true)->orWhere('portal_limited',false)->orWhere('catalog_visibility_percent',100)));});
        });
    }
    public function isEligibleForPublication(): bool {return !$this->excluded_reason && $this->availability==='in_stock' && !$this->missing_since && $this->album_id && in_array($this->format,['cd','vinyl']) && $this->price>0 && $this->checked_at?->gte(now()->subDays(self::PUBLICATION_FRESHNESS_DAYS)) && $this->store->active;}
    public function isPublished(): bool {
        if($this->visibleInCatalog!==null)return $this->visibleInCatalog;
        if(!$this->isEligibleForPublication())return false;
        return $this->store->visibilityPercent()===100 || static::available()->whereKey($this->id)->exists();
    }
}
