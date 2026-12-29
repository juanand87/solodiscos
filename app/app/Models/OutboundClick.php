<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
class OutboundClick extends Model {
    public const QUALITY_LABELS = [
        'likely'=>'Probablemente humanos',
        'unverified'=>'Sin verificar',
        'suspicious'=>'Sospechosos',
    ];

    public static function forReport(array $filters): \Illuminate\Database\Eloquent\Builder
    {
        $query = self::query()->where('clicked_at','>=',now()->subDays(30))
            ->whereBetween('clicked_at',[$filters['from'].' 00:00:00',$filters['to'].' 23:59:59']);
        foreach (['store_id','format','offer_id'] as $field) {
            if (!empty($filters[$field])) $query->where($field,$filters[$field]);
        }
        return $query;
    }

    public static function hasVisibleTimeColumns(): bool
    {
        return Schema::hasColumns('outbound_clicks', ['quality','visible_ms']);
    }

    public static function breakdown(array $filters, ?bool $hasVisibleTime = null): array
    {
        $query = self::forReport($filters)->toBase();
        $hasVisibleTime ??= self::hasVisibleTimeColumns();
        $rows = $hasVisibleTime
            ? $query->select('quality')->selectRaw('COUNT(*) as total, AVG(visible_ms) as average_ms')
                ->groupBy('quality')->get()->keyBy('quality')
            : collect(['unverified'=>(object)['total'=>$query->count()]]);
        $result = [];
        foreach (self::QUALITY_LABELS as $key=>$label) {
            $row = $rows->get($key);
            $result[$key] = ['label'=>$label,'total'=>(int)($row->total??0),'average'=>$row->average_ms??null];
        }
        return $result;
    }

    public static function durationLabel(?float $ms): string
    {
        if ($ms === null) return 'Sin medición';
        if ($ms > 0 && $ms < 10) return '< 0,01 s';
        return number_format(floor($ms/10)/100,2,',','.').' s';
    }

    public $timestamps=false;
    protected $guarded=[];
    protected $hidden=['ip'];
    protected function casts(): array {return ['ip'=>'encrypted','clicked_at'=>'datetime','location_checked_at'=>'datetime'];}
    public function locationLabel(): string {
        $parts=array_unique(array_filter([$this->city,$this->region,$this->country]));
        return $parts?implode(' · ',$parts):'No disponible';
    }
}
