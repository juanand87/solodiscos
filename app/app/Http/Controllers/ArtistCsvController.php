<?php

namespace App\Http\Controllers;

use App\Services\ArtistCsvImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ArtistCsvController extends Controller
{
    public function index(Request $request)
    {
        $history=DB::table('artist_csv_imports')->where('user_id',$request->user()->id)->latest('id')->paginate(15);
        $ranking=ArtistCsvImport::ranking();
        return view('artist-maintenance.import',compact('history','ranking'));
    }

    public function upload(Request $request,ArtistCsvImport $service)
    {
        $request->validate(['csv'=>'required|file|extensions:csv|max:8192']);
        $id=$service->preview($request->file('csv'),$request->user()->id);
        return redirect()->route('admin.artists.csv.show',$id);
    }

    public function show(Request $request,int $id)
    {
        $import=DB::table('artist_csv_imports')->where('user_id',$request->user()->id)->find($id);
        abort_unless($import,404);
        $data=$request->validate([
            'status'=>'nullable|in:ready,pending,applied,ranking',
            'action'=>'nullable|in:UNIFICAR,CORREGIR,VINCULAR,REVISAR',
            'q'=>'nullable|string|max:255',
        ]);
        $base=DB::table('artist_csv_rows')->where('import_id',$id);
        $stats=(clone $base)->select('status')->selectRaw('COUNT(*) AS amount')->groupBy('status')->pluck('amount','status');
        $rankCount=(clone $base)->whereNotNull('ranking')->count();
        $summary=(clone $base)->select('action')->selectRaw('COUNT(DISTINCT line) AS amount')
            ->groupBy('action')->pluck('amount','action');
        $summary['CONSERVAR']=$import->total-$summary->except('CONSERVAR')->sum();
        $status=$data['status']??'ready';
        $ranking=$status==='ranking' ? ArtistCsvImport::ranking($id) : collect();
        $rows=null;
        if ($status!=='ranking') {
            $query=$base->leftJoin('albums','albums.id','=','artist_csv_rows.album_id')
                ->select('artist_csv_rows.*','albums.title')->where('status',$status);
            if (filled($data['action']??null)) $query->where('action',$data['action']);
            if (filled($data['q']??null)) {
                $term='%'.trim($data['q']).'%';
                $query->where(fn($q)=>$q->where('artist_csv_rows.artist','like',$term)
                    ->orWhere('proposal','like',$term)->orWhere('albums.title','like',$term));
            }
            $rows=$query->orderBy('artist_csv_rows.id')->paginate(25)->withQueryString();
        }
        $eligible=$status==='ready' ? ArtistCsvImport::ready($id)->count() : 0;
        return view('artist-maintenance.preview',compact('import','rows','status','stats','rankCount','ranking','summary','eligible'));
    }

    public function batch(Request $request,int $id,ArtistCsvImport $service)
    {
        $data=$request->validate(['confirm'=>'accepted','remaining'=>'required|integer|min:1']);
        $result=$service->batch($id,$request->user()->id,(int)$data['remaining']);
        if ($result['remaining']===0) {
            $request->session()->flash('status','Recorrido terminado. Revisa el total en Aplicados y los posibles conflictos en Por confirmar.');
        }
        return response()->json($result);
    }

    public function confirm(Request $request,int $id,ArtistCsvImport $service)
    {
        $data=$request->validate([
            'mode'=>'required|in:ranking,changes,pending',
            'confirm'=>'accepted',
            'rows'=>'exclude_if:mode,ranking|required|array|min:1|max:25',
            'rows.*'=>'integer|distinct|min:1',
        ],['confirm.accepted'=>'Marca la casilla de confirmación.','rows.required'=>'Selecciona al menos una propuesta.']);
        $mode=$data['mode'];
        $count=$service->confirm($id,$request->user()->id,$data['rows']??[],$mode);
        return back()->with('status',match($mode) {
            'ranking'=>'Ranking de 200 artistas guardado.',
            'pending'=>"$count propuestas enviadas a revisión.",
            default=>"$count cambios aplicados.",
        });
    }
}
