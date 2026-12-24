<?php
namespace App\Http\Controllers;

use App\Services\WageCalculator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class WorkspaceController {
    private function admin(Request $r): void { abort_unless($r->user()->isAdmin(),403); }
    private function reportQuery(Request $r) {
        return DB::table('work_reports as r')->join('projects as p','r.project_id','=','p.id')
            ->select('r.*','p.name as project')
            ->when(!$r->user()->isAdmin(),fn($q)=>$q->where('r.user_id',$r->user()->id));
    }
    private function visibleReport(Request $r,string $id) {
        return $this->reportQuery($r)->where('r.id',$id)->first() ?? abort(404);
    }
    public function index(Request $r) {
        return view('workspace',['boot'=>$this->payload($r),'user'=>$r->user()]);
    }
    public function data(Request $r) { return response()->json($this->payload($r)); }
    public function apiMeta(Request $r) {
        return response()->json([
            'categories'=>array_keys(WageCalculator::CATEGORIES),
            'slots'=>WageCalculator::SLOTS,
            'today'=>now()->toDateString(),
            'user'=>['id'=>$r->user()->id,'name'=>$r->user()->name,'email'=>$r->user()->email,'role'=>$r->user()->role],
        ]);
    }
    public function apiWorkspace(Request $r) {
        return response()->json($this->payload($r)+[
            'categories'=>array_keys(WageCalculator::CATEGORIES),
            'slots'=>WageCalculator::SLOTS,
        ]);
    }
    public function apiProjects() {
        $counts=DB::table('workers')->selectRaw('project_id, COUNT(*) as total')->groupBy('project_id')->pluck('total','project_id');
        $projects=DB::table('projects')->orderBy('id')->get()->map(fn($p)=>[
            'id'=>$p->id,'name'=>$p->name,'workerCount'=>(int)($counts[$p->id]??0),
        ])->values();
        return response()->json(['projects'=>$projects]);
    }
    public function apiWorkers(Request $r) {
        $project=$r->query('project');
        $workers=collect($this->payload($r)['workers'])
            ->when($project,fn($c)=>$c->where('project',$project)->values());
        return response()->json(['workers'=>$workers]);
    }
    public function apiReports(Request $r) {
        $data=$this->payload($r);
        $workersById=collect($data['workers'])->keyBy('id');
        $date=$r->query('date'); $month=$r->query('month'); $project=$r->query('project');
        $worker=$r->query('worker'); $category=$r->query('category'); $search=strtolower(trim((string)$r->query('search','')));
        $reports=collect($data['reports'])->filter(function($rep)use($date,$month,$project,$worker,$category,$search,$workersById){
            if ($date && $rep['date']!==$date) return false;
            if ($month && !str_starts_with($rep['date'],$month)) return false;
            if ($project && $rep['project']!==$project) return false;
            if ($worker && $rep['worker']!==$worker) return false;
            if ($category && !collect($rep['tasks'])->contains(fn($t)=>$t['category']===$category)) return false;
            if ($search!=='') {
                $haystack=strtolower(implode(' ',[
                    $rep['id'],
                    $workersById->get($rep['worker'])['name']??'',
                    ...collect($rep['tasks'])->map(fn($t)=>($t['category']??'').' '.($t['type']??'').' '.($t['detail']??''))->all(),
                ]));
                if (!str_contains($haystack,$search)) return false;
            }
            return true;
        })->values();
        return response()->json(['reports'=>$reports]);
    }
    public function apiReportShow(Request $r,string $id) {
        $this->visibleReport($r,$id);
        $report=collect($this->payload($r)['reports'])->firstWhere('id',$id)??abort(404);
        return response()->json(['report'=>$report]);
    }
    private function payload(Request $r): array {
        $isApi=$r->is('api/*');
        $workerPhotoRoute=$isApi?'api.workers.photo':'workers.photo';
        $workPhotoRoute=$isApi?'api.photos.show':'photos.show';
        $workers=DB::table('workers as w')->join('projects as p','w.project_id','=','p.id')
            ->select('w.*','p.name as project')->orderBy('w.id')->get()->map(fn($w)=>[
                'id'=>$w->id,'name'=>$w->name,'project'=>$w->project,'role'=>$w->designation,
                'rate'=>$w->rate_cents/100,'ot'=>$w->ot_rate_cents/100,
                'profilePhoto'=>!empty($w->profile_photo_path) ? route($workerPhotoRoute,['worker'=>$w->id,'v'=>basename($w->profile_photo_path)],false) : null,
            ])->values();
        $rows=$this->reportQuery($r)->orderByDesc('r.work_date')->get();
        $ids=$rows->pluck('id')->all();
        $tasks=DB::table('work_tasks')->whereIn('report_id',$ids)->orderBy('starts_at')->get()->groupBy('report_id');
        $photos=DB::table('work_photos')->whereIn('report_id',$ids)->orderBy('id')->get()->groupBy('report_id');
        $photoPayload=fn($p)=>['id'=>$p->id,'name'=>$p->name,'data'=>route($workPhotoRoute,['photo'=>$p->id],false)];
        $reports=$rows->map(function($r)use($tasks,$photos,$photoPayload){
            $ts=$tasks->get($r->id,collect());
            $rp=$photos->get($r->id,collect());
            $byTask=$rp->whereNotNull('task_id')->groupBy('task_id');
            return [
                'id'=>$r->id,'worker'=>$r->worker_id,'project'=>$r->project,'date'=>$r->work_date,
                'pic'=>$r->pic,'rate'=>$r->rate_cents/100,'otRate'=>$r->ot_rate_cents/100,
                'calculation'=>WageCalculator::totals($ts),
                'legacySchedule'=>$ts->contains(fn($t)=>!$t->is_ot && !in_array([substr($t->starts_at,0,5),substr($t->ends_at,0,5)],WageCalculator::SLOTS,true)),
                'tasks'=>$ts->map(fn($t)=>['start'=>substr($t->starts_at,0,5),'end'=>substr($t->ends_at,0,5),
                    'category'=>$t->category,'type'=>$t->subcategory,'detail'=>$t->description,
                    'remarks'=>$t->remarks,'ot'=>(bool)$t->is_ot,'wage'=>$t->wage_cents/100,
                    'photos'=>$byTask->get($t->id,collect())->map($photoPayload)->values()])->values(),
                'photos'=>$rp->whereNull('task_id')->map($photoPayload)->values(),
            ];
        })->values();
        return ['workers'=>$workers,'reports'=>$reports,'projects'=>DB::table('projects')->orderBy('id')->pluck('name'),
            'user'=>['name'=>$r->user()->name,'role'=>$r->user()->role],'today'=>now()->toDateString()];
    }
    public function monthly(Request $r) {
        $this->admin($r);
        $v=$r->validate(['month'=>'required|date_format:Y-m','worker'=>'nullable|string|max:32','project'=>'required|string|max:150|exists:projects,name']);
        $start=$v['month'].'-01'; $end=\Illuminate\Support\Carbon::parse($start)->addMonth()->toDateString();
        $query=DB::table('work_reports as r')->join('work_tasks as t','r.id','=','t.report_id')
            ->join('workers as w','w.id','=','r.worker_id')->join('projects as p','p.id','=','r.project_id')
            ->where('r.work_date','>=',$start)->where('r.work_date','<',$end)
            ->when(!empty($v['worker']),fn($q)=>$q->where('r.worker_id',$v['worker']))
            ->where('p.name',$v['project']);
        $rows=(clone $query)->selectRaw('r.worker_id, w.name, COUNT(DISTINCT r.work_date) AS days, COUNT(t.id) AS tasks,
            SUM(CASE WHEN t.is_ot=0 THEN t.minutes ELSE 0 END) AS normal_minutes,
            SUM(CASE WHEN t.is_ot=1 THEN t.minutes ELSE 0 END) AS overtime_minutes,
            SUM(CASE WHEN t.is_ot=0 THEN t.wage_cents ELSE 0 END) AS basic_cents,
            SUM(CASE WHEN t.is_ot=1 THEN t.wage_cents ELSE 0 END) AS overtime_cents')
            ->groupBy('r.worker_id','w.name')->orderBy('w.name')->get()->map(fn($x)=>[
                'worker'=>$x->worker_id,'name'=>$x->name,'days'=>(int)$x->days,'tasks'=>(int)$x->tasks,
                'normalHours'=>(int)$x->normal_minutes/60,'overtimeHours'=>(int)$x->overtime_minutes/60,
                'basicWages'=>(int)$x->basic_cents/100,'overtimeWages'=>(int)$x->overtime_cents/100,
                'totalWages'=>((int)$x->basic_cents+(int)$x->overtime_cents)/100
            ])->values();
        $work=(clone $query)->selectRaw('t.category, COUNT(t.id) AS entries, SUM(t.minutes) AS minutes')
            ->groupBy('t.category')->orderBy('t.category')->get()->map(fn($x)=>['category'=>$x->category,'entries'=>(int)$x->entries,'hours'=>(int)$x->minutes/60])->values();
        return response()->json(['month'=>$v['month'],'project'=>$v['project'],'workers'=>$rows,'work'=>$work,'totalWages'=>$rows->sum('totalWages')]);
    }
    public function saveReport(Request $r,?string $id=null) {
        $old=$id?$this->visibleReport($r,$id):null;
        $v=$r->validate([
            'worker'=>'required|string|exists:workers,id','project'=>'required|string|exists:projects,name','date'=>'required|date_format:Y-m-d',
            'pic'=>'required|string|max:150','tasks'=>'required|array|min:1|max:5',
            'tasks.*.start'=>'required|date_format:H:i','tasks.*.end'=>'required|date_format:H:i',
            'tasks.*.category'=>'required|string|max:60','tasks.*.type'=>'nullable|string|max:100',
            'tasks.*.detail'=>'required|string|max:2000','tasks.*.remarks'=>'nullable|string|max:500','tasks.*.ot'=>'required|boolean',
            'tasks.*.photos'=>'required|array|min:1|max:5','tasks.*.photos.*.id'=>'nullable|integer',
            'tasks.*.photos.*.name'=>'required|string|max:180','tasks.*.photos.*.data'=>'required|string|max:2500000',
            // Top-level photos are legacy evidence only; new photos belong to tasks.
            'photos'=>'present|array|max:5','photos.*.id'=>'required|integer','photos.*.name'=>'required|string|max:180',
            'photos.*.data'=>'required|string|max:2500000',
        ], [
            'tasks.*.photos.required'=>'Attach at least one photo to every selected work activity, including overtime.',
            'tasks.*.photos.min'=>'Attach at least one photo to every selected work activity, including overtime.',
        ]);
        // Historical report-level evidence does not consume the five activity-photo places.
        $photoCount=array_sum(array_map(fn($t)=>count($t['photos']),$v['tasks']));
        if ($photoCount>5) throw ValidationException::withMessages(['photos'=>'A daily report can contain up to 5 activity photos. Keep at least one photo in every selected slot.']);
        $w=DB::table('workers')->where('id',$v['worker'])->first();
        $projectId=DB::table('projects')->where('name',$v['project'])->value('id');
        // Never record a worker at an unrelated project. Historical report identity stays fixed.
        if (!$old && (int)$w->project_id !== (int)$projectId) {
            throw ValidationException::withMessages(['worker'=>'This worker is not assigned to the selected project.']);
        }
        if ($old && ($old->worker_id !== $v['worker'] || (int)$old->project_id !== (int)$projectId || $old->work_date !== $v['date'])) {
            throw ValidationException::withMessages(['worker'=>'The worker, project and work date of an existing report cannot be changed.']);
        }
        $legacySlots=null;
        if ($old) {
            $saved=DB::table('work_tasks')->where('report_id',$id)->where('is_ot',false)->get()
                ->map(fn($t)=>[substr($t->starts_at,0,5),substr($t->ends_at,0,5)])->all();
            if (array_diff(array_map(fn($s)=>implode('-',$s),$saved),array_map(fn($s)=>implode('-',$s),WageCalculator::SLOTS))) {
                // Preserve all previously recorded legacy slots rather than silently cutting paid hours.
                // Do not permit additional non-two-hour slots.
                $legacySlots=array_values(array_filter(WageCalculator::LEGACY_SLOTS,fn($s)=>WageCalculator::minutes($s[1])-WageCalculator::minutes($s[0])===120 || in_array($s,$saved,true)));
            }
        }
        // Use stored historical rate on edits to the same worker; never trust client-supplied rates.
        $rate=$old && $old->worker_id===$w->id ? (int)$old->rate_cents : (int)$w->rate_cents;
        $otRate=$old && $old->worker_id===$w->id ? (int)$old->ot_rate_cents : (int)$w->ot_rate_cents;
        $reportId=$id??'R'.strtoupper(Str::random(12));
        $newFiles=[]; $deleteFiles=[];
        try {
            DB::transaction(function()use($r,$old,$reportId,$v,$projectId,$rate,$otRate,$legacySlots,&$newFiles,&$deleteFiles) {
                if (!$old) {
                    $assigned=DB::table('workers')->where('id',$v['worker'])->lockForUpdate()->first();
                    if (!$assigned || (int)$assigned->project_id !== (int)$projectId)
                        throw ValidationException::withMessages(['worker'=>'The worker is no longer assigned to this project. Refresh and select a current worker.']);
                }
                if ($old) {
                    $locked=DB::table('work_reports')->where('id',$reportId)->lockForUpdate()->first();
                    abort_unless($locked,404);
                }
                $historicalPairs=[];
                if ($old) {
                    foreach (DB::table('work_tasks')->where('report_id',$reportId)->get() as $t)
                        $historicalPairs[$t->is_ot?'OT':substr($t->starts_at,0,5)]=[$t->category,$t->subcategory];
                }
                $tasks=WageCalculator::normalize($v['tasks'],$rate,$otRate,$legacySlots,$historicalPairs);
                $record=['worker_id'=>$v['worker'],'project_id'=>$projectId,'work_date'=>$v['date'],'pic'=>$v['pic'],
                    'rate_cents'=>$rate,'ot_rate_cents'=>$otRate,'updated_at'=>now()];
                if ($old) DB::table('work_reports')->where('id',$reportId)->update($record);
                else DB::table('work_reports')->insert($record+['id'=>$reportId,'user_id'=>$r->user()->id,'created_at'=>now()]);
                // The overtime slot is a single logical activity, even when its time is edited.
                $slotKey=fn($start,$ot)=>$ot?'OT':substr($start,0,5);
                $existing=DB::table('work_photos')->where('report_id',$reportId)->get()->keyBy('id');
                $oldTaskSlots=DB::table('work_tasks')->where('report_id',$reportId)->get()
                    ->mapWithKeys(fn($t)=>[$t->id=>$slotKey($t->starts_at,$t->is_ot)]);
                // Validate photo ownership and original slot before rebuilding task rows.
                $submitted=[];
                foreach ($v['photos'] as $p) $submitted[]=['photo'=>$p,'slot'=>null];
                foreach ($v['tasks'] as $t) foreach ($t['photos'] as $p)
                    $submitted[]=['photo'=>$p,'slot'=>$slotKey($t['start'],$t['ot'])];
                $keep=[];
                foreach ($submitted as $entry) {
                    $p=$entry['photo'];
                    if (!empty($p['id'])) {
                        $pid=(int)$p['id']; $original=$existing->get($pid);
                        if (!$original || isset($keep[$pid]))
                            throw ValidationException::withMessages(['photos'=>'Invalid or duplicate existing photo.']);
                        $originalSlot=$original->task_id===null?null:$oldTaskSlots->get($original->task_id);
                        if ($originalSlot!==$entry['slot'])
                            throw ValidationException::withMessages(['photos'=>'An existing photo must stay with its original activity.']);
                        $keep[$pid]=true;
                    }
                }
                // The migration uses ON DELETE SET NULL, so no photo or file is lost while rebuilding.
                DB::table('work_tasks')->where('report_id',$reportId)->delete();
                $newTaskIds=[];
                foreach ($tasks as $t) {
                    $newTaskIds[$slotKey($t['starts_at'],$t['is_ot'])]=DB::table('work_tasks')->insertGetId($t+['report_id'=>$reportId]);
                }
                foreach ($submitted as $entry) {
                    $p=$entry['photo']; $taskId=$entry['slot']===null?null:$newTaskIds[$entry['slot']];
                    if (!empty($p['id'])) {
                        DB::table('work_photos')->where('id',(int)$p['id'])->update(['task_id'=>$taskId]);
                        continue;
                    }
                    if ($taskId===null) throw ValidationException::withMessages(['photos'=>'Upload new photos within a work activity.']);
                    if (!preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#D',$p['data'],$m)) throw ValidationException::withMessages(['photos'=>'Invalid image encoding.']);
                    $bytes=base64_decode($m[2],true); $image=$bytes===false?false:@getimagesizefromstring($bytes);
                    if (!$image || strlen($bytes)>1800000 || !in_array($image['mime'],['image/jpeg','image/png','image/webp'],true)
                        || $image['mime']!=='image/'.$m[1] || $image[0]>4000 || $image[1]>4000) throw ValidationException::withMessages(['photos'=>'Use a valid JPEG, PNG or WebP up to 1.8 MB and 4000×4000 pixels.']);
                    $path='work-photos/'.Str::uuid().'.'.$m[1];
                    $newFiles[]=$path;
                    if (!Storage::disk('local')->put($path,$bytes)) throw new \RuntimeException('Unable to store photo.');
                    DB::table('work_photos')->insert(['report_id'=>$reportId,'task_id'=>$taskId,'name'=>$p['name'],'path'=>$path,'mime'=>$image['mime']]);
                }
                foreach ($existing as $p) if (!isset($keep[$p->id])) {
                    DB::table('work_photos')->where('id',$p->id)->delete(); $deleteFiles[]=$p->path;
                }
            });
        } catch (UniqueConstraintViolationException $e) {
            foreach($newFiles as $path) Storage::disk('local')->delete($path);
            throw ValidationException::withMessages(['date'=>'A report already exists for this worker and date. Edit the existing report.']);
        } catch (Throwable $e) {
            foreach($newFiles as $path) Storage::disk('local')->delete($path);
            throw $e;
        }
        foreach($deleteFiles as $path) {try {Storage::disk('local')->delete($path);}catch(Throwable $e){report($e);}}
        return response()->json(['id'=>$reportId,'data'=>$this->payload($r)],$old?200:201);
    }
    public function deleteReport(Request $r,string $id) {
        $this->visibleReport($r,$id);
        $paths=DB::transaction(function()use($id) {
            $locked=DB::table('work_reports')->where('id',$id)->lockForUpdate()->first(); abort_unless($locked,404);
            $paths=DB::table('work_photos')->where('report_id',$id)->pluck('path');
            DB::table('work_reports')->where('id',$id)->delete();
            return $paths;
        });
        foreach($paths as $path) {try{Storage::disk('local')->delete($path);}catch(Throwable $e){report($e);}}
        return response()->json(['data'=>$this->payload($r)]);
    }
    public function saveWorker(Request $r,?string $id=null) {
        $this->admin($r);
        $v=$r->validate(['id'=>['required','string','max:32','regex:/^[A-Za-z0-9_-]+$/',Rule::unique('workers','id')->ignore($id,'id')],
            'name'=>'required|string|max:150','role'=>'required|string|max:100','project'=>'required|string|exists:projects,name',
            'rate'=>'required|numeric|min:0|max:10000|decimal:0,2','ot'=>'required|numeric|min:0|max:10000|decimal:0,2',
            'profilePhoto'=>'nullable|string|max:2500000','removePhoto'=>'sometimes|boolean']);
        if ($id!==null) abort_unless($id===$v['id'],404);
        $photo=$this->decodeWorkerProfilePhoto($v);
        $record=['name'=>$v['name'],'designation'=>$v['role'],'project_id'=>DB::table('projects')->where('name',$v['project'])->value('id'),
            'rate_cents'=>(int)round($v['rate']*100),'ot_rate_cents'=>(int)round($v['ot']*100),'updated_at'=>now()];
        $newFile=null;$oldFile=null;
        try {
            DB::transaction(function() use ($id,$v,$record,$photo,&$newFile,&$oldFile) {
                $existing=$id===null?null:DB::table('workers')->where('id',$id)->lockForUpdate()->first();
                if ($id!==null) abort_unless($existing,404);
                $record+=$this->workerProfilePhotoChanges($existing,$photo,!empty($v['removePhoto']),$newFile,$oldFile);
                if ($id!==null) DB::table('workers')->where('id',$id)->update($record);
                else DB::table('workers')->insert($record+['id'=>$v['id'],'created_at'=>now()]);
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($newFile) $this->deleteProfileFile($newFile);
            throw ValidationException::withMessages(['id'=>'Worker ID must be unique.']);
        } catch (Throwable $e) {
            if ($newFile) $this->deleteProfileFile($newFile);
            throw $e;
        }
        if ($oldFile&&$oldFile!==$newFile) $this->deleteProfileFile($oldFile);
        return response()->json(['data'=>$this->payload($r)]);
    }
    private function decodeWorkerProfilePhoto(array $v): ?array {
        if (!empty($v['profilePhoto'])&&!empty($v['removePhoto']))
            throw ValidationException::withMessages(['profilePhoto'=>'Choose either a replacement photo or remove the current photo.']);
        $photo=null;
        if (!empty($v['profilePhoto'])) {
            if (!preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#D',$v['profilePhoto'],$m))
                throw ValidationException::withMessages(['profilePhoto'=>'Choose a JPEG, PNG or WebP profile photo.']);
            $bytes=base64_decode($m[2],true);
            $info=$bytes===false?false:@getimagesizefromstring($bytes);
            if (!$info || strlen($bytes)>1800000 || $info['mime']!=='image/'.$m[1] || $info[0]>4000 || $info[1]>4000)
                throw ValidationException::withMessages(['profilePhoto'=>'Use a valid JPEG, PNG or WebP image up to 1.8 MB and 4000×4000 pixels.']);
            $photo=['bytes'=>$bytes,'mime'=>$info['mime'],'extension'=>$m[1]];
        }
        return $photo;
    }
    private function workerProfilePhotoChanges(?object $existing,?array $photo,bool $remove,?string &$newFile,?string &$oldFile): array {
        if ($photo!==null) {
            $newFile='worker-profile-photos/'.Str::uuid().'.'.$photo['extension'];
            if (!Storage::disk('local')->put($newFile,$photo['bytes'])) throw new \RuntimeException('Unable to store profile photo.');
            $oldFile=$existing?->profile_photo_path;
            return ['profile_photo_path'=>$newFile,'profile_photo_mime'=>$photo['mime']];
        }
        if ($remove&&$existing) {
            $oldFile=$existing->profile_photo_path;
            return ['profile_photo_path'=>null,'profile_photo_mime'=>null];
        }
        return [];
    }
    public function updateWorkerPhoto(Request $r,string $worker) {
        $this->admin($r);
        $v=$r->validate(['profilePhoto'=>'nullable|string|max:2500000','removePhoto'=>'sometimes|boolean']);
        $photo=$this->decodeWorkerProfilePhoto($v);
        if ($photo===null&&empty($v['removePhoto']))
            throw ValidationException::withMessages(['profilePhoto'=>'Choose a new picture or remove the current picture.']);
        $newFile=null;$oldFile=null;
        try {
            DB::transaction(function() use ($worker,$photo,$v,&$newFile,&$oldFile) {
                $existing=DB::table('workers')->where('id',$worker)->lockForUpdate()->first();
                abort_unless($existing,404);
                $changes=$this->workerProfilePhotoChanges($existing,$photo,!empty($v['removePhoto']),$newFile,$oldFile);
                DB::table('workers')->where('id',$worker)->update($changes+['updated_at'=>now()]);
            });
        } catch (Throwable $e) {
            if ($newFile) $this->deleteProfileFile($newFile);
            throw $e;
        }
        if ($oldFile&&$oldFile!==$newFile) $this->deleteProfileFile($oldFile);
        return response()->json(['data'=>$this->payload($r)]);
    }
    private function deleteProfileFile(string $path): void {
        try { Storage::disk('local')->delete($path); } catch (Throwable $e) { report($e); }
    }
    public function workerPhoto(Request $r,string $worker) {
        // Any signed-in workspace user may view workers, matching the existing worker directory access.
        $w=DB::table('workers')->where('id',$worker)->first();
        abort_unless($w&&!empty($w->profile_photo_path)&&Storage::disk('local')->exists($w->profile_photo_path),404);
        return Storage::disk('local')->response($w->profile_photo_path,null,[
            'Content-Type'=>$w->profile_photo_mime,
            'Cache-Control'=>'private, no-store',
            'X-Content-Type-Options'=>'nosniff',
        ]);
    }
    public function saveProject(Request $r) {
        $this->admin($r);
        $v=$r->validate(['name'=>'required|string|max:150|unique:projects,name']);
        try{DB::table('projects')->insert(['name'=>$v['name'],'created_at'=>now(),'updated_at'=>now()]);}
        catch(UniqueConstraintViolationException $e){throw ValidationException::withMessages(['name'=>'Project name must be unique.']);}
        return response()->json(['data'=>$this->payload($r)]);
    }
    public function photo(Request $r,int $photo) {
        $p=DB::table('work_photos')->where('id',$photo)->first()??abort(404);
        $this->visibleReport($r,$p->report_id);
        abort_unless(Storage::disk('local')->exists($p->path),404);
        return Storage::disk('local')->response($p->path,null,['Content-Type'=>$p->mime,'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
}
