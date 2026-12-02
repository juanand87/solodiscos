<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ApiIntegration extends Model {
    protected $guarded=[];
    protected $hidden=['secret'];
    protected function casts():array{return ['enabled'=>'boolean','secret'=>'encrypted','options'=>'array','tested_at'=>'datetime','next_request_at'=>'datetime'];}
    public static function discogs():self{return static::firstOrCreate(['provider'=>'discogs'],['enabled'=>false,'options'=>['requests_per_minute'=>15,'usage_authorized'=>false]]);}
}
