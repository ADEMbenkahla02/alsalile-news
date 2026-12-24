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
        Schema::create('newspaper_editions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cover_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->unsignedInteger('edition_number');
            $table->string('title');
            $table->date('edition_date')->index();
            $table->string('pdf_path')->nullable();
            $table->string('status')->default('draft')->index();
            $table->unique(['edition_date', 'edition_number']);
            $table->timestamps();
        });
        Schema::create('edition_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('newspaper_edition_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('page_number');
            $table->string('image_path')->nullable();
            $table->foreignId('article_id')->nullable()->constrained()->nullOnDelete();
            $table->unique(['newspaper_edition_id', 'page_number']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('edition_pages');
        Schema::dropIfExists('newspaper_editions');
    }
};
