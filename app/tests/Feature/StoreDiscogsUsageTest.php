<?php
namespace Tests\Feature;
use Tests\TestCase;
use App\Models\{Store,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class StoreDiscogsUsageTest extends TestCase {
    use RefreshDatabase;
    private function store(string $host):array {
        $store=Store::create(['name'=>$host,'url'=>'https://'.$host,'platform'=>'woocommerce','active'=>true,'commercial_agreement_active'=>true]);
        $token=bin2hex(random_bytes(32));DB::table('store_integrations')->insert(['store_id'=>$store->id,'token_hash'=>hash('sha256',$token),'domain'=>$host,'created_at'=>now(),'updated_at'=>now()]);
        return [$store,$token];
    }
    public function test_cumulative_usage_is_authenticated_scoped_monotonic_and_idempotent():void {
        [$a,$key]=$this->store('shop.example');[$b,$other]=$this->store('other.example');
        $data=['installation_id'=>(string)Str::uuid(),'day'=>now('UTC')->toDateString(),'total'=>10];
        $this->postJson('/api/v1/woocommerce/discogs-usage',$data)->assertUnauthorized();
        foreach([10,10,6,13] as $count)$this->withToken($key)->postJson('/api/v1/woocommerce/discogs-usage',array_replace($data,['total'=>$count,'store_id'=>$b->id,'discogs_token'=>'must-not-store']))->assertOk();
        $this->assertDatabaseCount('store_discogs_usage',1);$this->assertDatabaseHas('store_discogs_usage',['store_id'=>$a->id,'total'=>13]);
        $this->withToken($other)->postJson('/api/v1/woocommerce/discogs-usage',$data)->assertOk();$this->assertDatabaseCount('store_discogs_usage',2);
        $this->assertStringNotContainsString('must-not-store',json_encode(DB::table('store_discogs_usage')->get()));
        $this->withToken($key)->postJson('/api/v1/woocommerce/discogs-usage',array_replace($data,['total'=>-1]))->assertUnprocessable();
        $this->withToken($key)->postJson('/api/v1/woocommerce/discogs-usage',array_replace($data,['day'=>now('UTC')->addDay()->toDateString()]))->assertUnprocessable();
        $a->update(['active'=>false]);$this->withToken($key)->postJson('/api/v1/woocommerce/discogs-usage',$data)->assertForbidden();
    }
    public function test_usage_uses_utc_day_and_is_visible_in_admin_period():void {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-08 23:00:00','America/Santiago'));
        [$store,$key]=$this->store('shop.example');
        $this->withToken($key)->postJson('/api/v1/woocommerce/discogs-usage',['installation_id'=>(string)Str::uuid(),'day'=>'2026-12-09','total'=>25])->assertOk();
        $this->actingAs(User::factory()->create(),'web')->get(route('admin.integration.sales',['from'=>'2026-12-09','to'=>'2026-12-09']))->assertOk()->assertSee('Peticiones a Discogs: 25');
    }
}
