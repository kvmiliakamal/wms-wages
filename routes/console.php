<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

Artisan::command('sitewage:create-user {email} {--role=admin}', function () {
    $email = strtolower(trim($this->argument('email')));
    $role = $this->option('role');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($role, ['admin', 'supervisor'], true)) {
        $this->error('Enter a valid email and role (admin or supervisor).');
        return 1;
    }
    if (User::where('email', $email)->exists()) {
        $this->error('Email already exists.');
        return 1;
    }
    $name = $this->ask('Full name');
    $password = $this->secret('Password (minimum 12 characters)');
    if (!$name || strlen((string) $password) < 12) {
        $this->error('Name and longer password required.');
        return 1;
    }
    User::create(['name' => $name, 'email' => $email, 'password' => Hash::make($password), 'role' => $role]);
    $this->info('Account created.');
    return 0;
})->purpose('Create a SiteWage administrator or supervisor account.');

Artisan::command('wms:ensure-admin', function () {
    $accounts = [
        [
            'role' => 'admin',
            'email' => strtolower(trim((string) env('WMS_ADMIN_EMAIL', ''))),
            'password' => (string) env('WMS_ADMIN_PASSWORD', ''),
            'name' => trim((string) env('WMS_ADMIN_NAME', 'Administrator')) ?: 'Administrator',
        ],
        [
            'role' => 'supervisor',
            'email' => strtolower(trim((string) env('WMS_SUPERVISOR_EMAIL', ''))),
            'password' => (string) env('WMS_SUPERVISOR_PASSWORD', ''),
            'name' => trim((string) env('WMS_SUPERVISOR_NAME', 'Supervisor')) ?: 'Supervisor',
        ],
    ];

    foreach ($accounts as $acc) {
        if ($acc['email'] === '' || $acc['password'] === '') continue;
        if (!filter_var($acc['email'], FILTER_VALIDATE_EMAIL) || strlen($acc['password']) < 12) {
            $this->warn("Skipping {$acc['role']} bootstrap: valid email and 12+ character password required.");
            continue;
        }
        if (User::where('email', $acc['email'])->exists()) continue;

        User::create([
            'name' => $acc['name'],
            'email' => $acc['email'],
            'password' => Hash::make($acc['password']),
            'role' => $acc['role'],
        ]);
        $this->info("Bootstrapped {$acc['role']} account: {$acc['email']}");
    }

    return 0;
})->purpose('Create initial WMS admin/supervisor accounts from environment variables if not present.');

Artisan::command('wms:seed-initial', function () {
    $this->call('db:seed', ['--class' => \Database\Seeders\WmsInitialDataSeeder::class, '--force' => true]);
    return 0;
})->purpose('Load baseline WMS projects, workers, and initial report when the database is empty.');
