<?php
namespace App\Services;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class EngagementReports {
    private function metrics(array $f){
        $q=DB::table('engagement_days as d')->whereBetween('d.day',[$f['from'],$f['to']]);
        if(!empty($f['store_id']))$q->where('d.store_id',$f['store_id']);
        if(!empty($f['format']))$q->where('d.format',$f['format']);
        return $q;
    }
    private function available(array $f){
        $q=DB::table('offers as o')->join('stores as s','s.id','=','o.store_id')->where('s.active',true)->whereNull('o.excluded_reason')->whereNull('o.missing_since')
            ->whereNotNull('o.album_id')->where('o.availability','in_stock')->where('o.price','>',0)->where('o.currency','CLP')->whereIn('o.format',['cd','vinyl'])->whereIn('o.condition',['new','used'])
            ->where('o.checked_at','>=',now()->subHours(72));
        if(!empty($f['format']))$q->where('o.format',$f['format']);return $q;
    }
    public function overview(array $f, int $limit = 5): array
    {
        $viewKind=!empty($f['store_id'])?'product_view':'album_view';
        $base=$this->metrics($f);
        $counts=(clone $base)->whereIn('d.kind',[$viewKind,'click'])->select('d.kind')
            ->selectRaw('SUM(d.total) as total')->groupBy('d.kind')->pluck('total','kind');
        // Aggregate by IDs first so the database doesn't group long product titles for every day.
        $clicks=$base->where('d.kind','click')->select('d.offer_id','d.store_id','d.album_id','d.format')
            ->selectRaw('SUM(d.total) as total')->groupBy('d.offer_id','d.store_id','d.album_id','d.format');
        $topProducts=DB::query()->fromSub($clicks,'c')->join('offers as o','o.id','=','c.offer_id')->join('stores as s','s.id','=','c.store_id')
            ->select('c.*','o.title','s.name as store_name')->orderByDesc('c.total')->orderBy('c.offer_id')->limit($limit)->get();

        return ['views'=>(int)($counts[$viewKind]??0),'clicks'=>(int)($counts['click']??0),'topClicks'=>$topProducts];
    }

    public function report(array $f, bool $includeMarket = true): array {
        $viewKind=!empty($f['store_id'])?'product_view':'album_view';
        $base=$this->metrics($f);
        $overview=$this->overview($f,15);
        $topProducts=$overview['topClicks'];
        $daily=(clone $base)->whereIn('d.kind',[$viewKind,'click'])->select('d.day','d.kind')->selectRaw('SUM(d.total) as total')->groupBy('d.day','d.kind')->get()->groupBy('day');
        $started=DB::table('engagement_state')->where('id',1)->value('started_at');
        $first=Carbon::parse($f['from'])->max(Carbon::parse($started)->startOfDay());$last=Carbon::parse($f['to'])->min(now()->startOfDay());$series=[];
        for($day=$first->copy();$day->lte($last);$day->addDay()){
            $rows=$daily->get($day->toDateString(),collect())->pluck('total','kind');
            $series[]=['day'=>$day->toDateString(),'views'=>(int)($rows[$viewKind]??0),'clicks'=>(int)($rows['click']??0)];
        }
        $views=(clone $base)->where('d.kind',$viewKind)->select('d.album_id','d.format')
            ->selectRaw('SUM(d.total) as total')->groupBy('d.album_id','d.format');
        $topViews=DB::query()->fromSub($views,'v')->join('albums as a','a.id','=','v.album_id')
            ->select('v.*','a.artist','a.title')->orderByDesc('v.total')->orderBy('v.album_id')->limit(10)->get();
        $byStore=empty($f['store_id'])?(clone $base)->whereIn('d.kind',['product_view','click'])->join('stores as s','s.id','=','d.store_id')
            ->select('s.id','s.name')->selectRaw("SUM(CASE WHEN d.kind='click' THEN d.total ELSE 0 END) as clicks, SUM(CASE WHEN d.kind='product_view' THEN d.total ELSE 0 END) as views")
            ->groupBy('s.id','s.name')->orderByDesc('clicks')->limit(50)->get():collect();
        $items=$topViews->concat($topProducts);
        $marketData=[];
        if ($includeMarket) {
            $marketData=$this->marketData($f);
            $items=$items->concat($marketData['scarce'])->concat($marketData['replenish']);
        }
        $this->attachImages($items,$f);
        return $overview + ['started'=>$started,'series'=>$series,'topViews'=>$topViews,'byStore'=>$byStore] + $marketData;
    }

