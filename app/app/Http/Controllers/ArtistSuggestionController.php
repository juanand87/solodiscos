<?php
namespace App\Http\Controllers;

use App\Models\{Album, Offer};
use App\Services\CatalogDiscovery;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ArtistSuggestionController extends Controller
{
    private function normalize(string $value): string
    {
        return preg_replace('/\s+/u', ' ', Str::lower(Str::ascii(trim($value))));
    }

    public function __invoke(Request $request, CatalogDiscovery $discovery)
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:150',
            'format' => 'nullable|in:cd,vinyl',
            'condition' => 'nullable|in:new,used,unknown',
            'store_id' => 'nullable|integer|min:1',
        ]);
        $needle = $this->normalize($filters['q'] ?? '');
        $matches = [];
        if (mb_strlen($needle) >= 2) {
            foreach ($discovery->artists() as $artist) {
                $rank = null;
                foreach ($artist['aliases'] as $alias) {
                    $name = $this->normalize($alias);
                    $score = $name === $needle ? 0 : (str_starts_with($name, $needle) ? 1 : (str_contains($name, ' '.$needle) ? 2 : (str_contains($name, $needle) ? 3 : null)));
                    if ($score !== null) $rank = $rank === null ? $score : min($rank, $score);
                }
                if ($rank !== null) $matches[] = $artist + ['rank' => $rank];
            }
        }

        // Recheck the cached index against current visibility/stock and the search's filters.
        if ($matches) {
            $aliases = array_values(array_unique(array_merge(...array_column($matches, 'aliases'))));
            // Resolve the small candidate set first so MySQL can use offers.album_id
            // instead of scanning every public offer on each keystroke.
            $albumNames = Album::whereIn('artist', $aliases)->pluck('artist', 'id');
            $offers = Offer::available()->whereIn('album_id', $albumNames->keys());
            foreach (['format','condition','store_id'] as $key) {
                if (!empty($filters[$key])) $offers->where($key, $filters[$key]);
            }
            $names = $offers->distinct()->pluck('album_id')->map(fn($id) => $albumNames[$id])->flip();
            $matches = array_values(array_filter($matches, fn($artist) => collect($artist['aliases'])->contains(fn($alias) => $names->has($alias))));
            usort($matches, fn($a,$b) => $a['rank'] <=> $b['rank'] ?: $b['count'] <=> $a['count'] ?: strcmp($this->normalize($a['name']), $this->normalize($b['name'])));
        }

        return response()->json(['items' => array_map(fn($artist) => ['name' => $artist['name']], array_slice($matches, 0, 8))])
            ->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store');
    }
}
