<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StoreVisibilityNotice extends Model {
    protected $guarded=[];
    protected function casts():array {return ['snapshot'=>'array','visibility_percent'=>'integer','attempts'=>'integer','sent_at'=>'datetime'];}
    public function store(){return $this->belongsTo(Store::class);}
}
