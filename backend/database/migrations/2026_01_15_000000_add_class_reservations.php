<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->boolean('class_reservations')->default(false);
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('requested_category_id')->nullable()->constrained('categories');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('requested_category_id');
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('class_reservations');
        });
    }
};
