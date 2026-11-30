<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 100);
            $table->string('type', 12);
            $table->unsignedBigInteger('value');
            $table->foreignId('branch_id')->nullable()->constrained();
            $table->foreignId('category_id')->nullable()->constrained();
            $table->foreignId('vehicle_id')->nullable()->constrained();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->unsignedSmallInteger('minimum_days')->default(1);
            $table->unsignedBigInteger('minimum_base')->default(0);
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('max_per_customer')->nullable();
            $table->boolean('active')->default(true);
            $table->boolean('public')->default(false);
            $table->timestamps();
        });
        Schema::create('promotion_redemptions', function (Blueprint $table) {
            $table->foreignId('booking_id')->primary()->constrained();
            $table->foreignId('promotion_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->timestampTz('created_at');
            $table->index(['promotion_id', 'user_id']);
        });
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('vehicle_id')->nullable()->constrained();
            $table->foreignId('user_id')->constrained();
            $table->uuid('request_key');
            $table->string('category', 40);
            $table->string('supplier', 120)->nullable();
            $table->string('description', 255);
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3);
            $table->date('spent_on');
            $table->string('status')->default('pending');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestampTz('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'request_key']);
            $table->index(['branch_id', 'status', 'spent_on']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE promotions ADD CONSTRAINT promotion_valid CHECK (starts_at < ends_at AND minimum_days > 0 AND minimum_base >= 0 AND value > 0 AND (type = 'fixed' OR (type = 'percent' AND value <= 100)))");
            DB::statement('ALTER TABLE expenses ADD CONSTRAINT expense_positive CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('promotion_redemptions');
        Schema::dropIfExists('promotions');
    }
};
