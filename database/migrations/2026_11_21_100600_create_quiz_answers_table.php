<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quiz_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_attempt_id')->constrained()->cascadeOnDelete();
            // No FK: the attempt's questions_snapshot is the source of truth.
            $table->unsignedBigInteger('question_id');
            $table->json('selected_option_ids')->nullable();
            $table->json('text_answers')->nullable();
            $table->boolean('is_correct')->nullable();
            $table->unsignedInteger('marks_awarded')->default(0);
            $table->timestamp('regraded_at')->nullable();
            $table->timestamps();
            $table->unique(['quiz_attempt_id', 'question_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_answers');
    }
};
