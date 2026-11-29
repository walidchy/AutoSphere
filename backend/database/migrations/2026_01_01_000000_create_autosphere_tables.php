<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('city');
            $table->string('address');
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('customer');
            $table->foreignId('branch_id')->nullable()->constrained();
            $table->string('phone', 32)->nullable();
        });
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('category_id')->constrained();
            $table->string('reference')->unique();
            $table->string('slug')->unique();
            $table->string('brand');
            $table->string('model');
            $table->unsignedSmallInteger('year');
            $table->string('condition')->default('used');
            $table->string('transmission')->nullable();
            $table->string('fuel')->nullable();
            $table->unsignedSmallInteger('seats')->nullable();
            $table->unsignedInteger('mileage')->default(0);
            $table->unsignedBigInteger('daily_rate')->nullable();
            $table->unsignedBigInteger('weekly_rate')->nullable();
            $table->unsignedBigInteger('monthly_rate')->nullable();
            $table->unsignedBigInteger('sale_price')->nullable();
            $table->unsignedBigInteger('deposit')->default(0);
            $table->unsignedSmallInteger('buffer_minutes')->default(0);
            $table->string('status')->default('available');
            $table->boolean('published')->default(false);
            $table->boolean('featured')->default(false);
            $table->string('image')->nullable();
            $table->text('description')->nullable();
            $table->text('internal_notes')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'published', 'status']);
        });
        Schema::create('rental_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained();
            $table->string('name');
            $table->unsignedBigInteger('price');
            $table->boolean('per_day')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('vehicle_id')->constrained();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('return_branch_id')->constrained('branches');
            $table->string('reference')->unique();
            $table->uuid('request_key');
            $table->string('request_hash', 64);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('status')->default('pending_confirmation');
            $table->string('payment_method')->default('at_agency');
            $table->json('price_snapshot');
            $table->json('terms_snapshot');
            $table->string('phone', 32);
            $table->timestamps();
            $table->unique(['user_id', 'request_key']);
            $table->index(['branch_id', 'status', 'starts_at']);
        });
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('vehicle_id')->constrained();
            $table->foreignId('branch_id')->constrained();
            $table->string('reference')->unique();
            $table->string('status')->default('new');
            $table->string('kind');
            $table->text('message')->nullable();
            $table->timestampTz('appointment_at')->nullable();
            $table->unsignedBigInteger('agreed_price')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'status']);
        });
        Schema::create('allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained();
            $table->foreignId('booking_id')->nullable()->unique()->constrained();
            $table->foreignId('sale_id')->nullable()->unique()->constrained();
            $table->string('kind');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->timestampTz('expires_at')->nullable();
            $table->string('label')->nullable();
            $table->timestamps();
            $table->index(['vehicle_id', 'starts_at', 'ends_at']);
        });
        Schema::create('booking_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->string('reason')->nullable();
            $table->json('details')->nullable();
            $table->timestampTz('created_at');
        });
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->uuid('request_key');
            $table->string('type');
            $table->string('method');
            $table->unsignedBigInteger('amount');
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->unique(['booking_id', 'request_key']);
        });
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained();
            $table->string('reference')->unique();
            $table->json('snapshot');
            $table->timestampTz('created_at');
        });
        Schema::create('favorites', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'vehicle_id']);
        });
        Schema::create('site_content', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('published');
            $table->json('draft')->nullable();
            $table->timestamps();
        });
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->string('subject');
            $table->text('message');
            $table->string('status')->default('open');
            $table->timestamps();
        });
        Schema::create('newsletter_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->timestamps();
        });
        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained();
            $table->string('action');
            $table->string('subject');
            $table->string('subject_id');
            $table->json('details')->nullable();
            $table->timestampTz('created_at');
            $table->index(['branch_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
            DB::statement("ALTER TABLE allocations ADD CONSTRAINT allocation_nonempty CHECK (starts_at < ends_at)");
            DB::statement("ALTER TABLE allocations ADD CONSTRAINT vehicle_no_overlap EXCLUDE USING gist (vehicle_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&)");
            DB::statement('ALTER TABLE bookings ADD CONSTRAINT booking_nonempty CHECK (starts_at < ends_at)');
            DB::statement('ALTER TABLE payments ADD CONSTRAINT payment_positive CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        foreach (['audit_events', 'newsletter_subscriptions', 'support_tickets', 'site_content', 'favorites', 'invoices', 'payments', 'booking_events', 'allocations', 'sales', 'bookings', 'rental_options', 'vehicles'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
            $table->dropColumn(['role', 'phone']);
        });
        Schema::dropIfExists('categories');
        Schema::dropIfExists('branches');
    }
};
