<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class OutboundClick extends Model {
    public $timestamps=false;
    protected $guarded=[];
    protected $hidden=['ip'];
    protected function casts(): array {return ['ip'=>'encrypted','clicked_at'=>'datetime'];}
}
