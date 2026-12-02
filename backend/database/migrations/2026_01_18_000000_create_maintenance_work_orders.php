<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_work_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('allocation_id')->nullable()->unique()->constrained();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('released_by')->nullable()->constrained('users');
            $table->string('status', 20)->default('planned');
            $table->string('kind', 30);
            $table->string('title', 150);
            $table->string('provider', 150)->nullable();
            $table->timestampTz('planned_start');
            $table->timestampTz('planned_end');
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->unsignedInteger('parts_cost')->nullable();
            $table->unsignedInteger('labor_cost')->nullable();
            $table->string('currency', 3);
            $table->unsignedInteger('completed_mileage')->nullable();
            $table->unsignedInteger('next_service_mileage')->nullable();
            $table->date('next_service_on')->nullable();
            $table->text('closure_notes')->nullable();
            $table->timestampsTz();
            $table->index(['branch_id', 'status']);
            $table->index(['vehicle_id', 'status']);
        });
        DB::statement("CREATE UNIQUE INDEX maintenance_one_active_per_vehicle ON maintenance_work_orders (vehicle_id) WHERE status = 'in_progress'");
    }

    public function down(): void
    {
        if (DB::table('maintenance_work_orders')->exists()) {
            throw new RuntimeException('Retain maintenance records before reverting work orders.');
        }
        Schema::dropIfExists('maintenance_work_orders');
    }
};
