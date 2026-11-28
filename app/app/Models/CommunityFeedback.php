<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CommunityFeedback extends Model {
    protected $table='community_feedback';
    protected $guarded=['id'];
    protected $hidden=['response_hash'];
    protected function casts(): array {return ['rating'=>'integer'];}
}
