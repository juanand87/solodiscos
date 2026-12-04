<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Wholesaler extends Model
{
    protected $fillable = ['name', 'contact', 'phone', 'email', 'conditions'];
}
