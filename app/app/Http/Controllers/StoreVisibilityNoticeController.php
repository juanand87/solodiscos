<?php
namespace App\Http\Controllers;
use App\Models\{Store,StoreVisibilityNotice};
use App\Services\StoreVisibilityNotices;
use App\Mail\StoreVisibilityChanged;
class StoreVisibilityNoticeController extends Controller {
    public function preview(Store $store,StoreVisibilityNotice $notice){
        abort_unless($notice->store_id===$store->id,404);
        return response((new StoreVisibilityChanged($notice))->render())->header('Cache-Control','no-store, private');
    }
    public function retry(Store $store,StoreVisibilityNotice $notice,StoreVisibilityNotices $notices){
        abort_unless($notice->store_id===$store->id,404);
        $ok=$notices->retry($notice);
        return redirect()->route('stores.edit',$store)->with('status',$ok?'Aviso en cola para envío.':'No se encoló otro envío: falta un correo o el aviso ya fue procesado.');
    }
}
