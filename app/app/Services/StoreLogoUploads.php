<?php
namespace App\Services;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
class StoreLogoUploads {
    public function store(UploadedFile $file):array {
        $image=null;$thumb=null;
        try {
            $size=getimagesize($file->getRealPath());
            if(!$size||!in_array($size[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true)||$size[0]>3000||$size[1]>3000||$file->getSize()>2*1024*1024)throw new \RuntimeException('Invalid image');
            $image=@imagecreatefromstring(file_get_contents($file->getRealPath()));
            if(!$image)throw new \RuntimeException('Decode failed');
            $scale=min(1,600/max($size[0],$size[1]));$width=max(1,(int)round($size[0]*$scale));$height=max(1,(int)round($size[1]*$scale));
            $thumb=imagecreatetruecolor($width,$height);imagealphablending($thumb,false);imagesavealpha($thumb,true);
            imagefill($thumb,0,0,imagecolorallocatealpha($thumb,255,255,255,127));
            imagecopyresampled($thumb,$image,0,0,0,0,$width,$height,$size[0],$size[1]);
            // Re-encode raster pixels; never publish the original filename, metadata or uploaded bytes.
            ob_start();try {if(!imagepng($thumb,null,8))throw new \RuntimeException('Encode failed');$bytes=ob_get_contents();}finally{ob_end_clean();}
            $filename=bin2hex(random_bytes(16)).'.png';$path='store-logos/'.$filename;
            if(!Storage::disk('local')->put($path,$bytes))throw new \RuntimeException('Write failed');
            return ['path'=>$path,'url'=>SeoMetadata::url('/logos/tiendas/'.$filename)];
        } catch(\Throwable $e){
            throw ValidationException::withMessages(['logo_file'=>'No se pudo guardar el logo. Usa una imagen PNG, JPG o WebP de hasta 2 MB y 3000 × 3000 píxeles. Si persiste, revisa los permisos de storage/app/private.']);
        } finally {if($thumb)imagedestroy($thumb);if($image)imagedestroy($image);}
    }
}
