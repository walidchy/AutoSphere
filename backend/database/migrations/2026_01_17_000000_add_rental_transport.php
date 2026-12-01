<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_zones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained();
            $table->string('name', 100);
            $table->string('postal_prefix', 5);
            $table->unsignedInteger('delivery_fee')->nullable();
            $table->unsignedInteger('collection_fee')->nullable();
            $table->unsignedSmallInteger('travel_minutes');
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->unique(['branch_id', 'name']);
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->jsonb('transport_addresses')->nullable();
            $table->jsonb('transport_progress')->nullable();
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('bookings')->whereNotNull('transport_addresses')->exists()) {
            throw new RuntimeException('Retain delivery and collection records before reverting rental transport.');
        }
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn(['transport_addresses', 'transport_progress']));
        Schema::dropIfExists('delivery_zones');
    }
};
