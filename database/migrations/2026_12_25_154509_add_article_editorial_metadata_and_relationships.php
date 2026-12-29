<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->string('title_ar')->nullable();
            $table->string('byline')->nullable();
            $table->json('keywords')->nullable();
            $table->string('canonical_url', 2048)->nullable();
            $table->timestamp('scheduled_at')->nullable()->index();
        });

        Schema::table('media', function (Blueprint $table): void {
            $table->text('credit')->nullable();
            $table->string('webp_path')->nullable();
            $table->string('avif_path')->nullable();
        });

        Schema::create('article_related', function (Blueprint $table): void {
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('related_article_id')->constrained('articles')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->primary(['article_id', 'related_article_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('article_related');

        Schema::table('media', function (Blueprint $table): void {
            $table->dropColumn(['credit', 'webp_path', 'avif_path']);
        });

        Schema::table('articles', function (Blueprint $table): void {
            $table->dropIndex(['scheduled_at']);
            $table->dropColumn(['title_ar', 'byline', 'keywords', 'canonical_url', 'scheduled_at']);
        });
    }
};
