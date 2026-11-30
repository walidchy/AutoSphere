<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('card_checkouts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('booking_id')->constrained();
            $table->string('status', 16);
            $table->string('mode', 8);
            $table->string('currency', 3);
            $table->unsignedBigInteger('amount');
            $table->string('session_id')->nullable()->unique();
            $table->string('payment_intent')->nullable()->unique();
            $table->text('checkout_url')->nullable();
            $table->timestampTz('expires_at');
            $table->timestamps();
            $table->index(['booking_id', 'status']);
        });
        Schema::create('card_refunds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('card_checkout_id')->constrained('card_checkouts');
            $table->foreignId('actor_id')->constrained('users');
            $table->uuid('request_key');
            $table->unsignedBigInteger('amount');
            $table->string('reason', 255);
            $table->string('provider_id')->nullable()->unique();
            $table->string('status', 20);
            $table->timestamps();
            $table->unique(['card_checkout_id', 'request_key']);
        });
        Schema::create('card_webhook_receipts', function (Blueprint $table) {
            $table->string('event_id')->primary();
            $table->string('type', 80);
            $table->timestampTz('processed_at');
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->string('provider_reference')->nullable()->unique();
        });
        DB::statement("CREATE UNIQUE INDEX card_checkout_one_open ON card_checkouts (booking_id) WHERE status IN ('starting', 'open')");
        DB::statement('ALTER TABLE card_checkouts ADD CONSTRAINT card_checkout_amount_positive CHECK (amount > 0)');
        DB::statement('ALTER TABLE card_refunds ADD CONSTRAINT card_refund_amount_positive CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['provider_reference']);
            $table->dropColumn('provider_reference');
        });
        Schema::dropIfExists('card_webhook_receipts');
        Schema::dropIfExists('card_refunds');
        Schema::dropIfExists('card_checkouts');
    }
};
