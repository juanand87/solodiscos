<?php

namespace App\Services;

use App\Models\Album;
use Illuminate\Support\Facades\{Cache,DB};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ArtistUnification
{
    private const BATCH = 500;
    private const ARTICLE = '/^(?:los|las|el|la|the)\s+(?=\S)/iu';

    public function current(): ?object
    {
        return DB::table('artist_unification_runs')->latest('id')->first();
    }

    public function control(string $action, ?int $runId = null): void
    {
        Cache::lock('artists:unify',60)->block(10,function () use ($action,$runId) {
            $run = $this->current();
            if ($runId !== null && (int)$run?->id !== $runId) abort(409);
            if ($run && $run->phase !== 'finished') {
                DB::table('artist_unification_runs')->where('id',$run->id)
                    ->update(['enabled'=>$action==='start','updated_at'=>now()]);
            } elseif ($action==='start') {
                $lastId = (int) Album::max('id');
                DB::table('artist_unification_runs')->insert([
                    'max_id'=>$lastId,'total'=>Album::where('id','<=',$lastId)->count(),
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
        });
    }

    public function tick(int $runId): void
    {
        DB::transaction(function () use ($runId) {
            $run = DB::table('artist_unification_runs')->latest('id')->lockForUpdate()->first();
            if (!$run || (int)$run->id !== $runId) abort(409);
            if (!$run->enabled) return;
            $changes = match ($run->phase) {
                'catalog' => $this->scan($run),
                'articles' => $this->unifyArticles($run),
                'review' => $this->compare($run),
            };
            DB::table('artist_unification_runs')->where('id',$run->id)->update($changes+['updated_at'=>now()]);
        },3);
    }

    public static function hash(string $artist): string
    {
        return hash('sha256',mb_strtolower(CatalogNames::artist($artist)));
    }

    // Apply recorded decisions when any importer creates a new album.
    public static function assign(Album $album): void
    {
        if (blank($album->artist)) return;
        $rule = DB::table('artist_name_rules as n')
            ->leftJoin('artist_name_rules as t','t.id','=','n.target_id')
            ->where('n.name_hash',self::hash($album->artist))
            ->selectRaw('COALESCE(t.id,n.id) AS id, COALESCE(t.name,n.name) AS name')->first();
        if ($rule) {
            $album->original_artist = $album->artist;
            $album->artist_rule_id = $rule->id;
            $album->artist = $rule->name;
        }
    }

    private function scan(object $run): array
    {
        $rows = DB::table('albums')->where('id','>',$run->last_id)->where('id','<=',$run->max_id)
            ->orderBy('id')->limit(self::BATCH)->lockForUpdate()->get(['id','artist','original_artist','artist_rule_id']);
        if ($rows->isEmpty()) return ['phase'=>'articles','last_id'=>0];

        $rules = $keys = [];
        foreach ($rows as $album) {
            $original = (string)($album->original_artist ?? $album->artist);
            $name = CatalogNames::artist($original);
            if ($name==='') continue;
            $key = self::hash($original);
            $keys[$album->id] = $key;
            if (isset($rules[$key])) continue;
            $slug = self::comparison($name);
            $rules[$key] = ['name_hash'=>$key,'name'=>mb_substr($name,0,255),
                'prefix'=>substr($slug,0,4),'suffix'=>substr($slug,-4),'size'=>strlen($slug),'run_id'=>$run->id];
        }
        $changed = 0;
        if ($rules) {
            DB::table('artist_name_rules')->upsert(array_values($rules),['name_hash'],['run_id']);
            $matches = DB::table('artist_name_rules as n')
                ->leftJoin('artist_name_rules as t','t.id','=','n.target_id')
                ->whereIn('n.name_hash',array_keys($rules))
                ->selectRaw('n.name_hash, COALESCE(t.id,n.id) AS id, COALESCE(t.name,n.name) AS name')
                ->get()->keyBy('name_hash');
            $updates = [];
            foreach ($rows as $row) {
                if (!isset($keys[$row->id])) continue;
                $rule = $matches[$keys[$row->id]];
                if ($row->artist!==$rule->name) $changed++;
                if ($row->artist_rule_id!=$rule->id || $row->artist!==$rule->name) {
                    $updates[$row->id]=$rule;
                }
            }
            foreach (array_chunk($updates,150,true) as $batch) $this->writeNames($batch);
            if ($changed) $this->invalidate();
        }
        return ['last_id'=>$rows->last()->id,'processed'=>$run->processed+$rows->count(),'changed'=>$run->changed+$changed];
    }

    // Bound both the statement size and the number of bindings on shared hosting.
    private function writeNames(array $batch): void
    {
        $cases = implode(' ',array_fill(0,count($batch),'WHEN ? THEN ?'));
        $ids = implode(',',array_fill(0,count($batch),'?'));
        $names = $rules = [];
        foreach ($batch as $id=>$rule) {
            $names[]=$id;
            $names[]=$rule->name;
            $rules[]=$id;
            $rules[]=$rule->id;
        }
        DB::update("UPDATE albums SET original_artist=COALESCE(original_artist,artist),
            artist=CASE id $cases END, artist_rule_id=CASE id $cases END WHERE id IN ($ids)",
            [...$names,...$rules,...array_keys($batch)]);
    }

    // The CSV action runs inside the same transaction as the review receipt.
    public function importName(string $source, string $destination, int $user, array $expected): void
    {
        $ids = [];
        foreach ([$source,$destination] as $name) {
            $hash = self::hash($name);
            $slug = self::comparison($name);
            DB::table('artist_name_rules')->insertOrIgnore([
                'name_hash'=>$hash,'name'=>$name,'prefix'=>substr($slug,0,4),
                'suffix'=>substr($slug,-4),'size'=>strlen($slug),'run_id'=>0,
            ]);
            $rule = DB::table('artist_name_rules')->where('name_hash',$hash)->lockForUpdate()->first();
            if (!$rule || $rule->target_id || !in_array($rule->name,[$source,$destination],true)) {
                throw ValidationException::withMessages(['csv'=>"La regla de ".$name." cambió. Revisa la propuesta."]);
            }
            $ids[] = (int)$rule->id;
        }
        [$from,$keep] = $ids;
        // Lock the reviewed primary keys only. A name scan can lock the entire catalogue on MySQL.
        $albums = DB::table('albums')->whereIntegerInRaw('id',$expected)->orderBy('id')->lockForUpdate()->get(['id','artist','artist_rule_id']);
        if ($albums->pluck('id')->map(fn($id)=>(int)$id)->all()!==$expected ||
            DB::table('albums')->whereIntegerNotInRaw('id',$expected)
                ->where(fn($q)=>$q->where('artist',$source)->orWhere('artist_rule_id',$from))->exists()) {
            throw ValidationException::withMessages(['csv'=>"Hay otras fichas de ".$source." fuera de la selección. Revisa el catálogo."]);
        }
        foreach ($albums as $album) {
            if ($album->artist!==$source || ($album->artist_rule_id && $album->artist_rule_id!=$from)) {
                throw ValidationException::withMessages(['csv'=>"Hay variantes de ".$source." en conflicto."]);
            }
        }
        DB::table('albums')->whereIntegerInRaw('id',$expected)->update([
            'original_artist'=>DB::raw('COALESCE(original_artist,artist)'),'artist_rule_id'=>$from,
        ]);
        if ($from===$keep) {
            DB::table('artist_name_rules')->where('id',$keep)->update(['name'=>$destination]);
            DB::table('albums')->where('artist_rule_id',$keep)->update(['artist'=>$destination]);
        } else {
            $pair = ['left_id'=>min($from,$keep),'right_id'=>max($from,$keep)];
            $review = DB::table('artist_name_reviews')->where($pair)->lockForUpdate()->first();
            if ($review && $review->status!=='pending') {
                throw ValidationException::withMessages(['csv'=>"Ya existe una decisión sobre ".$source."."]);
            }
            DB::table('artist_name_reviews')->updateOrInsert($pair,[
                'status'=>'accepted','chosen_id'=>$keep,'reviewed_by'=>$user,
                'created_at'=>$review?->created_at ?? now(),'updated_at'=>now(),
            ]);
            $this->mergeRules($from,$keep);
        }
        $this->invalidate();
    }

    private static function comparison(string $name): string
    {
        $text = preg_replace(self::ARTICLE,'',$name);
        return str_replace('-','',Str::slug($text));
    }

    // Wait for the full scan so a competing article on a later page is also visible.
    private function unifyArticles(object $run): array
    {
        $active = DB::table('artist_name_rules')->where('run_id',$run->id)->whereNull('target_id');
        $rows = (clone $active)->where('id','>',$run->last_id)->orderBy('id')->limit(200)->get();
        if ($rows->isEmpty()) return ['phase'=>'review','last_id'=>0];

        $plain = [];
        foreach ($rows as $row) {
            if (!preg_match(self::ARTICLE,$row->name)) $plain[mb_strtolower($row->name)]=$row;
        }
        if (!$plain) return ['last_id'=>$rows->last()->id];

        // Prefixes narrow the database lookup. Keep accents and punctuation for the exact comparison.
        $matches = [];
        $candidates = $active->whereIn('prefix',collect($plain)->pluck('prefix')->unique()->values())->get();
        foreach ($candidates as $candidate) {
            $base = preg_replace(self::ARTICLE,'',$candidate->name,1,$count);
            $key = mb_strtolower($base);
            if ($count && isset($plain[$key])) $matches[$key][]=$candidate;
        }
        $changed = 0;
        foreach ($matches as $key=>$options) {
            if (count($options)!==1) continue;
            $from = $plain[$key]->id;
            $keep = $options[0]->id;
            $pair = ['left_id'=>min($from,$keep),'right_id'=>max($from,$keep)];
            $review = DB::table('artist_name_reviews')->where($pair)->lockForUpdate()->first();
            if ($review && $review->status!=='pending') continue;
            $decision = ['status'=>'automatic','chosen_id'=>$keep,'updated_at'=>now()];
            if ($review) {
                DB::table('artist_name_reviews')->where('id',$review->id)->update($decision);
            } else {
                DB::table('artist_name_reviews')->insert($pair+$decision+['created_at'=>now()]);
            }
            $changed += $this->mergeRules($from,$keep);
        }
        if ($changed) $this->invalidate();
        return ['last_id'=>$rows->last()->id,'changed'=>$run->changed+$changed];
    }

    private function compare(object $run): array
    {
        $active = DB::table('artist_name_rules')->where('run_id',$run->id)->whereNull('target_id');
        $rows = (clone $active)->where('id','>',$run->last_id)->orderBy('id')->limit(200)->get();
        if ($rows->isEmpty()) {
            $this->invalidate();
            return ['enabled'=>false,'phase'=>'finished'];
        }
        $buckets = [];
        $others = $active->where(fn ($query)=>$query
                ->whereIn('prefix',$rows->pluck('prefix')->unique()->values())
                ->orWhereIn('suffix',$rows->pluck('suffix')->unique()->values()))
            ->where('id','<',$rows->last()->id)->get();
        // Also catch spelling differences at the beginning of the name.
        foreach ($others as $other) {
            $slug=self::comparison($other->name);
            $buckets['p'.$other->prefix][$other->size][$other->id]=$slug;
            $buckets['s'.$other->suffix][$other->size][$other->id]=$slug;
        }
        $pairs = [];
        foreach ($rows as $row) {
            if ($row->size<4 || $row->size>255) continue;
            $name=self::comparison($row->name);
            for ($size=$row->size-2;$size<=$row->size+2;$size++) {
                $candidates = ($buckets['p'.$row->prefix][$size]??[]) + ($buckets['s'.$row->suffix][$size]??[]);
                $length=max($size,$row->size);
                $limit = $length>=16 ? 2 : ($length>=7 ? 1 : 0);
                foreach ($candidates as $id=>$other) {
                    if ($id >= $row->id || abs($size-$row->size)>$limit || levenshtein($name,$other)>$limit) continue;
                    $pairs[]=['left_id'=>$id,'right_id'=>$row->id,'created_at'=>now(),'updated_at'=>now()];
                }
            }
        }
        foreach (array_chunk($pairs,100) as $batch) DB::table('artist_name_reviews')->insertOrIgnore($batch);
        return ['last_id'=>$rows->last()->id];
    }

    public function decide(int $id,string $choice,int $user): void
    {
        DB::transaction(function () use ($id,$choice,$user) {
            $run = DB::table('artist_unification_runs')->latest('id')->lockForUpdate()->first();
            if ($run?->phase!=='finished') throw ValidationException::withMessages(['review'=>'Espera a que termine el recorrido.']);
            $review = DB::table('artist_name_reviews')->where('id',$id)->where('status','pending')->lockForUpdate()->first();
            abort_unless($review,409,'Esta propuesta ya fue revisada.');
            $keep = match ($choice) {
                'left'=>$review->left_id, 'right'=>$review->right_id, 'distinct'=>null,
            };
            $decision = ['status'=>$keep?'accepted':'distinct','chosen_id'=>$keep,'reviewed_by'=>$user,'updated_at'=>now()];
            DB::table('artist_name_reviews')->where('id',$id)->update($decision);
            if (!$keep) return;

            $from = $keep===$review->left_id ? $review->right_id : $review->left_id;
            $this->mergeRules($from,$keep);
            $this->invalidate();
        },3);
    }

    private function mergeRules(int $from,int $keep): int
    {
        $rules = DB::table('artist_name_rules')->whereIn('id',[$from,$keep])->whereNull('target_id')
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        abort_unless($rules->count()===2,409);
        // A third variant may already have been reviewed against the discarded name.
        $related = DB::table('artist_name_reviews')->whereIn('status',['distinct','pending'])
            ->where(fn ($q)=>$q->where('left_id',$from)->orWhere('right_id',$from))
            ->orderBy('id')->lockForUpdate()->get();
        foreach ($related as $other) {
            $third = $other->left_id===$from ? $other->right_id : $other->left_id;
            $pair = ['left_id'=>min($keep,$third),'right_id'=>max($keep,$third)];
            DB::table('artist_name_reviews')->insertOrIgnore($pair+['status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
            if ($other->status==='distinct') {
                DB::table('artist_name_reviews')->where($pair)->where('status','pending')
                    ->update(['status'=>'distinct','reviewed_by'=>$other->reviewed_by,'updated_at'=>now()]);
            }
        }
        DB::table('artist_name_rules')->where('id',$from)->orWhere('target_id',$from)->update(['target_id'=>$keep]);
        $moved = DB::table('albums')->where('artist_rule_id',$from)->update(['artist'=>$rules[$keep]->name,'artist_rule_id'=>$keep]);
        DB::table('artist_name_reviews')->where('status','pending')
            ->where(fn ($q)=>$q->where('left_id',$from)->orWhere('right_id',$from))
            ->update(['status'=>'obsolete','updated_at'=>now()]);
        return $moved;
    }

    private function invalidate(): void
    {
        DB::afterCommit(fn () => Cache::forget('seo:discovery:artists:v3'));
    }
}
