<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_reminder_deliveries', function (Blueprint $table) {
            $table->foreignId('work_order_id')->constrained('maintenance_work_orders');
            $table->foreignId('user_id')->constrained();
            $table->string('stage', 12);
            $table->uuid('notification_id')->unique();
            $table->timestampTz('created_at');
            $table->primary(['work_order_id', 'user_id', 'stage']);
        });
        DB::statement("CREATE INDEX maintenance_latest_completed ON maintenance_work_orders (vehicle_id, kind, closed_at DESC, id DESC) WHERE status = 'completed'");
    }

    public function down(): void
    {
        if (DB::table('maintenance_reminder_deliveries')->exists()) {
            throw new RuntimeException('Retain reminder delivery records before reverting maintenance reminders.');
        }
        Schema::dropIfExists('maintenance_reminder_deliveries');
        DB::statement('DROP INDEX IF EXISTS maintenance_latest_completed');
    }
};
