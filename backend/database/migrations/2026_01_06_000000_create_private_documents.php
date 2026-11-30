<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->nullable()->constrained();
            $table->foreignId('booking_id')->nullable()->constrained();
            $table->foreignId('uploaded_by')->constrained('users');
            $table->string('kind', 40);
            $table->string('title', 140);
            $table->string('storage_key')->unique();
            $table->string('mime', 40);
            $table->unsignedBigInteger('bytes');
            $table->date('expires_on')->nullable();
            $table->boolean('customer_visible')->default(false);
            $table->timestamps();
            $table->index(['kind', 'expires_on']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE documents ADD CONSTRAINT document_subject CHECK ((vehicle_id IS NULL) <> (booking_id IS NULL))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
