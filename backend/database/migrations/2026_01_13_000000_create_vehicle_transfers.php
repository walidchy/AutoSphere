<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained();
            $table->foreignId('origin_id')->constrained('branches');
            $table->foreignId('destination_id')->constrained('branches');
            $table->foreignId('responsible_id')->constrained('users');
            $table->foreignId('allocation_id')->nullable()->unique()->constrained();
            $table->string('status')->default('planned');
            $table->timestampTz('planned_departure');
            $table->timestampTz('planned_arrival');
            $table->timestampTz('departed_at')->nullable();
            $table->timestampTz('arrived_at')->nullable();
            $table->unsignedBigInteger('cost');
            $table->string('currency', 3);
            $table->text('condition')->nullable();
            $table->timestamps();
            $table->index(['origin_id', 'status']);
            $table->index(['destination_id', 'status']);
        });
        DB::statement("CREATE UNIQUE INDEX vehicle_one_open_transfer ON vehicle_transfers (vehicle_id) WHERE status IN ('planned', 'in_transit')");
    }

    public function down(): void
    {
        if (DB::table('vehicle_transfers')->whereIn('status', ['planned', 'in_transit'])->exists()) {
            throw new RuntimeException('Close all open vehicle transfers before rolling back this migration.');
        }
        Schema::dropIfExists('vehicle_transfers');
        DB::table('allocations')->where('kind', 'transfer')->delete();
    }
};
