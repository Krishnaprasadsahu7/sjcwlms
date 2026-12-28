<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->unsignedTinyInteger('quiz_pass_percent')->nullable();
            $table->unsignedSmallInteger('quiz_questions_per_attempt')->nullable();
            $table->boolean('quiz_shuffle')->default(false);
            $table->unsignedSmallInteger('quiz_time_limit_minutes')->nullable();
            $table->unsignedSmallInteger('quiz_max_attempts')->nullable();
            $table->unsignedSmallInteger('quiz_cooldown_hours')->nullable();
            $table->string('quiz_show_answers')->default('after_pass');
            $table->boolean('quiz_gates_next')->default(false);
            $table->boolean('quiz_required_for_certificate')->default(false);
        });

        // Null = the course quiz, so every existing row stays a course quiz row.
        Schema::table('questions', function (Blueprint $table) {
            $table->foreignId('lesson_id')->nullable()->constrained()->cascadeOnDelete();
            $table->index(['course_id', 'lesson_id']);
        });

        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->foreignId('lesson_id')->nullable()->constrained()->cascadeOnDelete();
            $table->index(['enrollment_id', 'lesson_id']);
        });

        Schema::create('lesson_quiz_resets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $table->timestamp('reset_at');
            $table->foreignId('reset_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['enrollment_id', 'lesson_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_quiz_resets');

        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->dropForeign(['lesson_id']);
            $table->dropIndex(['enrollment_id', 'lesson_id']);
            $table->dropColumn('lesson_id');
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->dropForeign(['lesson_id']);
            $table->dropIndex(['course_id', 'lesson_id']);
            $table->dropColumn('lesson_id');
        });

        Schema::table('lessons', function (Blueprint $table) {
            $table->dropColumn(['quiz_pass_percent', 'quiz_questions_per_attempt', 'quiz_shuffle', 'quiz_time_limit_minutes',
                'quiz_max_attempts', 'quiz_cooldown_hours', 'quiz_show_answers', 'quiz_gates_next', 'quiz_required_for_certificate']);
        });
    }
};
