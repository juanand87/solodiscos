<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArtistMaintenanceItem extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['aliases'=>'array','retry_at'=>'datetime'];
    }

    public function coverScan()
    {
        return $this->belongsTo(CoverScan::class);
    }
}
