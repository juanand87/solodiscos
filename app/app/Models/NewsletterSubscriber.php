<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class NewsletterSubscriber extends Model {
    protected $guarded=['id'];
    protected $hidden=['email','email_hash'];
    protected function casts(): array {return ['email'=>'encrypted','consented_at'=>'datetime','unsubscribed_at'=>'datetime'];}
}
