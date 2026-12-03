<?php

namespace App\Services;

use App\Models\{Album, DiscogsRun, Offer};
use Illuminate\Support\Facades\{Cache, DB};
use Illuminate\Support\Str;

class DiscCategory
{
    public function detect(Offer $offer, bool $includeAlbumArtist = true): ?string
    {
        $title = Str::ascii(html_entity_decode($offer->title, ENT_QUOTES, 'UTF-8'));
        $artist = $includeAlbumArtist ? ($offer->album?->artist ?? '') : '';
        if (preg_match('/\b(?:OST|BANDA SONORA|MUSICA DE PELICULA|SOUNDTRACK)\b/i', $title)
            || strcasecmp($artist, 'OST') === 0) {
            return 'OST';
        }
        if (preg_match('/\b(?:VARIOS|VARIOUS)\b/i', $title)
            || preg_match('/^(?:varios(?: artistas)?|various(?: artists)?)$/i', $artist)) {
            return 'Varios';
        }
        return null;
    }

    public function missingArtist(Offer $offer): bool
    {
        $artist = app(DiscogsMatcher::class)->text(app(DiscogsMatcher::class)->expected($offer)['artist']);
        return in_array($artist, ['', 'unknown', 'desconocido', 'pendiente', 'sin artista'], true);
    }

    public function decision(Offer $offer, string $category, bool $manual = false): array
    {
        $normalizer = app(ProductNormalizer::class);
        $title = $offer->album?->title ?? app(DiscogsMatcher::class)->expected($offer)['title'];
        $title = preg_replace('/^\s*(?:(?:vinilo|vinyl|cd|lp)\s+)?(?:varios(?: artistas)?|various(?: artists)?|ost)\s*[:\/–—-]\s*/iu', '', $title);
        $title = $normalizer->albumTitle($title) ?: $offer->title;
        $album = Album::firstOrCreate(['match_key' => $normalizer->key($category, $title)], ['artist' => $category, 'title' => $title]);
        $offer->update(['album_id' => $album->id]);
        Cache::forget('seo:discovery:artists:v2');

        return [
            'status' => 'confirmed',
            'artist_only' => true,
            'reason' => $manual ? "Clasificado manualmente como {$category}." : "Clasificado automáticamente como {$category}.",
            'mapping' => ['catalog_album_id' => null, 'catalog_edition_id' => null, 'resolved_album_id' => $album->id],
            'evidence' => ['artist_only' => true, 'artist_name' => $category, 'local_category' => $category, 'manual_selection' => $manual],
        ];
    }

    public function review(Offer $offer, ?string $category = null, bool $fallback = false): ?array
    {
        return DB::transaction(function () use ($offer, $category, $fallback) {
            $offer = Offer::with('album')->lockForUpdate()->findOrFail($offer->id);
            abort_unless(in_array($offer->format, ['cd', 'vinyl'], true) && !$offer->excluded_reason, 422);
            $manual = $category !== null;
            $previous = DB::table('discogs_identifications')->where('offer_id', $offer->id)->first();
            $previousCategory = json_decode($previous?->evidence ?? '{}', true)['local_category'] ?? null;
            if (!$manual && $previous?->status === 'confirmed' && $previousCategory) {
                if ($previousCategory === 'Varios' && !$this->detect($offer, false)
                    && !(json_decode($previous->evidence ?? '{}', true)['manual_selection'] ?? false)) {
                    return null;
                }
                return ['classified' => true];
            }
            if (!$manual && ($previous?->status === 'reverted' || ($previous?->status === 'confirmed' && $fallback))) {
                return null;
            }
            $category ??= $this->detect($offer) ?? ($fallback && $this->missingArtist($offer) ? 'Varios' : null);
            if (!$category) {
                return null;
            }
            if (($previous?->status === 'confirmed') && $offer->album?->artist === $category
                && $previousCategory === $category) {
                return ['classified' => true];
            }
            $original = $offer->album_id;
            $decision = $this->decision($offer, $category, $manual);
            $run = DiscogsRun::create(['mode' => 'single', 'status' => 'running', 'duration_days' => 0, 'total' => 1, 'started_at' => now()]);
            $id = DB::table('discogs_run_items')->insertGetId(['run_id' => $run->id, 'offer_id' => $offer->id, 'status' => 'pending']);
            app(DiscogsEnrichment::class)->finish((object) ['id' => $id, 'run_id' => $run->id], $offer, $decision, $original, true, true);
            return ['classified' => true];
        });
    }
}
