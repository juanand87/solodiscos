<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class OutboundClick extends Model {
    public $timestamps=false;
    protected $guarded=[];
    protected $hidden=['ip'];
    protected function casts(): array {return ['ip'=>'encrypted','clicked_at'=>'datetime','location_checked_at'=>'datetime'];}
    public function locationLabel(): string {
        $parts=array_unique(array_filter([$this->city,$this->region,$this->country]));
        return $parts?implode(' · ',$parts):'No disponible';
    }
}
