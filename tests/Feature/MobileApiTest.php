<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    private function samplePhoto(): string
    {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jf2kAAAAASUVORK5CYII=';
    }

    public function test_api_auth_workspace_reports_photos_and_logout(): void
    {
        Storage::fake('local');

        $admin = User::create([
            'name' => 'API Admin',
            'email' => 'api-admin@example.test',
            'password' => 'StrongPassword!2026',
            'role' => 'admin',
        ]);
        $sv = User::create([
            'name' => 'API Supervisor',
            'email' => 'api-sv@example.test',
            'password' => 'StrongPassword!2026',
            'role' => 'supervisor',
        ]);

        $projectId = DB::table('projects')->insertGetId(['name' => 'Site Office', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('workers')->insert([
            'id' => 'W001', 'name' => 'Ahmad Ismail', 'designation' => 'General worker',
            'project_id' => $projectId, 'rate_cents' => 1000, 'ot_rate_cents' => 1500,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->getJson('/api/v1/health')->assertOk()->assertJsonPath('status', 'ok');
        $this->getJson('/api/v1/me')->assertUnauthorized();

        $adminToken = $this->postJson('/api/v1/login', [
            'email' => $admin->email, 'password' => 'StrongPassword!2026', 'device_name' => 'Admin Phone',
        ])->assertOk()->assertJsonPath('tokenType', 'Bearer')->json('token');

        $svToken = $this->postJson('/api/v1/login', [
            'email' => $sv->email, 'password' => 'StrongPassword!2026', 'device_name' => 'Supervisor Phone',
        ])->assertOk()->json('token');

        $this->withToken($svToken)->getJson('/api/v1/meta')->assertOk()->assertJsonCount(9, 'categories');

        $photoRes = $this->withToken($adminToken)->putJson('/api/v1/workers/W001/photo', ['profilePhoto' => $this->samplePhoto()])->assertOk();
        $workerPhotoUrl = $photoRes->json('data.workers.0.profilePhoto');
        $this->assertStringStartsWith('/api/v1/workers/W001/photo?v=', $workerPhotoUrl);
        $this->withToken($svToken)->get($workerPhotoUrl)->assertOk();

        $reportRes = $this->withToken($svToken)->postJson('/api/v1/reports', [
            'worker' => 'W001', 'project' => 'Site Office', 'date' => '2026-12-24', 'pic' => 'API Supervisor', 'photos' => [],
            'tasks' => [[
                'start' => '08:00', 'end' => '10:00', 'category' => 'Housekeeping',
                'detail' => 'Cleaned site', 'remarks' => 'Done', 'ot' => false,
                'photos' => [['name' => 'slot.png', 'data' => $this->samplePhoto()]],
            ]],
        ])->assertCreated();

        $evUrl = $reportRes->json('data.reports.0.tasks.0.photos.0.data');
        $this->assertStringStartsWith('/api/v1/photos/', $evUrl);
        $this->withToken($svToken)->get($evUrl)->assertOk();

        $this->withToken($svToken)->getJson('/api/v1/monthly-summary?month=2026-12&project=Site%20Office')->assertForbidden();
        $this->withToken($adminToken)->getJson('/api/v1/monthly-summary?month=2026-12&project=Site%20Office')->assertOk()->assertJsonPath('totalWages', 20);

        $this->withToken($svToken)->postJson('/api/v1/logout')->assertOk();
        $this->withToken($svToken)->getJson('/api/v1/me')->assertUnauthorized();
    }
}
