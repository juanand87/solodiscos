<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountPasswordReset extends Notification
{
    public function __construct(public string $url, public string $accountLabel) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)->mailer('store_portal')->subject('Recupera tu contraseña · SoloDiscos')
            ->greeting('Hola')
            ->line('Recibimos una solicitud para recuperar la contraseña de tu '.$this->accountLabel.'.')
            ->action('Restablecer contraseña',$this->url)
            ->line('El enlace caduca en 60 minutos. Si no solicitaste este cambio, puedes ignorar el correo.')
            ->salutation('SoloDiscos.cl');
    }
}
