<?php

namespace App\Console\Commands;

use App\Models\{Album,Offer};
use App\Services\{CatalogNames,ProductNormalizer};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Cache,DB,Schema};
use Illuminate\Support\Str;

class UnifyCatalog extends Command
{
    protected $signature = 'catalog:unify {--source= : ID del álbum que se agrupa} {--keep= : ID de la ficha que se conserva}';
    protected $description = 'Escanea artistas y álbumes sin IA y permite agrupar una coincidencia exacta por ID';

    public function handle(ProductNormalizer $normalizer): int
    {
        if ($this->option('source')!==null || $this->option('keep')!==null) {
            return $this->merge($normalizer);
        }

        $artists = $albums = [];
        $query=Album::whereNotNull('artist');
        if (Schema::hasColumn('albums','merged_into_album_id')) $query->whereNull('merged_into_album_id');
        $query
            ->select(['id','artist','title'])->chunkById(1000,function ($rows) use (&$artists,&$albums,$normalizer) {
                foreach ($rows as $row) {
                    $artist = CatalogNames::artist($row->artist);
                    $artistKey = Str::slug($artist);
                    $title = $normalizer->albumTitle($row->title);
                    $titleKey = Str::slug($title);
                    if ($artistKey==='' || $titleKey==='') continue;
                    $artists[$artistKey]['name'] = $artist;
                    $artists[$artistKey]['names'][$row->artist] = true;
                    $albums[$artistKey][$titleKey][] = ['id'=>$row->id,'artist'=>$row->artist,'title'=>$row->title];
                }
            });

        foreach ($artists as $key=>$artist) {
            $names = array_keys($artist['names']);
            if (count($names)>1 || $names[0]!==$artist['name']) {
                $this->emit('artista_normalizado',['artist'=>$artist['name'],'variants'=>$names]);
            }
            foreach ($albums[$key] as $matches) {
                if (count($matches)>1) $this->emit('album_coincidente',['artist'=>$artist['name'],'albums'=>$matches]);
            }
            $this->similar(array_keys($albums[$key]),function ($left,$right) use ($key,$artist,$albums) {
                $this->emit('albums_para_revisar',['artist'=>$artist['name'],'albums'=>[$albums[$key][$left][0],$albums[$key][$right][0]]]);
            });
        }
        $this->similar(array_keys($artists),fn ($left,$right)=>$this->emit('artistas_para_revisar',[
            'artists'=>[$artists[$left]['name'],$artists[$right]['name']],
        ]));
        $this->emit('resumen',['artist_groups'=>count($artists),'albums'=>array_sum(array_map(
            fn ($titles)=>array_sum(array_map('count',$titles)), $albums
        ))]);
        return self::SUCCESS;
    }

    private function similar(array $keys, callable $report): void
    {
        $buckets = [];
        foreach ($keys as $key) {
            if (strlen($key)<7) continue;
            // Names sharing a prefix are candidates. A fuzzy match always requires review.
            $prefix = substr($key,0,4);
            $limit = strlen($key)>15 ? 2 : 1;
            for ($length=strlen($key)-$limit;$length<=strlen($key)+$limit;$length++) {
                foreach ($buckets[$prefix][$length]??[] as $other) {
                    if (levenshtein($key,$other)<=$limit) $report($key,$other);
                }
            }
            $buckets[$prefix][strlen($key)][]=$key;
        }
    }

    private function emit(string $type, array $fields): void
    {
        $this->getOutput()->writeln(json_encode(['type'=>$type]+$fields,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR),
            \Symfony\Component\Console\Output\OutputInterface::OUTPUT_RAW);
    }

    private function merge(ProductNormalizer $normalizer): int
    {
        if (!Schema::hasColumn('albums','merged_into_album_id')) {
            $this->error('Aplica la migración de agrupación de álbumes antes de usar --source y --keep.');
            return self::FAILURE;
        }
        $from=(string)$this->option('source');
        $keep=(string)$this->option('keep');
        if (!ctype_digit($from) || !ctype_digit($keep) || (int)$from===(int)$keep) {
            $this->error('Indica dos ID distintos con --source y --keep.');
            return self::FAILURE;
        }
        try {
            $moved = DB::transaction(function () use ($from,$keep,$normalizer) {
                $albums=Album::whereKey([(int)$from,(int)$keep])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $source=$albums->get((int)$from);
                $target=$albums->get((int)$keep);
                if (!$source || !$target || $source->merged_into_album_id || $target->merged_into_album_id) {
                    throw new \DomainException('Las fichas deben existir y estar activas como destinos de catálogo.');
                }
                $artist=CatalogNames::artist((string)$target->artist);
                $title=$normalizer->albumTitle($target->title);
                $key=$normalizer->key($artist,$title);
                if (Str::slug($artist)==='' || Str::slug($title)==='' ||
                    $key!==$normalizer->key(CatalogNames::artist((string)$source->artist),$source->title)) {
                    throw new \DomainException('Artista y álbum deben coincidir después de normalizar.');
                }
                $references=DB::table('catalog_albums')->whereIn('public_album_id',[(int)$from,(int)$keep])
                    ->whereNotNull('discogs_master_id')->distinct()->pluck('discogs_master_id')->map(fn ($id)=>'master/'.$id)->all();
                foreach ($albums as $album) {
                    if (preg_match('~^https://(?:www\.)?discogs\.com/(?:[a-z]{2}/)?master/(\d+)(?:[-/?#]|$)~i',(string)$album->identity_source_url,$match)) {
                        $references[]='master/'.$match[1];
                    }
                }
                if (count(array_unique($references))>1) throw new \DomainException('Las fichas apuntan a referencias de álbum distintas.');
                $owner=Album::where('match_key',$key)->value('id');
                if ($owner && !in_array((int)$owner,[(int)$from,(int)$keep],true)
                    && (int)Album::whereKey($owner)->value('merged_into_album_id')!==(int)$keep) {
                    throw new \DomainException('Existe una tercera ficha con la identidad normalizada. Revísala antes de agrupar.');
                }
                $target->update(['artist'=>$artist,'title'=>$title]+($owner?[]:['match_key'=>$key]));
                Album::where('merged_into_album_id',$source->id)->update(['merged_into_album_id'=>$target->id]);
                $source->update(['merged_into_album_id'=>$target->id]);
                $count = 0;
                foreach (Offer::where('album_id',$source->id)->lockForUpdate()->lazyById(200) as $offer) {
                    $offer->update(['album_id'=>$target->id]);
                    $count++;
                }
                return $count;
            });
        } catch (\DomainException $error) {
            $this->error($error->getMessage());
            return self::FAILURE;
        }
        Cache::forget('seo:discovery:artists:v3');
        $this->info("$moved ofertas agrupadas en la ficha $keep.");
        return self::SUCCESS;
    }
}
