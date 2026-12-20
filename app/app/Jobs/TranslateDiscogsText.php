<?php

namespace App\Jobs;

use App\Services\{DiscogsClient,DiscogsWait};
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

class TranslateDiscogsText implements ShouldQueue
{
    use Queueable;

    public int $tries = 12;
    public int $timeout = 100;

    public function __construct(public string $resource, public string $claim) {}

    public function handle(DiscogsClient $discogs): void
    {
        try {
            $this->translateAndSave($discogs);
        } catch (DiscogsWait $wait) {
            $this->release($wait->seconds);
        }
    }

    public function translateAndSave(DiscogsClient $discogs, string $status = 'pending'): void
    {
        $record = $this->pending($status)->where('expires_at','>',now());
        if (!(clone $record)->exists()) return;

        $fetchedAt = now();
        $data = $discogs->get('/'.$this->resource, fresh: true);

        $body = '';
        if (str_starts_with($this->resource,'artists/')) {
            $body = (string)($data['profile'] ?? '');
        } else {
            $year = (int)($data['year'] ?? 0);
            $genres = implode(', ', array_filter($data['genres'] ?? [], 'is_string'));
            $facts = array_filter([$year > 0 ? "Año de la referencia: $year." : '', $genres !== '' ? "Géneros: $genres." : '']);
            $body = implode("\n", $facts);
        }
        $notes = str_starts_with($this->resource,'artists/') ? $body : (string)($data['notes'] ?? '');
        $notes = trim(preg_replace('/\[[^\]\r\n]{1,150}\]/u', '', strip_tags($notes)));
        $translated = $notes === '' ? '' : $this->translate(mb_substr($notes,0,3500), $status === 'processing' ? 25 : 65);
        $body = str_starts_with($this->resource,'artists/') ? $translated : trim($body."\n\n".$translated);
        $record->update([
            'status'=>$body === '' ? 'missing' : 'ready',
            'body'=>$body === '' ? null : $body,
            'expires_at'=>$fetchedAt->addHours(6),
        ]);
    }

    private function translate(string $text, int $timeout): string
    {
        $process = new Process([
            config('services.argos.python'), '-c',
            'import sys; from argostranslate.translate import translate; print(translate(sys.stdin.read(), "en", "es"))',
        ], null, ['ARGOS_DEVICE_TYPE'=>'cpu','ARGOS_CHUNK_TYPE'=>'MINISBD','ARGOS_INTRA_THREADS'=>'1','PYTHONIOENCODING'=>'utf-8']);
        $process->setInput($text)->setTimeout($timeout)->mustRun();

        $translated = trim($process->getOutput());
        if ($translated === '') throw new \RuntimeException('Argos devolvió una traducción vacía.');

        return $translated;
    }

    private function pending(string $status = 'pending')
    {
        return DB::table('discogs_texts')->where('resource',$this->resource)->where('status',$status)->where('expires_at',$this->claim);
    }

    public function failed(): void
    {
        $this->pending()->update(['status'=>'failed','expires_at'=>now()->addMinutes(5)]);
    }
}
