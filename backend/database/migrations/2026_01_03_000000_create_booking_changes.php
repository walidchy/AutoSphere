<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained();
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->json('previous');
            $table->json('proposal');
            $table->string('status')->default('pending');
            $table->string('reason', 255);
            $table->string('review_notes', 255)->nullable();
            $table->timestamps();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("CREATE UNIQUE INDEX booking_one_open_change ON booking_changes (booking_id) WHERE status = 'pending'");
            DB::statement('ALTER TABLE booking_changes ADD CONSTRAINT change_nonempty CHECK (starts_at < ends_at)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_changes');
    }
};
