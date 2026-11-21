<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Issued certificates are frozen (data_snapshot and the stored PDF), so their
        // references restrict deletion rather than cascading.
        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('course_id')->constrained();
            $table->foreignId('department_id')->constrained();
            $table->foreignId('template_version_id')->constrained('certificate_template_versions');
            $table->foreignId('quiz_attempt_id')->constrained();
            $table->string('number', 30)->unique();
            $table->char('verify_code', 12)->unique();
            $table->json('data_snapshot');
            $table->string('pdf_path');
            $table->timestamp('issued_at');
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoke_reason', 500)->nullable();
            $table->foreignId('replaced_by_id')->nullable()->constrained('certificates');
            $table->timestamps();
            $table->index(['user_id', 'course_id', 'revoked_at']);
            $table->index(['course_id', 'issued_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificates');
    }
};
