<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', fn (Blueprint $table) => $table->unsignedBigInteger('hourly_rate')->nullable());
        DB::statement('ALTER TABLE vehicles ADD CONSTRAINT hourly_price_requires_daily_rate CHECK (hourly_rate IS NULL OR (hourly_rate > 0 AND daily_rate IS NOT NULL AND daily_rate > 0))');
    }

    public function down(): void
    {
        Schema::table('vehicles', fn (Blueprint $table) => $table->dropColumn('hourly_rate'));
    }
};
