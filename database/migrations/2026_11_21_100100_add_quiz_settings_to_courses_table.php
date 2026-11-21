<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->unsignedTinyInteger('pass_percent')->nullable();
            $table->unsignedSmallInteger('questions_per_attempt')->nullable();
            $table->boolean('shuffle')->default(false);
            $table->unsignedSmallInteger('time_limit_minutes')->nullable();
            $table->unsignedSmallInteger('max_attempts')->nullable();
            $table->unsignedSmallInteger('cooldown_hours')->nullable();
            $table->string('show_answers')->default('after_pass');
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn(['pass_percent', 'questions_per_attempt', 'shuffle', 'time_limit_minutes', 'max_attempts', 'cooldown_hours', 'show_answers']);
        });
    }
};
