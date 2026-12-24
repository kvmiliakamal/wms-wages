<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->unique(); $t->string('password');
            $t->enum('role',['admin','supervisor'])->default('supervisor'); $t->rememberToken(); $t->timestamps();
        });
        Schema::create('projects', function (Blueprint $t) {
            $t->id(); $t->string('name',150)->unique(); $t->timestamps();
        });
        Schema::create('workers', function (Blueprint $t) {
            $t->string('id',32)->primary(); $t->string('name',150); $t->string('designation',100);
            $t->foreignId('project_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('rate_cents'); $t->unsignedInteger('ot_rate_cents'); $t->timestamps();
        });
        Schema::create('work_reports', function (Blueprint $t) {
            $t->string('id',32)->primary(); $t->string('worker_id',32);
            $t->foreign('worker_id')->references('id')->on('workers')->restrictOnDelete();
            $t->foreignId('project_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete(); $t->date('work_date')->index();
            $t->string('pic',150); $t->unsignedInteger('rate_cents'); $t->unsignedInteger('ot_rate_cents'); $t->timestamps();
            $t->unique(['worker_id','work_date']);
            $t->index(['project_id','work_date']);
        });
        Schema::create('work_tasks', function (Blueprint $t) {
            $t->id(); $t->string('report_id',32); $t->foreign('report_id')->references('id')->on('work_reports')->cascadeOnDelete();
            $t->time('starts_at'); $t->time('ends_at'); $t->string('category',60); $t->string('subcategory',100);
            $t->text('description'); $t->string('remarks',500)->nullable(); $t->boolean('is_ot'); $t->unsignedSmallInteger('minutes');
            $t->unsignedInteger('wage_cents'); $t->unique(['report_id','starts_at']);
        });
        Schema::create('work_photos', function (Blueprint $t) {
            $t->id(); $t->string('report_id',32); $t->foreign('report_id')->references('id')->on('work_reports')->cascadeOnDelete();
            $t->string('name',180); $t->string('path'); $t->string('mime',40);
        });
    }
    public function down(): void {
        foreach (['work_photos','work_tasks','work_reports','workers','projects','users'] as $table) Schema::dropIfExists($table);
    }
};
