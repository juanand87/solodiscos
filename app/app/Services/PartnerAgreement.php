<?php
namespace App\Services;
class PartnerAgreement {
    public function snapshot(): array {
        $plan=config('partner-plan');
        $file=base_path('integrations/solodiscos-woocommerce.zip');
        return ['plan'=>$plan,'timezone'=>config('app.timezone'),'plugin_hash'=>is_file($file)?hash_file('sha256',$file):null,
            'acceptance'=>'Declaro tener facultades para representar a esta tienda. He leído y acepto este acuerdo y lo firmo electrónicamente con mi nombre y la confirmación de mi contraseña. Entiendo que este registro no es una firma electrónica avanzada ni una intervención notarial.'];
    }
    public function hash(array $snapshot): string {return hash('sha256',json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));}
}
