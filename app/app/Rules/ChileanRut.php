<?php
namespace App\Rules;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
class ChileanRut implements ValidationRule {
    public static function normalize(string $value): string {return strtoupper(str_replace(['.',' '],'',trim($value)));}
    public function validate(string $attribute,mixed $value,Closure $fail): void {
        $rut=self::normalize((string)$value);
        if(!preg_match('/^([1-9][0-9]{5,8})-([0-9K])$/D',$rut,$parts)){$fail('Ingresa un RUT válido con guion y dígito verificador.');return;}
        $sum=0;$factor=2;
        foreach(str_split(strrev($parts[1])) as $digit){$sum+=(int)$digit*$factor;$factor=$factor===7?2:$factor+1;}
        $digit=11-($sum%11);$expected=$digit===11?'0':($digit===10?'K':(string)$digit);
        if($expected!==$parts[2])$fail('El dígito verificador del RUT no coincide.');
    }
}
