<?php

namespace App\Http\Controllers;

use App\Services\ArtistMaintenance;
use Illuminate\Http\Request;

class ArtistMaintenanceController extends Controller
{
    public function index(Request $request, ArtistMaintenance $maintenance)
    {
        $data = $request->validate(['q'=>'nullable|string|max:150']);
        $query = $maintenance->directory();
        if (filled($data['q'] ?? null)) {
            $query->whereRaw('LOWER(albums.artist) LIKE ?', ['%'.mb_strtolower(trim($data['q'])).'%']);
        }

        return view('artist-maintenance.index', ['artists'=>$query->paginate(40)->withQueryString()]);
    }

    public function biographies(Request $request, ArtistMaintenance $maintenance)
    {
        $data = $request->validate(['status'=>'nullable|in:pending,running,ready,missing,failed']);
        $items = $maintenance->items('biographies')
            ->leftJoin('discogs_texts','discogs_texts.resource','=','artist_maintenance_items.resource')
            ->select('artist_maintenance_items.*','discogs_texts.expires_at as biography_expires_at');
        if (filled($data['status'] ?? null)) $items->where('artist_maintenance_items.status',$data['status']);

        $integration = \App\Models\ApiIntegration::discogs();
        return view('artist-maintenance.biographies', [
            'items'=>$items->orderBy('artist_maintenance_items.artist')->paginate(40)->withQueryString(),
            'progress'=>$maintenance->progress('biographies'),
            'configured'=>$integration->enabled && filled($integration->secret) && filled(config('services.argos.python')),
        ]);
    }

    public function control(string $kind, string $action, ArtistMaintenance $maintenance)
    {
        if (!$maintenance->canRun($kind) && $action !== 'pause') {
            return redirect()->route('admin.artists.biographies')->with('status','Recorrido automático en pausa.');
        }
        $maintenance->control($kind,$action);

        return redirect()->route($kind === 'covers' ? 'covers.index' : 'admin.artists.biographies')
            ->with('status',$action === 'pause' ? 'Recorrido en pausa.' : 'Recorrido habilitado. El cron continuará desde el avance guardado.');
    }

    public function progress(string $kind, ArtistMaintenance $maintenance)
    {
        return response()->json($maintenance->progress($kind))->header('Cache-Control','no-store, private');
    }
}
