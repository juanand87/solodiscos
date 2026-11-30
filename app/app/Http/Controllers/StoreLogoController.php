<?php
namespace App\Http\Controllers;
use Illuminate\Support\Facades\Storage;
class StoreLogoController extends Controller {
    public function __invoke(string $filename){
        abort_unless(preg_match('/^[a-f0-9]{32}\.png$/D',$filename),404);
        $disk=Storage::disk('local');$path='store-logos/'.$filename;abort_unless($disk->exists($path),404);
        return response()->file($disk->path($path),['Content-Type'=>'image/png','X-Content-Type-Options'=>'nosniff','Cache-Control'=>'public, max-age=31536000, immutable']);
    }
}
