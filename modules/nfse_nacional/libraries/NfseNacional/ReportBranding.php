<?php
declare(strict_types=1);
namespace NfseNacional;

/** Reuses the active company's native Perfex logo, without remote image requests. */
final class ReportBranding
{
    public static function logo(): ?array
    {
        if (!function_exists('get_option') || !function_exists('get_upload_path_by_type')) { return null; }
        $upload=get_upload_path_by_type('company');
        if(!is_string($upload)||$upload===''){return null;}
        $root=realpath($upload);
        if (!$root || !is_dir($root)) { return null; }
        foreach (['company_logo','company_logo_dark'] as $option) {
            $name=get_option($option);
            if (!is_string($name) || $name==='' || basename($name)!==$name || strpbrk($name,"\r\n\0\\/")!==false) { continue; }
            $path=realpath($root.DIRECTORY_SEPARATOR.$name);
            if (!$path || !str_starts_with($path,$root.DIRECTORY_SEPARATOR) || !is_file($path) || !is_readable($path) || filesize($path)>8388608) { continue; }
            $bytes=@file_get_contents($path);
            if(!is_string($bytes)||$bytes===''||strlen($bytes)>8388608){continue;}
            $image=@getimagesizefromstring($bytes);
            if (!$image || !in_array($image[2],[IMAGETYPE_PNG,IMAGETYPE_JPEG],true) || $image[0]<1 || $image[1]<1 || $image[0]*$image[1]>25000000) { continue; }
            return ['bytes'=>$bytes,'path'=>$path,'type'=>$image[2]===IMAGETYPE_PNG?'PNG':'JPEG','width'=>$image[0],'height'=>$image[1]];
        }
        return null;
    }
}
