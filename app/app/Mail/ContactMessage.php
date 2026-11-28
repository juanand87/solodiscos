<?php
namespace App\Mail;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\{Content,Envelope,Address};
class ContactMessage extends Mailable {
    public function __construct(public string $senderName,public string $senderEmail,public string $topicLabel,public string $bodyText) {}
    public function envelope(): Envelope {return new Envelope(replyTo:[new Address($this->senderEmail,$this->senderName)],subject:'Contacto SoloDiscos · '.$this->topicLabel);}
    public function content(): Content {return new Content(text:'emails.contact');}
}
