<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Store extends Model {
    protected $guarded = [];
    protected $hidden = ['merchant_feed_url'];
    protected function casts(): array { return ['portal_limited'=>'boolean','catalog_visibility_percent'=>'integer','active'=>'boolean','last_attempt_at'=>'datetime','last_success_at'=>'datetime','cycle_started_at'=>'datetime','commercial_agreement_active'=>'boolean','commercial_agreement_activated_at'=>'datetime']; }
    public function portalAccounts() { return $this->hasMany(StoreAccount::class); }
    public function offers() { return $this->hasMany(Offer::class); }
    public function runs() { return $this->hasMany(ScrapeRun::class); }
    public function portalState(): string {return $this->commercial_agreement_active?'associated':($this->portal_limited?'limited':'free');}
    public function isLimited(): bool {return $this->portalState()==='limited';}
    public function isAssociated(): bool {return $this->portalState()==='associated';}
    public function visibilityPercent(): int {return $this->isLimited()?max(0,min(100,(int)$this->catalog_visibility_percent)):100;}
}
