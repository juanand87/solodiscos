<?php
namespace App\Http\Controllers;
use App\Models\{Album,AvailabilityAlert,Offer};
use App\Services\{AvailabilityReminderSender,BackInStockReport};
use Illuminate\Http\Request;
class BackInStockController extends Controller {
    public function index(Request $r,BackInStockReport $report){
        AvailabilityAlert::pruneExpired();
        $filters=$r->validate(['tab'=>'nullable|in:waiting,all','q'=>'nullable|string|max:120']);$tab=$filters['tab']??'waiting';
        $query=$report->query($tab);
        if(!empty($filters['q']))$query->where(fn($q)=>$q->where('a.title','like','%'.$filters['q'].'%')->orWhere('a.artist','like','%'.$filters['q'].'%'));
        $rows=$query->orderByDesc('returns.returned_at')->orderBy('a.artist')->orderBy('o.album_id')->orderBy('o.format')->paginate(25)->withQueryString();
        return response()->view('back-in-stock.index',compact('rows','tab'))->header('Cache-Control','no-store, private');
    }
    public function review(Album $album,string $format){
        $offers=Offer::available()->where('album_id',$album->id)->where('format',$format)->with('store')->orderBy('price')->get();
        $recipients=AvailabilityAlert::where('album_id',$album->id)->where('format',$format)->whereNotNull('confirmed_at')->whereNull('notified_at')->whereNull('cancelled_at')->orderBy('id')->paginate(20,['*'],'page',1);
        return response()->view('back-in-stock.review',compact('album','format','offers','recipients'))->header('Cache-Control','no-store, private');
    }
    public function send(Album $album,string $format,AvailabilityReminderSender $sender){
        try{$result=$sender->send($album->id,$format,20);}
        catch(\Throwable $error){return back()->withErrors(['reminders'=>'No se pudo iniciar el envío. Revisa la configuración de Correo SMTP.']);}
        return back()->with('status','Recordatorios enviados: '.$result['sent'].'. Fallidos: '.$result['failed'].'. Los pendientes se conservan para reintentar.');
    }
}
