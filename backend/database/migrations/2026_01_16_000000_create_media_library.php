<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_assets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('branch_id')->nullable()->constrained();
            $table->foreignId('uploaded_by')->constrained('users');
            $table->string('title', 120);
            $table->string('alt_text', 250);
            $table->string('collection', 80)->nullable();
            $table->uuid('revision');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->timestampsTz();
            $table->index(['branch_id', 'created_at']);
        });

        Schema::create('vehicle_media', function (Blueprint $table) {
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('media_asset_id')->constrained('media_assets');
            $table->unsignedSmallInteger('position');
            $table->primary(['vehicle_id', 'media_asset_id']);
            $table->unique(['vehicle_id', 'position']);
            $table->index('media_asset_id');
        });

        Schema::table('website_entries', function (Blueprint $table) {
            $table->foreignUuid('draft_media_id')->nullable()->constrained('media_assets');
            $table->foreignUuid('published_media_id')->nullable()->constrained('media_assets');
            $table->index('draft_media_id');
            $table->index('published_media_id');
        });
        Schema::table('website_revisions', function (Blueprint $table) {
            $table->foreignUuid('media_asset_id')->nullable()->constrained('media_assets');
            $table->index('media_asset_id');
        });
    }

    public function down(): void
    {
        Schema::table('website_revisions', fn (Blueprint $table) => $table->dropConstrainedForeignId('media_asset_id'));
        Schema::table('website_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('draft_media_id');
            $table->dropConstrainedForeignId('published_media_id');
        });
        Schema::dropIfExists('vehicle_media');
        Schema::dropIfExists('media_assets');
    }
};
