<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grade_bands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('min_percent');
            $table->string('label', 20);
            $table->timestamps();
            $table->unique(['department_id', 'min_percent']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_bands');
    }
};
