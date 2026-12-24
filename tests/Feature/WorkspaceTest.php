<?php
namespace Tests\Feature;
use App\Models\User;
use App\Services\WageCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkspaceTest extends TestCase {
    use RefreshDatabase;
    // These tests use multiple independent accounts in one process; reset the simulated
    // browser session before switching accounts so auth.session does not reuse a prior hash.
    private function asUser(User $user): static {
        $this->app['session']->flush();
        return $this->actingAs($user);
    }
    private function person(string $role): User {
        return User::create(['name'=>ucfirst($role),'email'=>uniqid().'@example.test','password'=>'test-password-123','role'=>$role]);
    }
    private function photo(string $name='evidence.png'): array {
        return ['name'=>$name,'data'=>'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jf2kAAAAASUVORK5CYII='];
    }
    private function data(): array {
        Storage::fake('local');
        $p=DB::table('projects')->insertGetId(['name'=>'Test Project','created_at'=>now(),'updated_at'=>now()]);
        DB::table('workers')->insert(['id'=>'W001','name'=>'Test Worker','designation'=>'General worker','project_id'=>$p,'rate_cents'=>1000,'ot_rate_cents'=>1500,'created_at'=>now(),'updated_at'=>now()]);
        return ['worker'=>'W001','project'=>'Test Project','date'=>'2026-12-22','pic'=>'Test SV','photos'=>[],
            'tasks'=>[
                ['start'=>'08:00','end'=>'10:00','category'=>'Housekeeping','type'=>'Rubbish collection','detail'=>'Cleaned the site','remarks'=>'Completed','ot'=>false,'photos'=>[$this->photo('regular.png')]],
                ['start'=>'17:00','end'=>'18:30','category'=>'Site Office','detail'=>'Moved supplies','remarks'=>'Completed','ot'=>true,'photos'=>[$this->photo('overtime.png')]],
            ]];
    }
    public function test_guest_must_sign_in(): void {
        $this->get('/')->assertRedirect('/login');
        $this->getJson('/workspace/data')->assertUnauthorized();
    }
    public function test_regular_and_ot_are_calculated_and_monthly_aggregated(): void {
        $v=$this->data();
        $sv=$this->person('supervisor');$admin=$this->person('admin');
        $create=$this->asUser($sv)->postJson('/workspace/reports',$v)->assertCreated();
        $id=$create->json('id');
        $this->assertDatabaseHas('work_tasks',['report_id'=>$id,'minutes'=>120,'wage_cents'=>2000]);
        $this->assertDatabaseHas('work_tasks',['report_id'=>$id,'minutes'=>90,'wage_cents'=>2250]);
        $this->asUser($admin)->getJson('/workspace/monthly-summary?month=2026-12&project=Test%20Project')
            ->assertOk()->assertJsonPath('workers.0.days',1)->assertJsonPath('workers.0.tasks',2)
            ->assertJsonPath('workers.0.totalWages',42.5);
        $this->asUser($sv)->postJson('/workspace/reports',$v)->assertUnprocessable();
        DB::table('workers')->where('id','W001')->update(['rate_cents'=>2000]);
        $this->asUser($sv)->putJson('/workspace/reports/'.$id,$v)->assertOk();
        $this->assertDatabaseHas('work_reports',['id'=>$id,'rate_cents'=>1000]);
        $this->asUser($admin)->getJson('/workspace/monthly-summary?month=2026-12&project=Test%20Project')->assertJsonPath('totalWages',42.5);
    }
    public function test_rejects_unlocked_regular_slots_and_supervisor_access_to_other_reports(): void {
        $v=$this->data();$sv=$this->person('supervisor');$other=$this->person('supervisor');
        $wrong=$v;$wrong['tasks'][0]['end']='11:00';
        $this->asUser($sv)->postJson('/workspace/reports',$wrong)->assertUnprocessable();
        $id=$this->asUser($sv)->postJson('/workspace/reports',$v)->assertCreated()->json('id');
        $this->asUser($other)->getJson('/workspace/data')->assertJsonCount(0,'reports');
        $this->asUser($other)->deleteJson('/workspace/reports/'.$id)->assertNotFound();
        $this->asUser($sv)->getJson('/workspace/monthly-summary?month=2026-12')->assertForbidden();
        $this->asUser($sv)->postJson('/workspace/projects',['name'=>'New project'])->assertForbidden();
        $this->asUser($this->person('admin'))->deleteJson('/workspace/reports/'.$id)->assertOk();
        $this->assertDatabaseMissing('work_reports',['id'=>$id]);
    }
    public function test_project_assignment_and_two_hour_slots(): void {
        $v=$this->data(); $sv=$this->person('supervisor'); $admin=$this->person('admin');
        $other=DB::table('projects')->insertGetId(['name'=>'Other Project','created_at'=>now(),'updated_at'=>now()]);
        $wrong=$v; $wrong['project']='Other Project';
        $this->asUser($sv)->postJson('/workspace/reports',$wrong)->assertUnprocessable()->assertJsonValidationErrors('worker');
        $wrong=$v; $wrong['tasks'][0]['start']='14:00'; $wrong['tasks'][0]['end']='17:00';
        $this->asUser($sv)->postJson('/workspace/reports',$wrong)->assertUnprocessable();
        $wrong=$v; $wrong['tasks']=[];
        $this->asUser($sv)->postJson('/workspace/reports',$wrong)->assertUnprocessable();
        $v['tasks'][0]['start']='13:00'; $v['tasks'][0]['end']='15:00';
        $id=$this->asUser($sv)->postJson('/workspace/reports',$v)->assertCreated()->json('id');
        $this->assertDatabaseHas('work_tasks',['report_id'=>$id,'minutes'=>120,'wage_cents'=>2000]);
        DB::table('workers')->where('id','W001')->update(['project_id'=>$other]);
        $this->asUser($sv)->putJson('/workspace/reports/'.$id,$v)->assertOk();
        $v['date']='2026-12-23';
        $this->asUser($sv)->postJson('/workspace/reports',$v)->assertUnprocessable();
        $this->asUser($admin)->getJson('/workspace/monthly-summary?month=2026-12&project=Test%20Project')->assertJsonPath('totalWages',42.5);
    }
    public function test_legacy_three_hour_report_is_not_silently_shortened(): void {
        $v=$this->data(); $sv=$this->person('supervisor');
        $id=$this->asUser($sv)->postJson('/workspace/reports',$v)->assertCreated()->json('id');
        DB::table('work_tasks')->where('report_id',$id)->where('is_ot',false)->update(['starts_at'=>'14:00:00','ends_at'=>'17:00:00','minutes'=>180,'wage_cents'=>3000]);
        $v['tasks'][0]['start']='14:00'; $v['tasks'][0]['end']='17:00';
        $this->asUser($sv)->putJson('/workspace/reports/'.$id,$v)->assertOk();
        $this->assertDatabaseHas('work_tasks',['report_id'=>$id,'minutes'=>180,'wage_cents'=>3000]);
        $v['date']='2026-12-23';
        $this->asUser($sv)->postJson('/workspace/reports',$v)->assertUnprocessable();
    }
    public function test_photos_are_linked_to_each_activity_and_retained_on_edit(): void {
        Storage::fake('local');
        $v=$this->data(); $sv=$this->person('supervisor');
        $image='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jf2kAAAAASUVORK5CYII=';
        $v['tasks'][0]['photos']=[['name'=>'regular.png','data'=>$image]];
        $v['tasks'][1]['photos']=[['name'=>'overtime.png','data'=>$image]];
        $response=$this->asUser($sv)->postJson('/workspace/reports',$v)->assertCreated();
        $id=$response->json('id');
        $response->assertJsonPath('data.reports.0.tasks.0.photos.0.name','regular.png')
            ->assertJsonPath('data.reports.0.tasks.1.photos.0.name','overtime.png')
            ->assertJsonCount(0,'data.reports.0.photos');
        $regular=DB::table('work_photos')->where('name','regular.png')->first();
        $ot=DB::table('work_photos')->where('name','overtime.png')->first();
        $this->assertNotEquals($regular->task_id,$ot->task_id);
        Storage::disk('local')->assertExists($regular->path);
        $v['tasks'][0]['photos']=$response->json('data.reports.0.tasks.0.photos');
        $v['tasks'][1]['photos']=$response->json('data.reports.0.tasks.1.photos');
        $wrong=$v; $wrong['tasks'][0]['photos']=$v['tasks'][1]['photos']; $wrong['tasks'][1]['photos']=$v['tasks'][0]['photos'];
        $this->asUser($sv)->putJson('/workspace/reports/'.$id,$wrong)->assertUnprocessable()->assertJsonValidationErrors('photos');
        $v['tasks'][1]['start']='17:15';
        $edited=$this->asUser($sv)->putJson('/workspace/reports/'.$id,$v)->assertOk()
            ->assertJsonPath('data.reports.0.tasks.0.photos.0.id',$regular->id)
            ->assertJsonPath('data.reports.0.tasks.1.photos.0.id',$ot->id);
        $this->assertDatabaseHas('work_photos',['id'=>$ot->id,'task_id'=>DB::table('work_tasks')->where('report_id',$id)->where('is_ot',true)->value('id')]);
        $this->asUser($this->person('supervisor'))->get('/workspace/photos/'.$regular->id)->assertNotFound();
        $v['tasks'][0]['photos']=[];
        $this->asUser($sv)->putJson('/workspace/reports/'.$id,$v)->assertUnprocessable()->assertJsonValidationErrors('tasks.0.photos');
        $this->assertDatabaseHas('work_photos',['id'=>$regular->id]);
        Storage::disk('local')->assertExists($regular->path);
        $v['tasks'][0]['photos']=[$this->photo('replacement.png')];
        $this->asUser($sv)->putJson('/workspace/reports/'.$id,$v)->assertOk();
        $this->assertDatabaseMissing('work_photos',['id'=>$regular->id]);
        Storage::disk('local')->assertMissing($regular->path);
        Storage::disk('local')->assertExists($ot->path);
    }
    public function test_each_selected_slot_requires_evidence_including_overtime(): void {
        $v=$this->data(); $sv=$this->person('supervisor');
        $missing=$v; $missing['tasks'][0]['photos']=[];
        $this->asUser($sv)->postJson('/workspace/reports',$missing)->assertUnprocessable()->assertJsonValidationErrors('tasks.0.photos');
        $missing=$v; unset($missing['tasks'][1]['photos']);
        $this->asUser($sv)->postJson('/workspace/reports',$missing)->assertUnprocessable()->assertJsonValidationErrors('tasks.1.photos');
        $bad=$v; $bad['tasks'][1]['photos']=[['name'=>'fake.png','data'=>'data:image/png;base64,AAAA']];
        $this->asUser($sv)->postJson('/workspace/reports',$bad)->assertUnprocessable()->assertJsonValidationErrors('photos');
        $this->assertDatabaseCount('work_reports',0);
        $this->assertDatabaseCount('work_photos',0);
        $this->assertSame([],Storage::disk('local')->allFiles());
        // A report with only one worked slot is valid; unselected slots need no photos.
        $v['tasks']=[$v['tasks'][0]];
        $this->asUser($sv)->postJson('/workspace/reports',$v)->assertCreated();
        $this->assertDatabaseCount('work_tasks',1);
        $this->assertDatabaseCount('work_photos',1);
    }
    public function test_five_selected_slots_accept_one_photo_each(): void {
        $v=$this->data(); $sv=$this->person('supervisor');
        foreach (array_slice(WageCalculator::SLOTS,1) as [$start,$end]) {
            $task=$v['tasks'][0];
            $task['start']=$start; $task['end']=$end;
            $task['photos']=[$this->photo('slot-'.$start.'.png')];
            $v['tasks'][]=$task;
        }
        $missing=$v; $missing['tasks'][4]['photos']=[];
        $this->asUser($sv)->postJson('/workspace/reports',$missing)->assertUnprocessable()->assertJsonValidationErrors('tasks.4.photos');
        $over=$v; $over['tasks'][0]['photos'][]=$this->photo('extra.png');
        $this->asUser($sv)->postJson('/workspace/reports',$over)->assertUnprocessable()->assertJsonValidationErrors('photos');
        $this->asUser($sv)->postJson('/workspace/reports',$v)->assertCreated();
        $this->assertDatabaseCount('work_tasks',5);
        $this->assertDatabaseCount('work_photos',5);
    }
    public function test_historical_photos_remain_unassigned_and_do_not_replace_slot_evidence(): void {
        $v=$this->data(); $sv=$this->person('supervisor');
        $id=$this->asUser($sv)->postJson('/workspace/reports',$v)->assertCreated()->json('id');
        // Simulate an earlier report that only had five unassigned historical photos.
        DB::table('work_photos')->where('report_id',$id)->update(['task_id'=>null]);
        for ($i=0;$i<3;$i++) {
            $path='work-photos/legacy-'.$i.'.png';
            Storage::disk('local')->put($path,'legacy');
            DB::table('work_photos')->insert(['report_id'=>$id,'task_id'=>null,'name'=>'legacy-'.$i.'.png','path'=>$path,'mime'=>'image/png']);
        }
        $old=$this->asUser($sv)->getJson('/workspace/data')->assertOk()->assertJsonCount(5,'reports.0.photos')->json('reports.0');
        $v['photos']=$old['photos'];
        $missing=$v; $missing['tasks'][0]['photos']=[]; $missing['tasks'][1]['photos']=[];
        $this->asUser($sv)->putJson('/workspace/reports/'.$id,$missing)->assertUnprocessable()->assertJsonValidationErrors(['tasks.0.photos','tasks.1.photos']);
        $this->assertDatabaseCount('work_photos',5);
        $this->asUser($sv)->putJson('/workspace/reports/'.$id,$v)->assertOk()
            ->assertJsonCount(5,'data.reports.0.photos')
            ->assertJsonCount(1,'data.reports.0.tasks.0.photos')
            ->assertJsonCount(1,'data.reports.0.tasks.1.photos');
        $this->assertDatabaseCount('work_photos',7);
        foreach ($old['photos'] as $photo) {
            $this->assertDatabaseHas('work_photos',['id'=>$photo['id'],'task_id'=>null]);
        }
        Storage::disk('local')->assertExists('work-photos/legacy-0.png');
    }
    public function test_monthly_summary_requires_project_and_preserves_transfer_history(): void {
        $v=$this->data(); $sv=$this->person('supervisor'); $admin=$this->person('admin');
        $first=$this->asUser($sv)->postJson('/workspace/reports',$v)->assertCreated()->json('id');
        $other=DB::table('projects')->insertGetId(['name'=>'Other Project','created_at'=>now(),'updated_at'=>now()]);
        // Moving the worker changes future assignment, not their historical report.
        DB::table('workers')->where('id','W001')->update(['project_id'=>$other,'rate_cents'=>2000]);
        $wrong=$v; $wrong['date']='2026-12-23';
        $this->asUser($sv)->postJson('/workspace/reports',$wrong)->assertUnprocessable()->assertJsonValidationErrors('worker');
        $v['project']='Other Project'; $v['date']='2026-12-23';
        $second=$this->asUser($sv)->postJson('/workspace/reports',$v)->assertCreated()->json('id');
        DB::table('workers')->insert(['id'=>'W002','name'=>'Other Worker','designation'=>'General worker','project_id'=>$other,'rate_cents'=>1000,'ot_rate_cents'=>1500,'created_at'=>now(),'updated_at'=>now()]);
        $v['worker']='W002'; $v['tasks']=[$v['tasks'][0]];
        $this->asUser($sv)->postJson('/workspace/reports',$v)->assertCreated();
        $this->asUser($admin)->getJson('/workspace/monthly-summary?month=2026-12')->assertUnprocessable()->assertJsonValidationErrors('project');
        $this->asUser($admin)->getJson('/workspace/monthly-summary?month=2026-12&project=Unknown')->assertUnprocessable()->assertJsonValidationErrors('project');
        $this->asUser($admin)->getJson('/workspace/monthly-summary?month=2026-12&project=Test%20Project')
            ->assertOk()->assertJsonPath('project','Test Project')->assertJsonCount(1,'workers')
            ->assertJsonPath('workers.0.worker','W001')->assertJsonPath('workers.0.days',1)
            ->assertJsonPath('totalWages',42.5);
        $this->asUser($admin)->getJson('/workspace/monthly-summary?month=2026-12&project=Other%20Project')
            ->assertOk()->assertJsonPath('project','Other Project')->assertJsonCount(2,'workers')->assertJsonPath('totalWages',82.5);
        $this->asUser($admin)->getJson('/workspace/monthly-summary?month=2026-12&project=Other%20Project&worker=W001')
            ->assertOk()->assertJsonCount(1,'workers')->assertJsonPath('totalWages',62.5);
        $this->asUser($admin)->getJson('/workspace/monthly-summary?month=2026-12&project=Test%20Project&worker=W002')
            ->assertOk()->assertJsonCount(0,'workers');
        $this->assertDatabaseHas('work_reports',['id'=>$first,'rate_cents'=>1000]);
        $this->assertDatabaseHas('work_reports',['id'=>$second,'project_id'=>$other,'rate_cents'=>2000]);
    }
    public function test_category_only_reports_preserve_historical_subcategories(): void {
        $v=$this->data(); $sv=$this->person('supervisor');
        // Older clients may still have recorded a valid subcategory.
        $old=$this->asUser($sv)->postJson('/workspace/reports',$v)->assertCreated()->json('id');
        $this->assertDatabaseHas('work_tasks',['report_id'=>$old,'category'=>'Housekeeping','subcategory'=>'Rubbish collection']);
        foreach ($v['tasks'] as &$task) unset($task['type']);
        unset($task);
        $v['tasks'][0]['detail']='Historical description edited without a subcategory input';
        $this->asUser($sv)->putJson('/workspace/reports/'.$old,$v)->assertOk();
        $this->assertDatabaseHas('work_tasks',['report_id'=>$old,'category'=>'Housekeeping','subcategory'=>'Rubbish collection']);
        // Changing the main category must not carry an unrelated historical subcategory.
        $v['tasks'][0]['category']='Safety';
        $this->asUser($sv)->putJson('/workspace/reports/'.$old,$v)->assertOk();
        $this->assertDatabaseHas('work_tasks',['report_id'=>$old,'category'=>'Safety','subcategory'=>'']);
        $v['date']='2026-12-23';
        $wrong=$v; $wrong['tasks'][0]['category']='not a registered category';
        $this->asUser($sv)->postJson('/workspace/reports',$wrong)->assertUnprocessable()->assertJsonValidationErrors('tasks');
        $new=$this->asUser($sv)->postJson('/workspace/reports',$v)->assertCreated()->json('id');
        $this->assertDatabaseHas('work_tasks',['report_id'=>$new,'category'=>'Safety','subcategory'=>'','wage_cents'=>2000]);
        $this->assertDatabaseHas('work_tasks',['report_id'=>$new,'category'=>'Site Office','subcategory'=>'','wage_cents'=>2250]);
    }
    public function test_administrator_can_upload_replace_and_remove_worker_profile_picture(): void {
        $this->data(); $admin=$this->person('admin'); $sv=$this->person('supervisor');
        $v=['id'=>'W002','name'=>'Profile Worker','role'=>'General worker','project'=>'Test Project','rate'=>10,'ot'=>15];
        $image=$this->photo()['data'];
        $v['profilePhoto']=$image;
        $this->asUser($sv)->postJson('/workspace/workers',$v)->assertForbidden();
        $response=$this->asUser($admin)->postJson('/workspace/workers',$v)->assertOk();
        $first=DB::table('workers')->where('id','W002')->first();
        $this->assertNotNull($first->profile_photo_path);
        $this->assertSame('image/png',$first->profile_photo_mime);
        Storage::disk('local')->assertExists($first->profile_photo_path);
        $url=$response->json('data.workers.1.profilePhoto');
        $this->assertStringStartsWith('/workspace/workers/W002/photo?v=',$url);
        $this->asUser($sv)->getJson('/workspace/data')->assertJsonPath('workers.1.profilePhoto',$url);
        $this->asUser($sv)->get($url)->assertOk()->assertHeader('Content-Type','image/png');
        $this->asUser($sv)->putJson('/workspace/workers/W002',$v)->assertForbidden();
        $bad=$v; $bad['profilePhoto']='data:image/png;base64,AAAA';
        $this->asUser($admin)->putJson('/workspace/workers/W002',$bad)->assertUnprocessable()->assertJsonValidationErrors('profilePhoto');
        $this->assertDatabaseHas('workers',['id'=>'W002','profile_photo_path'=>$first->profile_photo_path]);
        $keep=$v; unset($keep['profilePhoto']); $keep['name']='Renamed Worker';
        $this->asUser($admin)->putJson('/workspace/workers/W002',$keep)->assertOk();
        $this->assertDatabaseHas('workers',['id'=>'W002','profile_photo_path'=>$first->profile_photo_path]);
        $this->asUser($admin)->putJson('/workspace/workers/W002',$v)->assertOk();
        $second=DB::table('workers')->where('id','W002')->first();
        $this->assertNotSame($first->profile_photo_path,$second->profile_photo_path);
        Storage::disk('local')->assertMissing($first->profile_photo_path);
        Storage::disk('local')->assertExists($second->profile_photo_path);
        $keep['removePhoto']=true;
        $this->asUser($admin)->putJson('/workspace/workers/W002',$keep)->assertOk()->assertJsonPath('data.workers.1.profilePhoto',null);
        $this->assertDatabaseHas('workers',['id'=>'W002','profile_photo_path'=>null,'profile_photo_mime'=>null]);
        Storage::disk('local')->assertMissing($second->profile_photo_path);
        $this->asUser($sv)->get('/workspace/workers/W002/photo')->assertNotFound();
    }
    public function test_directory_photo_endpoint_updates_only_profile_picture(): void {
        $this->data(); $admin=$this->person('admin'); $sv=$this->person('supervisor');
        $before=DB::table('workers')->where('id','W001')->first();
        $v=['profilePhoto'=>$this->photo()['data'],'name'=>'Do not change','project'=>'Unknown','rate'=>999,'ot'=>999];
        $this->asUser($sv)->putJson('/workspace/workers/W001/photo',$v)->assertForbidden();
        $this->asUser($admin)->putJson('/workspace/workers/W001/photo',[])->assertUnprocessable()->assertJsonValidationErrors('profilePhoto');
        $result=$this->asUser($admin)->putJson('/workspace/workers/W001/photo',$v)->assertOk();
        $first=DB::table('workers')->where('id','W001')->first();
        foreach (['name','project_id','designation','rate_cents','ot_rate_cents'] as $field)
            $this->assertSame($before->$field,$first->$field);
        Storage::disk('local')->assertExists($first->profile_photo_path);
        $url=$result->json('data.workers.0.profilePhoto');
        $this->asUser($sv)->get($url)->assertOk();
        $this->asUser($admin)->putJson('/workspace/workers/W001/photo',['profilePhoto'=>'data:image/png;base64,AAAA'])
            ->assertUnprocessable()->assertJsonValidationErrors('profilePhoto');
        Storage::disk('local')->assertExists($first->profile_photo_path);
        $this->asUser($admin)->putJson('/workspace/workers/W001/photo',['profilePhoto'=>$v['profilePhoto']])->assertOk();
        $second=DB::table('workers')->where('id','W001')->first();
        Storage::disk('local')->assertMissing($first->profile_photo_path);
        Storage::disk('local')->assertExists($second->profile_photo_path);
        $this->asUser($admin)->putJson('/workspace/workers/W001/photo',['removePhoto'=>true])->assertOk()->assertJsonPath('data.workers.0.profilePhoto',null);
        Storage::disk('local')->assertMissing($second->profile_photo_path);
        $this->assertDatabaseHas('workers',['id'=>'W001','name'=>$before->name,'rate_cents'=>$before->rate_cents,'profile_photo_path'=>null]);
    }
    public function test_worker_profile_photo_endpoint_requires_login(): void {
        $this->get('/workspace/workers/W001/photo')->assertRedirect('/login');
    }
    public function test_rounding_and_seed_summary(): void {
        $this->assertSame(17,WageCalculator::wage(1,1000));
        $this->seed();
        $admin=User::where('email','admin@sitewage.test')->firstOrFail();
        $total=0; $workers=0;
        foreach (DB::table('projects')->pluck('name') as $project) {
            $summary=$this->asUser($admin)->getJson('/workspace/monthly-summary?month=2026-12&project='.rawurlencode($project))
                ->assertOk()->assertJsonPath('project',$project)->json();
            $total+=$summary['totalWages']; $workers+=count($summary['workers']);
            foreach ($summary['workers'] as $worker) {
                $this->assertDatabaseHas('workers',['id'=>$worker['worker'],'project_id'=>DB::table('projects')->where('name',$project)->value('id')]);
            }
        }
        $this->assertSame(7,$workers);
        $this->assertEquals(2739.25,$total);
    }
}
