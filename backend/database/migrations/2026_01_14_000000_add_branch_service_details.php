<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->text('pickup_instructions')->nullable();
            $table->text('return_instructions')->nullable();
            $table->jsonb('opening_hours')->nullable();
            $table->jsonb('closed_dates')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn(['phone', 'email', 'pickup_instructions', 'return_instructions', 'opening_hours', 'closed_dates']);
        });
    }
};
