<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class DiscogsRun extends Model {
    protected $guarded=[];
    protected function casts():array{return ['started_at'=>'datetime','paused_at'=>'datetime','heartbeat_at'=>'datetime','finished_at'=>'datetime','options'=>'array'];}
}
