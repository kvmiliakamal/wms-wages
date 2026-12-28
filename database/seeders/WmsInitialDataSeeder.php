<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Loads the baseline WMS projects, workers, and initial report into an empty database.
 * Runs safely on container startup without overwriting existing live records.
 */
class WmsInitialDataSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::table('projects')->exists() || DB::table('workers')->exists()) {
            return;
        }

        DB::transaction(function () {
            $now = now();
            $projectIds = [];

            foreach (['Kongsi Kong', 'Site Office', 'Hospital Pasir Gudang'] as $name) {
                $projectIds[$name] = DB::table('projects')->insertGetId([
                    'name' => $name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $workers = [
                ['W001', 'Naim', 'General worker', 'Kongsi Kong', 1125, 0],
                ['W002', 'Imdadul', 'General worker', 'Kongsi Kong', 1125, 0],
                ['W003', 'Sagor', 'General worker', 'Kongsi Kong', 1000, 0],
                ['W004', 'Shazad', 'General worker', 'Kongsi Kong', 1000, 0],
                ['W005', 'Anik', 'General worker', 'Kongsi Kong', 1000, 0],
                ['W006', 'Suresh Kumar', 'General worker', 'Site Office', 1000, 1500],
                ['W007', 'Rizal Osman', 'Site operative', 'Hospital Pasir Gudang', 1200, 1800],
            ];

            foreach ($workers as [$id, $name, $role, $project, $rate, $ot]) {
                DB::table('workers')->insert([
                    'id' => $id,
                    'name' => $name,
                    'designation' => $role,
                    'project_id' => $projectIds[$project],
                    'rate_cents' => $rate,
                    'ot_rate_cents' => $ot,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $ownerId = DB::table('users')->where('role', 'supervisor')->value('id')
                ?? DB::table('users')->orderBy('id')->value('id');

            if ($ownerId && !DB::table('work_reports')->where('id', 'RWNHBPNE97WB8')->exists()) {
                DB::table('work_reports')->insert([
                    'id' => 'RWNHBPNE97WB8',
                    'worker_id' => 'W001',
                    'project_id' => $projectIds['Kongsi Kong'],
                    'user_id' => $ownerId,
                    'work_date' => '2026-12-28',
                    'pic' => 'Supervisor',
                    'rate_cents' => 1125,
                    'ot_rate_cents' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('work_tasks')->insert([
                    'report_id' => 'RWNHBPNE97WB8',
                    'starts_at' => '08:00:00',
                    'ends_at' => '10:00:00',
                    'category' => 'Housekeeping',
                    'subcategory' => '',
                    'description' => 'Collected rubbish',
                    'remarks' => 'completed',
                    'is_ot' => false,
                    'minutes' => 120,
                    'wage_cents' => 2250,
                ]);
            }
        });
    }
}
