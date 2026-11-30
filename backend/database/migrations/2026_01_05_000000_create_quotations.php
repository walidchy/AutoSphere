<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained();
            $table->foreignId('issued_by')->constrained('users');
            $table->string('reference')->unique();
            $table->unsignedInteger('revision');
            $table->string('status')->default('issued');
            $table->timestampTz('valid_until');
            $table->json('snapshot');
            $table->timestampTz('responded_at')->nullable();
            $table->timestamps();
            $table->unique(['sale_id', 'revision']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("CREATE UNIQUE INDEX sale_one_accepted_quote ON quotations (sale_id) WHERE status = 'accepted'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('quotations');
    }
};
