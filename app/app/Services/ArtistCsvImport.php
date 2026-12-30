<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ArtistCsvImport
{
    private const HEADER = ['Artista','Discos','Accion','Artistas_vinculados','Motivo','Ranking'];
    private const ACTIONS = ['CONSERVAR','UNIFICAR','CORREGIR','VINCULAR','REVISAR'];
    private const GENERIC = ['ost','varios interpretes','varios intérpretes','indefinido','varios artistas','various artists'];

    public function __construct(private ArtistMaintenance $maintenance, private ArtistUnification $unifier) {}

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['csv'=>$message]);
    }

    private function parse(UploadedFile $file): array
    {
        $stream = fopen($file->getRealPath(),'rb');
        $rows = $seen = $ranking = [];
        try {
            if (fread($stream,3)!=="\xEF\xBB\xBF") rewind($stream);
            $header = fgetcsv($stream,0,';','"','');
            if ($header!==self::HEADER) $this->fail('Usa el CSV de seis columnas en UTF-8 separado por punto y coma.');
            $line = 1;
            while (($fields=fgetcsv($stream,0,';','"',''))!==false) {
                $line++;
                if ($fields===[null]) continue;
                if ($line>30001 || count($fields)!==6 || !mb_check_encoding($fields,'UTF-8') || str_contains(implode('',$fields),"\0")) {
                    $this->fail("Fila $line inválida. El máximo es de 30.000 filas.");
                }
                [$artist,$discs,$action,$proposal,$reason,$rank] = array_map('trim',$fields);
                $action=mb_strtoupper($action);
                if ($artist==='' || mb_strlen($artist)>255 || !preg_match('/^[1-9][0-9]{0,7}$/D',$discs)
                    || !in_array($action,self::ACTIONS,true) || strlen($proposal)>10000 || strlen($reason)>10000
                    || !preg_match('/^(0|[1-9][0-9]{0,2})$/D',$rank) || (int)$rank>200) {
                    $this->fail("Revisa el artista, la cantidad de discos, la acción y el ranking de la fila $line.");
                }
                if (isset($seen[$artist])) $this->fail("Artista repetido en las filas ".$seen[$artist]." y $line.");
                $seen[$artist]=$line;
                $hash = ArtistUnification::hash($artist);
                if ((int)$rank) {
                    if (isset($ranking[$rank]) || in_array($hash,$ranking,true) || $action!=='CONSERVAR' || $proposal!==$artist) {
                        $this->fail("Puesto o identidad repetida, o nombre sin confirmar en el ranking de la fila $line.");
                    }
                    $ranking[$rank]=$hash;
                }
                if ($action==='CONSERVAR' && $proposal!==$artist) $this->fail("CONSERVAR cambia el nombre en la fila $line.");
                if ($action==='CONSERVAR' && !(int)$rank) continue;
                $rows[] = ['line'=>$line,'artist'=>$artist,'artist_hash'=>$hash,'discs'=>(int)$discs,
                    'action'=>$action,'proposal'=>$proposal,'reason'=>$reason,'ranking'=>(int)$rank ?: null];
            }
        } finally {
            fclose($stream);
        }
        if (!$seen) $this->fail('El archivo está vacío.');
        if ($ranking && count($ranking)!==200) $this->fail('El ranking debe contener los 200 puestos, del 1 al 200, o solo ceros.');
        return [count($seen),$rows];
    }

    private function directory(?array $names = null): array
    {
        $counts = [];
        foreach ($this->maintenance->directory(names:$names)->cursor() as $row) {
            $counts[$row->artist]=(int)$row->albums;
        }
        return $counts;
    }

    private function issue(array $row,array $counts,array $sources): ?string
    {
        $action=$row['action'];
        $artist=$row['artist'];
        $proposal=$row['proposal'];
        if ($action==='REVISAR') return 'La identidad necesita revisión.';
        if (!isset($counts[$artist])) return 'El nombre original ya no aparece en el listado.';
        if ($action==='CONSERVAR') return null;
        if ($counts[$artist]!==$row['discs']) return 'Cambió la cantidad de discos. Ahora hay '.$counts[$artist].'.';
        if ($action==='VINCULAR') {
            $names = array_map('trim',explode('|>',$proposal));
            if (count($names)<2 || count($names)>100) return 'Se necesitan al menos dos nombres separados por |>.';
        } else {
            if (str_contains($proposal,'|>') || $proposal===$artist) return 'Destino individual inválido.';
            $names = [$proposal];
        }
        $keys = [];
        foreach ($names as $name) {
            if ($name==='' || mb_strlen($name)>255 || CatalogNames::artist($name)===''
                || in_array(mb_strtolower(CatalogNames::artist($name)),self::GENERIC,true)) {
                return 'Destino genérico o inválido. Conserva el crédito hasta verificarlo.';
            }
            $hash=ArtistUnification::hash($name);
            if (isset($keys[$hash])) return 'Se repite un participante.';
            $keys[$hash]=true;
            if (isset($sources[$name])) return 'El destino también tiene una propuesta de cambio.';
            if ($action!=='CORREGIR' && !isset($counts[$name])) return 'Falta confirmar el nombre de '.$name;
            if ($action==='CORREGIR' && isset($counts[$name])) return 'El destino ya existe. Revisa si corresponde unificar.';
        }
        return null;
    }

    // The CSV contains totals only. Bind each approval to the exact original album IDs.
    private function candidates(array $sources): array
    {
        $ids = [];
        $query = DB::table('albums')->whereNull('merged_into_album_id')
            ->whereIn('id',CoverScanPlanner::catalogueOffers()->select('album_id'))
            ->orderBy('id')->select('id','artist');
        if (count($sources)<=25) $query->whereIn('artist',array_keys($sources));
        foreach ($query->cursor() as $album) {
            if (isset($sources[$album->artist])) $ids[$album->artist][] = (int)$album->id;
        }
        return $ids;
    }

    public function preview(UploadedFile $file,int $user): int
    {
        [$total,$rows]=$this->parse($file);
        $counts=$this->directory();
        $sources=[];
        foreach ($rows as $row) {
            if (!$row['ranking']) $sources[$row['artist']]=true;
        }
        $albums=$sources ? $this->candidates($sources) : [];
        $linked=[];
        foreach (array_chunk(array_merge([], ...array_values($albums)),400) as $part) $linked+=AlbumArtists::names($part);

        return DB::transaction(function () use ($total,$rows,$counts,$sources,$albums,$linked,$user) {
            $id=DB::table('artist_csv_imports')->insertGetId(['user_id'=>$user,'total'=>$total,'created_at'=>now()]);
            $batch=[];
            foreach ($rows as $row) {
                $note=$this->issue($row,$counts,$sources);
                $ids=$albums[$row['artist']]??[];
                $row['snapshot']=hash('sha256',implode(',',$ids));
                if (!$note && !$row['ranking'] && count($ids)!==$row['discs']) $note='Los créditos de las fichas difieren del listado.';
                if (!$note && array_intersect_key($linked,array_flip($ids))) $note='Ya existen créditos individuales. Revisa la ficha.';
                $perDisc = !$note && $row['action']==='VINCULAR';
                foreach ($perDisc ? $ids : [null] as $albumId) {
                    $batch[]=$row+['import_id'=>$id,'album_id'=>$albumId,'note'=>$note ? mb_substr($note,0,255) : null,
                        'status'=>$note?'pending':($row['ranking']?'ranking':'ready')];
                    if (count($batch)===60) {
                        DB::table('artist_csv_rows')->insert($batch);
                        $batch=[];
                    }
                }
            }
            if ($batch) DB::table('artist_csv_rows')->insert($batch);
            return $id;
        });
    }

    public function confirm(int $id,int $user,array $selected,string $mode): int
    {
        return DB::transaction(function () use ($id,$user,$selected,$mode) {
            $import=DB::table('artist_csv_imports')->where('user_id',$user)->where('id',$id)->lockForUpdate()->first();
            abort_unless($import,404);
            $rows=DB::table('artist_csv_rows')->where('import_id',$id);
            if ($mode==='ranking') {
                if ($import->ranked_at || (clone $rows)->whereNotNull('ranking')->count()!==200) {
                    $this->fail('Se requiere un ranking completo que aún no esté confirmado.');
                }
                DB::table('artist_csv_imports')->where('id',$id)->update(['ranked_at'=>now()]);
                return 200;
            }
            $changes=$rows->whereIn('id',$selected)->where('status','ready')->orderBy('id')->lockForUpdate()->get();
            if (!$selected || $changes->count()!==count($selected)) $this->fail('Selecciona propuestas disponibles y sin aplicar.');
            if ($mode==='pending') {
                DB::table('artist_csv_rows')->whereIn('id',$selected)->update(['status'=>'pending','note'=>'Enviado a revisión desde la vista previa.']);
                return $changes->count();
            }
            $this->checkRun();
            $this->applyRows($changes,$user,false);
            return $changes->count();
        },3);
    }

    private function checkRun(): void
    {
        $run = DB::table('artist_unification_runs')->latest('id')->lockForUpdate()->first();
        if ($run && $run->phase!=='finished') $this->fail('Termina el recorrido de Unificar artistas antes de aplicar cambios.');
    }

    public static function ready(int $id): \Illuminate\Database\Query\Builder
    {
        return DB::table('artist_csv_rows')->where('import_id',$id)->where('status','ready')
            ->whereNull('ranking')->whereNull('note')->whereIn('action',['UNIFICAR','CORREGIR','VINCULAR']);
    }

    public function batch(int $id,int $user,int $remaining): array
    {
        return DB::transaction(function () use ($id,$user,$remaining) {
            $import=DB::table('artist_csv_imports')->where('user_id',$user)->where('id',$id)->lockForUpdate()->first();
            abort_unless($import,404);
            $query=self::ready($id);
            // A repeated request or a second tab must not advance a different batch.
            if ((clone $query)->count()!==$remaining) {
                $this->fail('Cambió la selección. Actualiza la página para revisar el avance.');
            }
            $this->checkRun();
            $changes=$query->orderBy('id')->limit(15)->lockForUpdate()->get();
            $applied=$this->applyRows($changes,$user,true);
            return ['applied'=>$applied,'skipped'=>$changes->count()-$applied,'remaining'=>$remaining-$changes->count()];
        },3);
    }

    private function applyRows(\Illuminate\Support\Collection $changes,int $user,bool $skipConflicts): int
    {
        $sources=$changes->pluck('artist')->flip()->all();
        $names=$sources;
        foreach ($changes as $row) {
            foreach (explode('|>',$row->proposal) as $name) $names[trim($name)]=true;
        }
        $counts=$this->directory(array_keys($names));
        $albums=$this->candidates($sources);
        $applied=[];
        foreach ($changes as $row) {
            try {
                // Savepoint per proposal so a conflicting name cannot leave a partial rule.
                DB::transaction(fn()=>$this->applyRow($row,$user,$albums[$row->artist]??[],$counts));
                $applied[]=$row->id;
            } catch (ValidationException $e) {
                if (!$skipConflicts) throw $e;
                DB::table('artist_csv_rows')->where('id',$row->id)->update([
                    'note'=>mb_substr(collect($e->errors())->flatten()->first(),0,255),
                ]);
            }
        }
        if ($applied) DB::table('artist_csv_rows')->whereIn('id',$applied)
            ->update(['status'=>'applied','applied_at'=>now()]);
        return count($applied);
    }

    private function applyRow(object $row,int $user,array $ids,array $counts): void
    {
        // A sibling disc approved earlier now counts under its participants.
        // The original album IDs still identify the complete collaboration.
        if ($row->action==='VINCULAR') $counts[$row->artist]=count($ids);
        if ($this->issue((array)$row,$counts,[]) || $row->snapshot!==hash('sha256',implode(',',$ids))) {
            $this->fail("Fila $row->line. El catálogo cambió desde la vista previa. Vuelve a cargar el CSV.");
        }
        if ($row->action==='VINCULAR') {
            $album=\App\Models\Album::whereKey($row->album_id)->lockForUpdate()->first();
            if (!$album || !in_array($album->id,$ids,true) || $album->artist!==$row->artist || AlbumArtists::names([$album->id])) {
                $this->fail("Fila $row->line. El disco ya tiene otros créditos.");
            }
            AlbumArtists::save($album,array_map('trim',explode('|>',$row->proposal)));
        } else {
            if (!$ids || AlbumArtists::names($ids)) {
                $this->fail("Fila $row->line. Hay créditos nuevos en estas fichas.");
            }
            $this->unifier->importName($row->artist,$row->proposal,$user,$ids);
        }
    }

    // Keep the original ranking and follow later name unifications by their stable hash.
    public static function ranking(?int $import = null)
    {
        $import ??= DB::table('artist_csv_imports')->whereNotNull('ranked_at')
            ->orderByDesc('ranked_at')->orderByDesc('id')->value('id');
        return DB::table('artist_csv_rows as r')
            ->leftJoin('artist_name_rules as n','n.name_hash','=','r.artist_hash')
            ->leftJoin('artist_name_rules as t','t.id','=','n.target_id')
            ->where('r.import_id',$import)->whereNotNull('r.ranking')->orderBy('r.ranking')
            ->selectRaw('r.ranking, r.artist, COALESCE(t.name,n.name,r.artist) AS current_artist, r.note')->get();
    }
}
