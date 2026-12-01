<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
class SeoCrawlingTest extends TestCase {
    use RefreshDatabase;
    public function test_robots_allow_public_store_directories_and_block_private_store_portal():void {
        $rules=[];foreach(file(public_path('robots.txt'),FILE_IGNORE_NEW_LINES) as $line)if(preg_match('/^Disallow:\s*(\S+)/',$line,$m))$rules[]=$m[1];
        $blocked=function($path)use($rules){foreach($rules as $rule){$pattern=str_replace('\\*','.*',preg_quote($rule,'~'));$pattern=preg_replace('/\\\\\$$/','$',$pattern);if(preg_match('~^'.$pattern.'~',$path))return true;}return false;};
        foreach(['/tiendas','/tiendas?from=menu','/tiendas/ingresar','/tiendas/registro','/admin/estadisticas','/ir/123'] as $path)$this->assertTrue($blocked($path),$path);
        foreach(['/tiendas-de-discos','/tiendas-de-discos/10/punto-musical','/artistas','/album/queen-greatest-hits/cd'] as $path)$this->assertFalse($blocked($path),$path);
    }
    public function test_all_public_hubs_redirect_permanently_once_with_path_and_query_preserved():void {
        $this->app->instance('env','production');config(['app.url'=>'https://www.solodiscos.cl']);
        foreach(['/tiendas-de-discos','/tiendas-de-discos/10/punto-musical','/artistas','/artistas/1234567890abcdef/queen','/contacto','/opiniones'] as $path){
            foreach(['http://solodiscos.cl','https://solodiscos.cl','http://www.solodiscos.cl'] as $base)$this->get($base.$path.'?format=cd&page=2')->assertStatus(301)->assertRedirect('https://www.solodiscos.cl'.$path.'?format=cd&page=2');
        }
        $this->call('HEAD','http://solodiscos.cl/tiendas-de-discos')->assertStatus(301)->assertRedirect('https://www.solodiscos.cl/tiendas-de-discos');
        $this->post('http://solodiscos.cl/tiendas/ingresar',['email'=>'test@example.com'])->assertStatus(307)->assertRedirect('https://www.solodiscos.cl/tiendas/ingresar');
        $this->get('https://www.solodiscos.cl/tiendas-de-discos')->assertOk();
    }
}
