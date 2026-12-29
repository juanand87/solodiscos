<?php

namespace App\Jobs;

use App\Services\{DiscogsClient,DiscogsWait};
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\{Cache,DB,Process};

class TranslateDiscogsText implements ShouldQueue
{
    public const ARGOS_LOCK = 'argos:biography';
    public const ARGOS_ENV = [
        'ARGOS_DEVICE_TYPE'=>'cpu',
        'ARGOS_CHUNK_TYPE'=>'MINISBD',
        'ARGOS_INTRA_THREADS'=>'1',
        'ARGOS_INTER_THREADS'=>'1',
        'OMP_NUM_THREADS'=>'1',
        'OMP_THREAD_LIMIT'=>'1',
        'OPENBLAS_NUM_THREADS'=>'1',
        'MKL_NUM_THREADS'=>'1',
        'BLIS_NUM_THREADS'=>'1',
        'NUMEXPR_NUM_THREADS'=>'1',
        'PYTHONIOENCODING'=>'utf-8',
    ];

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
        $artist = str_starts_with($this->resource,'artists/');
        // Cron and public requests share one slot, even for different artists.
        // Allow for the Discogs request (20s) and the translator (up to 65s).
        $lock = $artist ? Cache::lock(self::ARGOS_LOCK,120) : null;
        if ($lock && !$lock->get()) {
            if ($status === 'pending') {
                $this->release(5);
            } else {
                // Let the browser or cron retry without holding a PHP worker.
                $this->pending($status)->where('expires_at','>',now()->addSeconds(5))
                    ->update(['expires_at'=>now()->addSeconds(5)]);
            }
            return;
        }

        try {
            $this->fetchAndSave($discogs,$status,$artist);
        } finally {
            $lock?->release();
        }
    }

    private function fetchAndSave(DiscogsClient $discogs, string $status, bool $artist): void
    {
        $record = $this->pending($status)->where('expires_at','>',now());
        $existing = (clone $record)->first(['body','source_hash']);
        if (!$existing) return;

        $fetchedAt = now();
        $data = $discogs->get('/'.$this->resource, fresh: true);

        $sourceHash = null;
        if ($artist) {
            $profile = mb_substr(trim(preg_replace('/\[[^\]\r\n]{1,150}\]/u', '', strip_tags((string)($data['profile'] ?? '')))),0,3500);
            $body = null;
            if ($profile !== '') {
                $sourceHash = hash('sha256',$profile);
                $body = $existing->source_hash === $sourceHash && filled($existing->body)
                    ? $existing->body
                    : $this->translate($profile,$status === 'processing' ? 55 : 65);
            }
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
            'source_hash'=>$sourceHash,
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
        $process = Process::env(self::ARGOS_ENV)->input($text)->timeout($timeout);
        $translated = trim($process->run([
            config('services.argos.python'), base_path('scripts/translate_argos.py'),
        ])->throw()->output());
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
