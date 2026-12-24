<?php
namespace Database\Seeders;
use App\Models\User;
use App\Services\WageCalculator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
class DatabaseSeeder extends Seeder {
    public function run(): void {
        if (!app()->environment(['local','testing'])) throw new \RuntimeException('Demo seeding is restricted to local/testing.');
        $password=env('SITEWAGE_DEMO_PASSWORD','SiteWageDemo!2026');
        if (strlen($password)<12) throw new \RuntimeException('Set SITEWAGE_DEMO_PASSWORD to at least 12 characters.');
        DB::transaction(function()use($password) {
            User::firstOrCreate(['email'=>'admin@sitewage.test'],['name'=>'Demo Administrator','role'=>'admin','password'=>Hash::make($password)]);
            $sv=User::firstOrCreate(['email'=>'supervisor@sitewage.test'],['name'=>'Demo Supervisor','role'=>'supervisor','password'=>Hash::make($password)]);
            $projectIds=[];
            foreach(['Hospital Pulau Pinang','Site Office','Hospital Pasir Gudang'] as $p) {
                $id=DB::table('projects')->where('name',$p)->value('id');
                $projectIds[]=$id??DB::table('projects')->insertGetId(['name'=>$p,'created_at'=>now(),'updated_at'=>now()]);
            }
            $workers=[
                ['W001','Ahmad Ismail','General worker',$projectIds[0],1000,1500],
                ['W002','Kumar Raj','General worker',$projectIds[0],1100,1650],
                ['W003','Rahman Ali','General worker',$projectIds[0],1000,1500],
                ['W004','Badrul Hassan','Site operative',$projectIds[2],1200,1800],
                ['W005','Hafiz Azman','Site assistant',$projectIds[1],1100,1650],
                ['W006','Suresh Kumar','General worker',$projectIds[1],1000,1500],
                ['W007','Rizal Osman','Site operative',$projectIds[2],1200,1800],
            ];
            $categories=array_keys(WageCalculator::CATEGORIES);
            $month='2026-12-';
            $count=0;
            foreach($workers as $i=>[$id,$name,$role,$project,$rate,$ot]) {
                $existingWorker=DB::table('workers')->where('id',$id)->first();
                if ($existingWorker && (int)$existingWorker->project_id !== (int)$project) continue;
                if (!$existingWorker)
                    DB::table('workers')->insert(['id'=>$id,'name'=>$name,'designation'=>$role,'project_id'=>$project,'rate_cents'=>$rate,'ot_rate_cents'=>$ot,'created_at'=>now(),'updated_at'=>now()]);
                for($j=0;$j<7-$i;$j++) {
                    $date=$month.str_pad((string)(23-$j*2),2,'0',STR_PAD_LEFT);
                    $reportId='R'.str_pad((string)++$count,3,'0',STR_PAD_LEFT);
                    if(DB::table('work_reports')->where('id',$reportId)->orWhere(fn($q)=>$q->where('worker_id',$id)->where('work_date',$date))->exists()) continue;
                    $tasks=[];
                    foreach(WageCalculator::SLOTS as $k=>[$start,$end]) {
                        $category=$categories[($i+$j+$k)%count($categories)];$types=WageCalculator::CATEGORIES[$category];$type=$types?$types[($j+$k)%count($types)]:'';
                        $tasks[]=['start'=>$start,'end'=>$end,'category'=>$category,'type'=>$type,'detail'=>($type?:$category).' completed as assigned.','remarks'=>'Completed','ot'=>false];
                    }
                    if(($i+$j)%3===0)$tasks[]=['start'=>'17:00','end'=>$j%2?'18:30':'19:00','category'=>'Site Office','type'=>'','detail'=>'Additional site assistance','remarks'=>'Completed','ot'=>true];
                    DB::table('work_reports')->insert(['id'=>$reportId,'worker_id'=>$id,'work_date'=>$date,'project_id'=>$project,'user_id'=>$sv->id,'pic'=>'Demo Supervisor','rate_cents'=>$rate,'ot_rate_cents'=>$ot,'created_at'=>now(),'updated_at'=>now()]);
                    DB::table('work_tasks')->insert(array_map(fn($t)=>$t+['report_id'=>$reportId],WageCalculator::normalize($tasks,$rate,$ot)));
                }
            }
        });
    }
}
