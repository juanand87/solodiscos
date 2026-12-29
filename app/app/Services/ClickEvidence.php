<?php

namespace App\Services;

use App\Models\OutboundClick;
use Illuminate\Http\Request;

class ClickEvidence
{
    public const MIN_VISIBLE_MS = 3000;
    private const MAX_AGE_MS = 86400000;

    // One stateless receipt per rendered offer. No per-page writes or heartbeat.
    public static function proof(Request $request, int $offerId): string
    {
        $issued = now()->getTimestampMs();
        return $issued.'.'.self::signature($request,$offerId,$issued);
    }

    private static function signature(Request $request, int $offerId, int $issued): string
    {
        $payload = 'store-click|'.$request->session()->getId().'|'.$offerId.'|'.$issued;
        return hash_hmac('sha256',$payload,config('app.key'));
    }

    public static function measure(Request $request, int $offerId, bool $direct): array
    {
        $unknown = ['visible_ms'=>null,'quality'=>'unverified'];
        $proof = $request->query('proof');
        if ($proof === null) {
            // The tracker already deduplicates an offer per session for 60 seconds.
            // Only probe the indexed 30-second window for otherwise direct, unmeasured visits.
            if ($direct && OutboundClick::where('offer_id',$offerId)->where('clicked_at','>=',now()->subSeconds(30))
                ->whereNull('visible_ms')->whereNull('landing_path')->whereNull('page_path')
                ->limit(2)->pluck('id')->count() === 2) {
                $unknown['quality'] = 'suspicious';
            }
            return $unknown;
        }

        $ms = $request->query('visible_ms');
        if (!is_string($proof) || !preg_match('/^(\d{13})\.([a-f0-9]{64})$/D',$proof,$parts)
            || !is_string($ms) || !preg_match('/^\d{1,8}$/D',$ms)) return $unknown;
        $issued = (int)$parts[1];
        $age = now()->getTimestampMs() - $issued;
        if ($age < 0 || $age > self::MAX_AGE_MS || !hash_equals(self::signature($request,$offerId,$issued),$parts[2])) {
            return $unknown;
        }
        $visible = (int)$ms;
        if ($visible > $age) return ['visible_ms'=>null,'quality'=>'suspicious'];

        $quality = match ($request->query('gesture')) {
            '1' => $visible >= self::MIN_VISIBLE_MS ? 'likely' : 'unverified',
            '0' => 'suspicious',
            default => 'unverified',
        };
        return ['visible_ms'=>$visible,'quality'=>$quality];
    }
}
