<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('agreed_currency', 3)->nullable();
            $table->unsignedBigInteger('required_deposit')->default(0);
            $table->timestampTz('sold_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
        });
        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales');
            $table->foreignId('actor_id')->constrained('users');
            $table->uuid('request_key');
            $table->string('reference')->unique();
            $table->string('type', 24);
            $table->string('method', 24);
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3);
            $table->string('reason', 255)->nullable();
            $table->json('snapshot');
            $table->timestamps();
            $table->unique(['sale_id', 'request_key']);
            $table->index(['currency', 'created_at']);
        });
        DB::statement('ALTER TABLE sale_payments ADD CONSTRAINT positive_sale_payment CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_payments');
        Schema::table('sales', fn (Blueprint $table) => $table->dropColumn(['agreed_currency', 'required_deposit', 'sold_at', 'delivered_at']));
    }
};
