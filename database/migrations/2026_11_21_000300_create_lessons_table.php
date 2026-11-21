<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('title', 150);
            $table->char('youtube_video_id', 11)->nullable();
            $table->string('video_title')->nullable();
            $table->string('video_thumbnail')->nullable();
            $table->unsignedInteger('video_duration_seconds')->nullable();
            $table->string('video_status')->default('ok');
            $table->longText('notes_text')->nullable();
            $table->string('notes_pdf_path')->nullable();
            $table->timestamps();
            $table->index(['course_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lessons');
    }
};
