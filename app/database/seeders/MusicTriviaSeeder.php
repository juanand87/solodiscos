<?php

namespace Database\Seeders;

use App\Models\{Album,Offer};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class MusicTriviaSeeder extends Seeder
{
    public const SIZE = 1000;

    public function run(): void
    {
        if (DB::table('trivia_questions')->count() >= self::SIZE) return;

        $eligible = Offer::available()->select('album_id')->groupBy('album_id')
            ->orderByRaw('COUNT(DISTINCT store_id) DESC')->limit(8000);
        $albums = Album::query()->joinSub($eligible->toBase(),'eligible','eligible.album_id','=','albums.id')
            ->orderBy('albums.id')->get(['albums.artist','albums.title'])
            ->filter(fn ($album) => filled($album->artist) && filled($album->title)
                && !preg_match('/^(?:varios|various|ost|soundtrack|desconocido)\b/i',Str::ascii(trim($album->artist))))
            ->unique(fn ($album) => Str::slug($album->artist).'|'.Str::slug($album->title))->values();
        $artists = $albums->pluck('artist')->unique(fn ($artist) => Str::slug($artist))->values();
        $byTitle = $albums->groupBy(fn ($album) => Str::slug($album->title));
        $byArtist = $albums->groupBy(fn ($album) => Str::slug($album->artist));
        $questions = [];
        $askedArtists = [];

        foreach ($albums as $album) {
            $artistKey = Str::slug($album->artist);
            $titleKey = Str::slug($album->title);
            if ($artistKey === $titleKey) continue;
            $otherArtists = $artists->reject(fn ($artist) => $byTitle[$titleKey]->contains(fn ($record) => Str::slug($record->artist) === Str::slug($artist)))
                ->shuffle()->take(2)->all();
            if ($byTitle[$titleKey]->count() === 1 && count($otherArtists) === 2) {
                $questions[] = $this->question('¿Quién publicó «'.$album->title.'»?', $album->artist, $otherArtists);
            }
            if (!isset($askedArtists[$artistKey])) {
                $otherTitles = $albums->shuffle()->lazy()
                    ->reject(fn ($record) => $byArtist[$artistKey]->contains(fn ($own) => Str::slug($own->title) === Str::slug($record->title)))
                    ->unique(fn ($record) => Str::slug($record->title))->take(2)->pluck('title')->all();
                if (count($otherTitles) === 2) {
                    $questions[] = $this->question('¿Cuál de estos discos es de '.$album->artist.'?', $album->title, array_values($otherTitles));
                    $askedArtists[$artistKey] = true;
                }
            }
            if (count($questions) >= self::SIZE) break;
        }

        $questions = array_slice($questions,0,self::SIZE);
        if (count($questions) !== self::SIZE) throw new RuntimeException('El catálogo todavía no tiene suficientes discos publicados para crear 1.000 preguntas.');

        DB::transaction(function () use ($questions) {
            if (DB::table('trivia_questions')->exists()) {
                throw new RuntimeException('Ya existe un banco parcial. Se conservaron sus preguntas.');
            }
            foreach (array_chunk($questions,100) as $batch) DB::table('trivia_questions')->insert($batch);
        });
    }

    private function question(string $question, string $answer, array $alternatives): array
    {
        $options = [$answer,...$alternatives];
        shuffle($options);

        return ['question'=>$question,'options'=>json_encode($options,JSON_THROW_ON_ERROR),
            'correct_index'=>array_search($answer,$options,true)];
    }
}
