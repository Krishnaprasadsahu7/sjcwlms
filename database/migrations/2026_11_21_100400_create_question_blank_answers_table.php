<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_blank_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('blank_index');
            $table->string('answer_text', 255);
            $table->index(['question_id', 'blank_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_blank_answers');
    }
};
