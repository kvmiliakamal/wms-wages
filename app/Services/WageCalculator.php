<?php
namespace App\Services;
use Illuminate\Validation\ValidationException;

final class WageCalculator {
    public const SLOTS = [['08:00','10:00'],['10:00','12:00'],['13:00','15:00'],['15:00','17:00']];
    public const LEGACY_SLOTS = [['08:00','10:00'],['10:00','12:00'],['12:00','14:00'],['14:00','17:00']];
    public const CATEGORIES = [
        'Housekeeping'=>['Rubbish collection','Site cleaning','Waste segregation','Material arrangement','Other housekeeping'],
        'JKR Site Office'=>[],
        'Hoarding'=>[],
        'Wash Trough'=>[],
        'Kongsi'=>[],
        'Piling'=>[],
        'Site Office'=>[],
        'Safety'=>['Safety housekeeping','Toolbox briefing','Safety inspection','Barricades & signage','Other safety work'],
        'Formwork'=>[],
    ];
    public static function minutes(string $time): int {
        [$h,$m]=array_map('intval',explode(':',$time));
        return $h*60+$m;
    }
    // Whole cents, round half up. All approved durations are whole minutes.
    public static function wage(int $minutes,int $rateCents): int {
        return intdiv($minutes*$rateCents+30,60);
    }
    public static function normalize(array $tasks,int $rate,int $otRate, ?array $existingLegacySlots=null, array $historicalPairs=[]): array {
        $result=[]; $seen=[]; $hasOt=false;
        $allowed=$existingLegacySlots??self::SLOTS;
        foreach ($tasks as $t) {
            $start=$t['start']; $end=$t['end']; $ot=(bool)$t['ot'];
            $minutes=self::minutes($end)-self::minutes($start);
            if ($minutes<=0 || isset($seen[$start]) || (!$ot && !in_array([$start,$end],$allowed,true))
                || ($ot && ($hasOt || self::minutes($start)<17*60))) {
                throw ValidationException::withMessages(['tasks'=>'Use each available regular slot at most once, with a single optional overtime period after 17:00 ending the same day.']);
            }
            // Category is required. Subcategory is no longer entered on the daily form.
            // Preserve the original subcategory for a saved slot if its main category is unchanged.
            $previous=$historicalPairs[$ot?'OT':$start]??null;
            $sameCategory=$previous!==null && $previous[0]===$t['category'];
            if (!array_key_exists($t['category'],self::CATEGORIES) && !$sameCategory) {
                throw ValidationException::withMessages(['tasks'=>'Select a valid main work category.']);
            }
            $type=$t['type']??($sameCategory?$previous[1]:'');
            if ($type!=='' && !in_array($type,self::CATEGORIES[$t['category']]??[],true)
                && (!$sameCategory || $type!==$previous[1])) {
                throw ValidationException::withMessages(['tasks'=>'The saved subcategory does not match this main category.']);
            }
            $seen[$start]=true; $hasOt=$hasOt||$ot;
            $result[]=['starts_at'=>$start.':00','ends_at'=>$end.':00','category'=>$t['category'],
                'subcategory'=>$type,'description'=>$t['detail'],'remarks'=>$t['remarks']??'','is_ot'=>$ot,
                'minutes'=>$minutes,'wage_cents'=>self::wage($minutes,$ot?$otRate:$rate)];
        }
        usort($result,fn($a,$b)=>strcmp($a['starts_at'],$b['starts_at']));
        return $result;
    }
    public static function totals(iterable $tasks): array {
        $n=$o=$basic=$ot=0;
        foreach ($tasks as $t) {
            if ($t->is_ot) {$o+=(int)$t->minutes; $ot+=(int)$t->wage_cents;}
            else {$n+=(int)$t->minutes; $basic+=(int)$t->wage_cents;}
        }
        return ['n'=>$n/60,'o'=>$o/60,'basic'=>$basic/100,'ot'=>$ot/100,'total'=>($basic+$ot)/100];
    }
}
