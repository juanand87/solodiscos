<?php

namespace App\Services;

use MaxMind\Db\Reader;

class ClickGeolocation
{
    public function lookup(?string $ip): ?array
    {
        $empty=['city'=>null,'region'=>null,'country'=>null,'location_checked_at'=>now()];
        if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))return $empty;
        $path=config('geolocation.database');
        if(!is_readable($path))return null;
        try {
            $reader=new Reader($path);
            try {$record=$reader->get($ip);} finally {$reader->close();}
            if(!is_array($record))return $empty;
            return [
                'city'=>$this->name($record['city']['names']??[]),
                'region'=>$this->name($record['subdivisions'][0]['names']??$record['subdivisions']['names']??[]),
                'country'=>$this->name($record['country']['names']??[])??$this->text($record['country']['iso_code']??null),
                'location_checked_at'=>now(),
            ];
        }catch(\Throwable $error){
            // A missing or unreadable database must never prevent the actual click from being saved.
            return null;
        }
    }

    private function name(mixed $names): ?string
    {
        if(!is_array($names))return null;
        return $this->text($names['es']??$names['en']??null);
    }

    private function text(mixed $value): ?string
    {
        if(!is_string($value))return null;
        $value=trim(preg_replace('/[\x00-\x1F\x7F]/u','',$value));
        return $value===''?null:mb_substr($value,0,120);
    }
}
