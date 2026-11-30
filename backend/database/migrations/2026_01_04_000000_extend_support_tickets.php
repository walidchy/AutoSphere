<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->constrained();
            $table->index(['branch_id', 'status', 'created_at']);
        });
        Schema::create('support_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->text('message');
            $table->boolean('from_staff');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_replies');
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->dropIndex(['branch_id', 'status', 'created_at']);
            $table->dropConstrainedForeignId('branch_id');
        });
    }
};
