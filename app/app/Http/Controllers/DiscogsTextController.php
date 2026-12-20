<?php

namespace App\Http\Controllers;

use App\Models\{Album,ApiIntegration};
use App\Services\{DiscogsTextPreparation,DiscogsWait,ReviewedAlbumRedirect};
use Illuminate\Http\Request;

class DiscogsTextController extends Controller
{
    public function __construct(private DiscogsTextPreparation $texts) {}

    public function show(Album $album, string $kind)
    {
        $target = $this->publicAlbum($album);
        if (!$target->is($album)) return redirect()->route('albums.info',[$target->slug,$kind],301);
        $resource = $this->texts->resource($album,$kind);
        $entry = $this->texts->entry($resource);
        $source = $this->source($entry,$resource);

        return response()->view('discogs-text', compact('album','kind','entry','resource','source'))
            ->header('X-Robots-Tag','noindex, follow')->header('Cache-Control','private, no-store');
    }

    public function requestText(Request $request, Album $album, string $kind)
    {
        $album = $this->publicAlbum($album);
        $resource = $this->texts->resource($album,$kind);
        if ($kind === 'artista' && $resource && $request->expectsJson()) {
            $entry = $this->texts->entry($resource);
            if ($entry?->status === 'ready') return $this->renderContent($entry,$this->source($entry,$resource));
        }
        $enabled = ApiIntegration::discogs()->enabled && ($kind === 'disco' || filled(config('services.argos.python')));
        $retryAfter = null;
        if ($enabled && !$resource) {
            try {
                $resource = $this->texts->resolve($album,$kind);
            } catch (DiscogsWait $wait) {
                if ($request->expectsJson()) return response()->json(['message'=>'La consulta está en pausa.','retry_after'=>$wait->seconds],429);
                return redirect()->route('albums.info',[$album->slug,$kind])
                    ->with('status',"La consulta está en pausa. Vuelve a intentar en $wait->seconds segundos.");
            } catch (\Throwable $error) {
                report($error);
                $message = 'No se pudo completar la búsqueda en este momento.';
                if ($request->expectsJson()) return response()->json(['message'=>$message],503);
                return redirect()->route('albums.info',[$album->slug,$kind])->with('status',$message);
            }
        }
        if ($resource && $enabled) {
            try {
                $this->texts->prepare($resource);
            } catch (DiscogsWait $wait) {
                $retryAfter = $wait->seconds;
                session()->flash('status',"La consulta está en pausa. Vuelve a intentar en $wait->seconds segundos.");
            } catch (\Throwable $error) {
                report($error);
                session()->flash('status','No pudimos completar la consulta. Vuelve a intentar en 30 segundos.');
            }
        } elseif (!$enabled) {
            session()->flash('status','La consulta no está disponible en este momento.');
        } else {
            session()->flash('status','No encontramos una referencia identificada para esta información.');
        }

        if ($request->expectsJson()) {
            $entry = $this->texts->entry($resource);
            if ($source = $this->source($entry,$resource)) {
                return $this->renderContent($entry,$source);
            }
            if ($entry?->status === 'failed') {
                $retryAfter ??= max(1,strtotime($entry->expires_at) - now()->timestamp);
                return response()->json(['message'=>'La consulta no está disponible por el momento.','retry_after'=>$retryAfter],429);
            }
            if ($entry?->status === 'processing') {
                return response()->json(['message'=>'Ya hay una consulta en curso.','retry_after'=>2],409);
            }
            $message = match (true) {
                !$enabled => 'La consulta no está disponible en este momento.',
                !$resource => 'No encontramos una referencia identificada para esta información.',
                default => 'Aún no hay información adicional para esta referencia.',
            };
            return response()->json(['message'=>$message]);
        }

        return redirect()->route('albums.info',[$album->slug,$kind]);
    }

    private function source(?object $entry, ?string $resource): ?string
    {
        if (!$resource || !in_array($entry?->status,['ready','album_details'],true)) return null;

        return 'https://www.discogs.com/'.str_replace(['artists/','masters/','releases/'],['artist/','master/','release/'],$resource);
    }

    private function renderContent(object $entry, string $source): \Illuminate\Http\JsonResponse
    {
        return response()->json(['html'=>view('storefront.discogs-info-content',compact('entry','source'))->render()]);
    }

    private function publicAlbum(Album $album): Album
    {
        if ($album->offers()->discoverable()->exists()) return $album;

        return app(ReviewedAlbumRedirect::class)->target($album,null)[0] ?? abort(404);
    }
}
