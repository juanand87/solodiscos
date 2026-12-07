<?php
namespace App\Mail;
use App\Models\AvailabilityAlert;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\{Content,Envelope};
use Illuminate\Support\Facades\URL;
class AvailabilityMessage extends Mailable {
    public function __construct(public AvailabilityAlert $alert,public bool $confirmation=false){}
    public function envelope(): Envelope {return new Envelope(subject:$this->confirmation?'Confirma tu aviso de disponibilidad · SoloDiscos':'¡Tu disco está disponible! · SoloDiscos');}
    public function content(): Content {return new Content(view:'emails.availability',with:[
        'disc'=>$this->alert->album->artist.' — '.$this->alert->album->title,
        'formatLabel'=>$this->alert->format==='cd'?'CD':'vinilo',
        'actionUrl'=>$this->confirmation?URL::temporarySignedRoute('availability.confirm',now()->addDays(2),['alert'=>$this->alert->id]):\App\Services\AlbumUrl::route([$this->alert->album,$this->alert->format]),
        'cancelUrl'=>URL::signedRoute('availability.cancel',['alert'=>$this->alert->id]),
    ]);}
}
