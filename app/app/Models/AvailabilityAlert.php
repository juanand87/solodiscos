<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AvailabilityAlert extends Model {
    protected $guarded=[];
    protected $hidden=['email','email_hash'];
    protected function casts(): array {return ['email'=>'encrypted','confirmed_at'=>'datetime','consented_at'=>'datetime','notified_at'=>'datetime','cancelled_at'=>'datetime'];}
    public function album(){return $this->belongsTo(Album::class);}
}
