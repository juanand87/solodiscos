<?php

namespace Tests\Feature;

use App\Models\{CustomerAccount,User};
use App\Notifications\AccountPasswordReset;
use App\Services\PortalMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Hash,Notification,Password};
use Tests\TestCase;

class AccountPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_pages_offer_password_recovery(): void
    {
        User::factory()->create();
        $this->get(route('login'))->assertOk()->assertSee(route('admin.password.request'));
        $this->get(route('games.covers'))->assertOk()->assertSee(route('customer.password.request'));
        $this->get(route('portal.login'))->assertOk()->assertSee(route('portal.password.request'));
    }

    public function test_player_recovery_sends_the_account_specific_link_and_preserves_the_game(): void
    {
        Notification::fake();
        $this->mock(PortalMail::class,function ($mail) {
            $mail->shouldReceive('ready')->andReturnTrue();
            $mail->shouldReceive('configure')->once();
        });
        $player = CustomerAccount::create(['name'=>'Jugador','email'=>'player@example.com','password'=>Hash::make('OldPassword1')]);
        $this->post(route('customer.password.email'),['email'=>$player->email])->assertSessionHas('status');
        $url = null;
        Notification::assertSentOnDemand(AccountPasswordReset::class,function ($notification,$channels,$notifiable) use (&$url,$player) {
            $url = $notification->url;
            return $notifiable->routes['mail'] === $player->email && str_contains($url,'/juegos/recuperar/');
        });
        $this->post(route('customer.password.email'),['email'=>'unknown@example.com'])->assertSessionHas('status');
        Notification::assertCount(1);

        $token = basename(parse_url($url,PHP_URL_PATH));
        $this->get(route('customer.password.reset',['token'=>$token,'email'=>$player->email]))
            ->assertOk()->assertHeader('Referrer-Policy','no-referrer')->assertSee('Nueva contraseña');
        $this->withSession(['cover_game'=>['finished'=>true,'score'=>8]])
            ->post(route('customer.password.update'),['email'=>$player->email,'token'=>$token,'password'=>'NewPassword123','password_confirmation'=>'NewPassword123'])
            ->assertRedirect(route('games.covers'))->assertSessionHas('cover_game.score',8);
        $this->assertTrue(Hash::check('NewPassword123',$player->fresh()->password));
        $this->post(route('customer.password.update'),['email'=>$player->email,'token'=>$token,'password'=>'AnotherPassword123','password_confirmation'=>'AnotherPassword123'])
            ->assertSessionHasErrors('email');
    }

    public function test_customer_and_admin_tokens_are_isolated_even_with_the_same_email(): void
    {
        $admin = User::factory()->create(['email'=>'shared@example.com']);
        $player = CustomerAccount::create(['name'=>'Jugador','email'=>$admin->email,'password'=>Hash::make('OldPassword1')]);
        $customerToken = Password::broker('customer_accounts')->createToken($player);
        $adminToken = Password::broker('users')->createToken($admin);
        $credentials = ['email'=>$admin->email,'password'=>'NewPassword123','password_confirmation'=>'NewPassword123'];
        $this->post(route('admin.password.update'),$credentials+['token'=>$customerToken])->assertSessionHasErrors('email');
        $this->post(route('customer.password.update'),$credentials+['token'=>$adminToken])->assertSessionHasErrors('email');
        $this->post(route('admin.password.update'),$credentials+['token'=>$adminToken])->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('NewPassword123',$admin->fresh()->password));
        $this->assertTrue(Hash::check('OldPassword1',$player->fresh()->password));
    }
}
