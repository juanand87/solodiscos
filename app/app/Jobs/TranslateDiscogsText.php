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

        $artist = str_starts_with($this->resource,'artists/');
        if ($artist) {
            $profile = trim(preg_replace('/\[[^\]\r\n]{1,150}\]/u', '', strip_tags((string)($data['profile'] ?? ''))));
            $body = $profile === '' ? null : $this->translate(mb_substr($profile,0,3500), $status === 'processing' ? 25 : 65);
            $result = $body === null ? 'missing' : 'ready';
        } else {
            $details = array_filter([
                'year' => (int)($data['year'] ?? 0),
                'genres' => array_values(array_filter($data['genres'] ?? [], 'is_string')),
                'styles' => array_values(array_filter($data['styles'] ?? [], 'is_string')),
                'tracks' => $this->tracks($data['tracklist'] ?? []),
            ]);
            $body = $details ? json_encode($details,JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) : null;
            $result = $body === null ? 'no_details' : 'album_details';
        }
        $record->update([
            'status'=>$result,
            'body'=>$body,
            'expires_at'=>$fetchedAt->addHours(6),
        ]);
    }

    private function tracks(array $entries, int $depth = 0): array
    {
        if ($depth > 4) return [];
        $tracks = [];
        foreach ($entries as $entry) {
            if (!is_array($entry)) continue;
            $children = $this->tracks($entry['sub_tracks'] ?? [],$depth+1);
            if ($children) {
                array_push($tracks,...$children);
            } elseif (($entry['type_'] ?? 'track') !== 'heading' && filled($entry['title'] ?? null)) {
                $tracks[] = [
                    'position' => (string)($entry['position'] ?? ''),
                    'title' => (string)$entry['title'],
                    'duration' => (string)($entry['duration'] ?? ''),
                ];
            }
            if (count($tracks) >= 250) break;
        }
        return array_slice($tracks,0,250);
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
