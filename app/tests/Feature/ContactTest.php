<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use App\Mail\ContactMessage;
use App\Services\PortalMail;
class ContactTest extends TestCase {
    use RefreshDatabase;
    private function payload(): array {return ['name'=>'Visitante de prueba','email'=>'visitor@example.com','topic'=>'privacy','message'=>'Quiero consultar el uso de mis datos personales.','privacy'=>1];}
    private function mailReady(): void {$mail=\Mockery::mock(PortalMail::class);$mail->shouldReceive('configure')->andReturnNull();$this->app->instance(PortalMail::class,$mail);}
    public function test_contact_page_is_public_linked_and_uses_csrf_and_privacy_notice(): void {
        $this->get(route('contact'))->assertOk()->assertSee('Conversemos')->assertSee('contacto@solodiscos.cl')->assertSee('name="_token"',false)->assertSee(route('policies.show','privacidad'))->assertSee('name="website"',false)->assertHeader('Cache-Control','no-store, private');
        $this->get('/')->assertOk()->assertSee(route('contact'));$this->get(route('sitemap.pages'))->assertOk()->assertSee(route('contact'));
    }
    public function test_sends_only_to_fixed_recipient_and_sets_visitor_as_reply_to(): void {
        Mail::fake();$this->mailReady();$payload=$this->payload();
        $this->post(route('contact.send'),$payload+['to'=>'attacker@example.com','recipient'=>'attacker@example.com'])->assertRedirect(route('contact'))->assertSessionHasNoErrors()->assertSessionHas('status');
        Mail::assertSent(ContactMessage::class,fn($mail)=>$mail->hasTo('contacto@solodiscos.cl')&&!$mail->hasTo('attacker@example.com')&&$mail->senderEmail==='visitor@example.com'&&$mail->bodyText===$payload['message']&&$mail->envelope()->replyTo[0]->address==='visitor@example.com');
        Mail::assertSentCount(1);
        $message=new ContactMessage($payload['name'],$payload['email'],'Privacidad y datos personales',$payload['message']);
        $this->assertStringContainsString($payload['message'],$message->render());
    }
    public function test_invalid_honeypot_and_missing_consent_never_send_email(): void {
        Mail::fake();
        $this->post(route('contact.send'),array_replace($this->payload(),['website'=>'https://spam.example','privacy'=>0,'email'=>"bad@example.com\r\nBcc: other@example.com"]))->assertSessionHasErrors(['website','privacy','email']);
        Mail::assertNothingSent();
    }
    public function test_mail_failure_preserves_message_but_never_claims_success_or_leaks_smtp_details(): void {
        Mail::fake();$mail=\Mockery::mock(PortalMail::class);$mail->shouldReceive('configure')->andThrow(new \RuntimeException('smtp-secret-password'));$this->app->instance(PortalMail::class,$mail);
        $this->from(route('contact'))->post(route('contact.send'),$this->payload())->assertRedirect(route('contact'))->assertSessionHasErrors('contact')->assertSessionMissing('status');
        $this->assertSame($this->payload()['message'],session()->getOldInput('message'));
        $this->get(route('contact'))->assertOk()->assertSee('contacto@solodiscos.cl')->assertDontSee('smtp-secret-password');Mail::assertNothingSent();
    }
    public function test_contact_rate_limit_is_bounded_and_independent_of_other_portal_actions(): void {
        Mail::fake();$this->mailReady();
        for($i=0;$i<3;$i++)$this->post(route('contact.send'),$this->payload())->assertRedirect();
        $this->post(route('contact.send'),$this->payload())->assertStatus(429);Mail::assertSentCount(3);
        $this->get(route('contact'))->assertOk();$this->travel(11)->minutes();$this->post(route('contact.send'),$this->payload())->assertRedirect();$this->travelBack();
    }
}
