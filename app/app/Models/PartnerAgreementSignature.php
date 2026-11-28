<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PartnerAgreementSignature extends Model {
    protected $guarded=[];
    protected function casts(): array {return ['agreement_snapshot'=>'array','signed_at'=>'datetime'];}
}