    private function marketData(array $f): array
    {
        $interest=$this->metrics(array_diff_key($f,['store_id'=>true]))->where('d.kind','album_view')->select('d.album_id','d.format')->selectRaw('SUM(d.total) as views')->groupBy('d.album_id','d.format');
        $sales=app(CatalogStatistics::class)->query(array_diff_key($f,['store_id'=>true,'type'=>true]),false)->where('e.type','possible_sale')
            ->select('o.album_id','o.format','o.condition')->selectRaw('SUM(e.units) as units')->groupBy('o.album_id','o.format','o.condition');
        $market=$this->available($f)->select('o.album_id','o.format','o.condition')->selectRaw('COUNT(DISTINCT o.store_id) as stores, MIN(o.price) as minimum_price')
            ->groupBy('o.album_id','o.format','o.condition');
        $scarce=DB::query()->fromSub($market,'m')->join('albums as a','a.id','=','m.album_id')
            ->leftJoinSub($interest,'i',fn($j)=>$j->on('i.album_id','=','m.album_id')->on('i.format','=','m.format'))
            ->where('m.stores','<=',2)->select('m.*','a.artist','a.title')->selectRaw('COALESCE(i.views,0) as views');
        if(!empty($f['store_id']))$scarce->whereExists(function($q)use($f){$q->selectRaw('1')->from('offers as mine')->where('mine.store_id',$f['store_id'])->whereColumn('mine.album_id','m.album_id')->whereColumn('mine.format','m.format')->whereColumn('mine.condition','m.condition');});
        $scarce=$scarce->orderBy('m.stores')->orderByDesc('views')->orderBy('m.album_id')->orderBy('m.format')->limit(15)->get();
        $out=DB::table('offers as o')->join('stores as s','s.id','=','o.store_id')->where('s.active',true)->whereNull('o.excluded_reason')->whereNull('o.missing_since')
            ->whereNotNull('o.album_id')->where('o.availability','out_of_stock')->where('o.currency','CLP')->whereIn('o.condition',['new','used'])->whereIn('o.format',['cd','vinyl'])->where('o.checked_at','>=',now()->subHours(72));
        if(!empty($f['store_id']))$out->where('o.store_id',$f['store_id']);if(!empty($f['format']))$out->where('o.format',$f['format']);
        $out->leftJoinSub($this->available($f)->select('o.store_id','o.album_id','o.format','o.condition')->distinct(),'own_available',
            fn($j)=>$j->on('own_available.store_id','=','o.store_id')->on('own_available.album_id','=','o.album_id')->on('own_available.format','=','o.format')->on('own_available.condition','=','o.condition'))
            ->whereNull('own_available.store_id');
        $out->select('o.store_id','o.album_id','o.format','o.condition','s.name as store_name')->selectRaw('MIN(o.id) as offer_id')->groupBy('o.store_id','o.album_id','o.format','o.condition','s.name');
        // The interest and sales joins below already filter demand by edition.
        // Binding every album ID three times exceeds MySQL's parameter limit on large catalogues.
        $replenish=DB::query()->fromSub($out,'x')->joinSub($market,'m',fn($j)=>$j->on('x.album_id','=','m.album_id')->on('x.format','=','m.format')->on('x.condition','=','m.condition'))
            ->join('albums as a','a.id','=','x.album_id')->leftJoinSub($interest,'i',fn($j)=>$j->on('i.album_id','=','x.album_id')->on('i.format','=','x.format'))
            ->leftJoinSub($sales,'sales',fn($j)=>$j->on('sales.album_id','=','x.album_id')->on('sales.format','=','x.format')->on('sales.condition','=','x.condition'))
            ->where(fn($q)=>$q->where('i.views','>',0)->orWhere('sales.units','>',0))->select('x.*','a.artist','a.title','m.stores')->selectRaw('COALESCE(i.views,0) as views, COALESCE(sales.units,0) as units')
            ->orderByDesc('views')->orderByDesc('units')->orderBy('x.album_id')->limit(15)->get();
        return compact('scarce','replenish');
    }

    private function attachImages(\Illuminate\Support\Collection $items,array $f): void
    {
        if ($items->isEmpty()) return;
        $covers=DB::table('offers')->whereIn('album_id',$items->pluck('album_id')->unique())->whereNotNull('image')->where('image','!=','');
        if(!empty($f['store_id']))$covers->where('store_id',$f['store_id']);
        $coverIds=$covers->selectRaw('MIN(id) as id')->groupBy('album_id','format');
        $images=DB::table('offers')->whereIn('id',$coverIds)->orWhereIn('id',$items->pluck('offer_id')->filter())->get(['id','album_id','format','image']);
        $byAlbum=$images->keyBy(fn($o)=>$o->album_id.':'.$o->format);$byOffer=$images->keyBy('id');
        foreach($items as $item)$item->image=($byOffer->get($item->offer_id??0)??$byAlbum->get($item->album_id.':'.$item->format))?->image;
    }
}
