<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_entries', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 12);
            $table->string('slug', 100);
            $table->string('locale', 2);
            $table->json('draft')->nullable();
            $table->json('published')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->timestamps();
            $table->unique(['kind', 'slug', 'locale']);
            $table->index(['kind', 'locale', 'published_at']);
        });
        Schema::create('website_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_entry_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('action', 20);
            $table->json('content');
            $table->timestampTz('created_at');
        });
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('vehicle_id')->constrained();
            $table->foreignId('branch_id')->constrained();
            $table->unsignedSmallInteger('rating');
            $table->text('body');
            $table->string('status', 16)->default('pending');
            $table->boolean('demo')->default(false);
            $table->timestamps();
            $table->index(['vehicle_id', 'status']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE reviews ADD CONSTRAINT review_rating CHECK (rating BETWEEN 1 AND 5)');
        }
    }

    public function down(): void
    {
        foreach (['reviews', 'website_revisions', 'website_entries'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
