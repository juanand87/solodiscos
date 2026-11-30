<?php
namespace App\Mail;
use App\Models\StoreVisibilityNotice;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\{Content,Envelope};
class StoreVisibilityChanged extends Mailable {
    public function __construct(public StoreVisibilityNotice $notice){}
    public function envelope():Envelope {return new Envelope(subject:$this->notice->snapshot['store_name'].', recupera el 100% de visibilidad en SoloDiscos');}
    public function content():Content {return new Content(view:'emails.store-visibility',text:'emails.store-visibility-text',with:['notice'=>$this->notice,'data'=>$this->notice->snapshot]);}
}
