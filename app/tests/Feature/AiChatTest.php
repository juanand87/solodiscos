<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use App\Models\{AiChatSetting,Album,Offer,Store,User};
use App\Services\AiDiscSearch;
class AiChatTest extends TestCase {
    use RefreshDatabase;
    private string $key='sk-test-PRIVATE-123456789000';
    protected function setUp():void {parent::setUp();Http::preventStrayRequests();}
    private function enable(array $extra=[]):AiChatSetting {return AiChatSetting::create($extra+['id'=>1,'enabled'=>true,'api_key'=>$this->key,'monthly_budget_cents'=>1000,'daily_limit'=>100]);}
    private function intent(array $extra=[]):array {return $extra+['artist'=>'Soda Stereo','album'=>'Canción Animal','format'=>'vinyl','condition'=>'new','max_price'=>null,'store'=>null];}
    private function answer(array $intent):array {return ['status'=>'completed','usage'=>['input_tokens'=>1000,'output_tokens'=>100],'output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($intent)]]]]];}
    private function fake(array $extra=[]):void {Http::fake(['api.openai.com/*'=>Http::response($this->answer($this->intent($extra)))]);}
    private function product(int $price,array $storeExtra=[],array $offerExtra=[],?Store $store=null):Offer {
        $store??=Store::create($storeExtra+['name'=>'Tienda '.uniqid(),'url'=>'https://'.uniqid().'.example','platform'=>'woocommerce','active'=>true]);
        $album=Album::firstOrCreate(['match_key'=>'soda-animal'],['artist'=>'Soda Stereo','title'=>'Canción Animal']);
        return Offer::create($offerExtra+['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>uniqid(),'title'=>'Soda Stereo Canción Animal','format'=>'vinyl','condition'=>'new','price'=>$price,'currency'=>'CLP','availability'=>'in_stock','checked_at'=>now(),'url'=>$store->url.'/disc','image'=>$store->url.'/cover.jpg']);
    }
    public function test_real_catalogue_results_include_ties_distinct_stores_and_correct_differences():void {
        $this->enable();$one=$this->product(10000);$this->product(10500,[],[],$one->store);$this->product(10000);$this->product(15000);$this->product(15000);$this->product(20000);
        $this->product(100,['portal_limited'=>true,'catalog_visibility_percent'=>0]);$this->product(100,['active'=>false]);$this->product(100,[],['availability'=>'out_of_stock']);$this->product(100,[],['currency'=>'USD']);$this->product(100,[],['checked_at'=>now()->subDays(8)]);$this->product(100,[],['condition'=>'used']);$this->product(100,[],['format'=>'cd']);
        $this->fake();$response=$this->postJson('/asistente/buscar',['message'=>'Busco Canción Animal en vinilo nuevo'])->assertOk()->assertJsonCount(1,'results')->assertJsonPath('results.0.stores_total',5)->assertJsonCount(4,'results.0.offers');
        $offers=$response->json('results.0.offers');$this->assertSame([10000,10000,15000,15000],array_column($offers,'price'));$this->assertSame([0,0,5000,5000],array_column($offers,'difference'));$this->assertSame([true,true,false,false],array_column($offers,'best'));$this->assertCount(4,array_unique(array_column($offers,'url')));
        $response->assertDontSee($this->key);$this->assertSame(1,DB::table('ai_chat_usage')->value('requests'));$this->assertSame(1200,(int)DB::table('ai_chat_usage')->value('cost_micro'));
        Http::assertSent(fn($r)=>$r->url()==='https://api.openai.com/v1/responses'&&$r['model']==='gpt-5.4-mini'&&$r['store']===false&&$r['max_output_tokens']===400&&$r['text']['format']['strict']===true&&!str_contains($r->body(),'https://shop.example'));
    }
    public function test_format_condition_budget_store_filters_and_followup_context():void {
        $this->enable();$own=$this->product(12000,['name'=>'Viniloteca'],['format'=>'cd','condition'=>'used']);$this->product(18000,[],['format'=>'cd','condition'=>'used']);$this->fake(['format'=>'cd','condition'=>'used','max_price'=>13000,'store'=>'Viniloteca']);
        $first=$this->postJson('/asistente/buscar',['message'=>'CD usado de Canción Animal en Viniloteca hasta 13 mil'])->assertOk()->assertJsonPath('results.0.offers.0.price',12000)->assertJsonPath('results.0.offers.0.condition','Usado')->assertJsonPath('results.0.stores_total',1);
        $this->postJson('/asistente/buscar',['message'=>'¿Y en vinilo?'])->assertOk();
        $requests=Http::recorded();$payload=json_decode($requests[1][0]['input'],true);$this->assertSame('cd',$payload['previous_filters']['format']);$this->assertSame('Viniloteca',$payload['previous_filters']['store']);
        $this->postJson('/asistente/buscar',['message'=>'Queen','reset'=>true])->assertOk();$requests=Http::recorded();$this->assertSame([],json_decode($requests[2][0]['input'],true)['previous_filters']);
    }
    public function test_limits_stop_api_calls_and_failures_keep_a_conservative_reservation():void {
        $settings=$this->enable(['daily_limit'=>1]);Http::fake(['api.openai.com/*'=>Http::response(['error'=>['message'=>'PRIVATE-PROVIDER-DETAIL']],500)]);
        $this->postJson('/asistente/buscar',['message'=>'Queen'])->assertStatus(503)->assertDontSee('PRIVATE-PROVIDER-DETAIL')->assertDontSee($this->key);
        $this->assertSame(20000,(int)DB::table('ai_chat_usage')->value('cost_micro'));
        $this->postJson('/asistente/buscar',['message'=>'Queen'])->assertStatus(503)->assertJsonFragment(['message'=>'El asistente alcanzó su límite de consultas. Puedes seguir buscando en el catálogo.']);Http::assertSentCount(1);
        $settings->update(['daily_limit'=>100]);DB::table('ai_chat_usage')->update(['cost_micro'=>9990000]);$this->postJson('/asistente/buscar',['message'=>'Queen'])->assertStatus(503);Http::assertSentCount(1);
    }
    public function test_disabled_invalid_and_incomplete_responses_do_not_fabricate_products():void {
        $this->postJson('/asistente/buscar',['message'=>'Queen'])->assertStatus(503);Http::assertNothingSent();
        $this->enable();$this->postJson('/asistente/buscar',['message'=>str_repeat('a',601)])->assertUnprocessable();Http::assertNothingSent();
        Http::fake(['api.openai.com/*'=>Http::response(['status'=>'incomplete','output'=>[]])]);$this->postJson('/asistente/buscar',['message'=>'Queen'])->assertStatus(503)->assertJsonMissingPath('results');
        Http::fake(['api.openai.com/*'=>Http::response($this->answer($this->intent(['format'=>'dvd'])))]);$this->postJson('/asistente/buscar',['message'=>'Queen'])->assertStatus(503)->assertJsonMissingPath('results');
    }
    public function test_non_search_and_no_match_respond_without_fake_prices():void {
        $this->enable();$this->fake(['artist'=>null,'album'=>null]);$this->postJson('/asistente/buscar',['message'=>'Hola'])->assertOk()->assertJsonCount(0,'results')->assertJsonFragment(['message'=>'Dime qué artista o álbum buscas y si prefieres CD o vinilo.']);
        $this->fake();$this->postJson('/asistente/buscar',['message'=>'Soda Stereo'])->assertOk()->assertJsonCount(0,'results');
    }
    public function test_settings_require_admin_encrypt_the_key_and_never_echo_or_flash_it():void {
        $this->get('/admin/chatbot')->assertRedirect('/login');$this->put('/admin/chatbot',[])->assertRedirect('/login');
        $this->actingAs(User::factory()->create());$this->get('/admin/chatbot')->assertOk()->assertSee('value="10"',false)->assertSee('value="100"',false);
        $data=['enabled'=>1,'api_key'=>$this->key,'monthly_budget'=>10,'daily_limit'=>100];$this->put('/admin/chatbot',$data)->assertSessionHasNoErrors();
        $this->assertNotSame($this->key,DB::table('ai_chat_settings')->value('api_key'));$this->assertSame($this->key,AiChatSetting::find(1)->api_key);$this->get('/admin/chatbot')->assertOk()->assertDontSee($this->key);
        $this->put('/admin/chatbot',array_replace($data,['daily_limit'=>0]))->assertSessionHasErrors('daily_limit');$this->assertNull(session()->getOldInput('api_key'));
        $this->put('/admin/chatbot',array_replace($data,['api_key'=>'']))->assertSessionHasNoErrors();$this->assertSame($this->key,AiChatSetting::find(1)->api_key);
        $this->put('/admin/chatbot',array_replace($data,['enabled'=>0,'api_key'=>'','remove_key'=>1]))->assertSessionHasNoErrors();$this->assertNull(AiChatSetting::find(1)->api_key);
    }
    public function test_widget_only_appears_when_configured_and_public():void {
        $this->get('/tiendas-de-discos')->assertOk()->assertDontSee('id="disc-chat"',false);$this->enable();
        $this->get('/tiendas-de-discos')->assertOk()->assertSee('id="disc-chat"',false)->assertDontSee($this->key);
        $this->actingAs(User::factory()->create());$this->get('/admin/chatbot')->assertOk()->assertDontSee('id="disc-chat"',false);
    }
}
