<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\User;
class AdminNavigationTest extends TestCase {
    use RefreshDatabase;
    public function test_public_pages_never_show_administrator_navigation_even_with_an_admin_session():void{
        $this->actingAs(User::factory()->create());
        foreach([route('catalog'),route('contact'),route('portal.login')] as $url){
            $response=$this->get($url)->assertOk()->assertDontSee('aria-label="Administración"',false)->assertDontSee('Cerrar sesión')->assertDontSee(route('admin.smtp'))->assertDontSee(route('admin.subscribers'));
            $response->assertSee('aria-label="Navegación principal"',false);
            $expected = $url === route('portal.login') ? 0 : 1;
            $head = explode('</head>', $response->getContent())[0];
            $this->assertSame($expected, substr_count($head, 'adsbygoogle.js?client=ca-pub-7833096724151035'));
        }
    }
    public function test_admin_pages_have_an_independent_menu_and_public_site_link():void{
        $this->actingAs(User::factory()->create());
        foreach([route('admin'),route('admin.feedback'),route('admin.subscribers')] as $url){
            $response=$this->get($url)->assertOk()->assertSee('admin-shell.css')->assertSee('Ver sitio público')->assertSee('Cerrar sesión')->assertSee('aria-label="Administración"',false)->assertDontSee('aria-label="Navegación principal"',false)->assertDontSee('class="footer-policies"',false);
            foreach(['admin','offers','covers.index','statistics.index','admin.rankings','admin.corrections','admin.feedback','admin.subscribers','admin.smtp','admin.integration.sales'] as $route)$response->assertSee(route($route));
        }
    }
    public function test_login_does_not_expose_private_navigation_and_logout_remains_protected():void{
        $this->get('/login')->assertOk()->assertSee('Ver sitio público')->assertDontSee('aria-label="Administración"',false)->assertDontSee('aria-label="Navegación principal"',false);
        $this->get('/admin')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->post(route('logout'))->assertRedirect();
        $this->assertGuest('web');
    }
}
