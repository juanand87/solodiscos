<?php
namespace App\Console\Commands;
use App\Models\AvailabilityAlert;
use App\Services\PortalMail;
use Illuminate\Console\Command;
class SendAvailabilityAlerts extends Command {
    protected $signature='availability:send';
    protected $description='Envío manual de avisos confirmados con ofertas públicas vigentes';
    public function handle(PortalMail $mail): int {
        if(!$mail->ready()){$this->warn('SMTP deshabilitado; avisos conservados para reintentar.');return self::SUCCESS;}
        ['sent'=>$sent,'failed'=>$failed]=app(\App\Services\AvailabilityReminderSender::class)->send();
        // Unconfirmed/cancelled/completed subscriptions are not retained indefinitely.
        AvailabilityAlert::pruneExpired();
        $this->info('Avisos enviados: '.$sent.'. Reintentos pendientes: '.$failed.'.');return $failed?self::FAILURE:self::SUCCESS;
    }
}
