<?php
if(PHP_SAPI!=='cli')exit;
$source=dirname(__DIR__).'/integrations/solodiscos-woocommerce';
$target=dirname(__DIR__).'/integrations/solodiscos-woocommerce.zip';
$zip=new ZipArchive();
if($zip->open($target,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)throw new RuntimeException('No se pudo construir el ZIP.');
$files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source,FilesystemIterator::SKIP_DOTS));
foreach($files as $file){
    if(!$file->isFile())continue;
    $relative=str_replace('\\','/',substr($file->getPathname(),strlen($source)+1));
    if(str_ends_with($relative,'.backup')||str_starts_with(basename($relative),'.'))continue;
    $zip->addFile($file->getPathname(),'solodiscos-woocommerce/'.$relative);
}
$count=$zip->numFiles;$zip->close();
echo 'ZIP construido: '.$count.' archivos. SHA256 '.hash_file('sha256',$target).PHP_EOL;
