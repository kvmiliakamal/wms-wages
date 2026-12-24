<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('work_photos', function (Blueprint $table) {
            // Nullable so evidence from older reports remains intact and unassigned.
            $table->foreignId('task_id')->nullable()->constrained('work_tasks')->nullOnDelete();
        });
    }

    public function down(): void {
        Schema::table('work_photos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('task_id');
        });
    }
};
