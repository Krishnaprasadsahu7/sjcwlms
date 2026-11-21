<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** quiz_answers.question_id has no foreign key (snapshots are the source of truth), so it needs its own index. */
    public function up(): void
    {
        Schema::table('quiz_answers', function (Blueprint $table) {
            $table->index('question_id');
        });
    }

    public function down(): void
    {
        Schema::table('quiz_answers', function (Blueprint $table) {
            $table->dropIndex(['question_id']);
        });
    }
};
