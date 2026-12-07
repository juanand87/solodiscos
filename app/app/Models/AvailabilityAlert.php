<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AvailabilityAlert extends Model {
    protected $guarded=[];
    protected $hidden=['email','email_hash'];
    protected function casts(): array {return ['email'=>'encrypted','confirmed_at'=>'datetime','consented_at'=>'datetime','notified_at'=>'datetime','cancelled_at'=>'datetime'];}
    public function album(){return $this->belongsTo(Album::class);}
    public static function pruneExpired():void {
        static::where(fn($q)=>$q->where('notified_at','<',now()->subDays(30))->orWhere('cancelled_at','<',now()->subDays(30))->orWhere(fn($q)=>$q->whereNull('confirmed_at')->where('created_at','<',now()->subDays(7))))->delete();
    }
}
