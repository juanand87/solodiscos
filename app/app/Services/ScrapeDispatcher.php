<?php
namespace App\Services;
use App\Models\{Store,ScrapeRun};
use App\Jobs\ScrapeStore;
use Illuminate\Support\Facades\DB;
class ScrapeDispatcher {
    public function dispatch(Store $store): bool {
        return DB::transaction(function() use($store) {
            $store=Store::whereKey($store->id)->lockForUpdate()->firstOrFail();
            if (!$store->active || $store->runs()->whereIn('status',['queued','running'])->exists()) return false;
            $resumable = in_array($store->platform,['prestashop','bigstore'],true);
            $run = $resumable ? $store->runs()->latest('id')->first() : null;
            if ($run?->status === 'failed' && $store->cycle_started_at
                && (int)$store->next_page === (int)$run->current_page
                && isset($run->continuation_state[$store->platform.'_page'])
                && preg_match('/\bcurl(?: error (?:7|18|28|35|52|55|56)\b|: \((?:7|18|28|35|52|55|56)\))/i', $run->message ?? '')) {
                $state = $run->continuation_state;
                unset($state['connection_retries']);
                $run->update(['status'=>'queued','finished_at'=>null,'continuation_state'=>$state,'message'=>'Reanudando la página '.$run->current_page.' tras un corte de conexión.']);
            } else {
                $run = ScrapeRun::create(['store_id'=>$store->id]);
            }
            ScrapeStore::dispatch($run->id)->afterCommit();
            return true;
        });
    }
}
