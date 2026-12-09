<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // departments.default_template_id was created in Phase 1 without a key; it gains its foreign key now.
        // Values that point at no template would block the key, so they are cleared first.
        DB::table('departments')->whereNotNull('default_template_id')
            ->whereNotIn('default_template_id', DB::table('certificate_templates')->select('id'))
            ->update(['default_template_id' => null]);

        Schema::table('departments', function (Blueprint $table) {
            $table->foreign('default_template_id')->references('id')->on('certificate_templates')->nullOnDelete();
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->foreignId('template_id')->nullable()->after('watch_percent')
                ->constrained('certificate_templates')->nullOnDelete();
        });

        // Attempts started before this moment are ignored by the quiz (reset enrolment).
        Schema::table('enrollments', function (Blueprint $table) {
            $table->timestamp('attempts_reset_at')->nullable()->after('passed_at');
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropColumn('attempts_reset_at');
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('template_id');
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->dropForeign(['default_template_id']);
        });
    }
};
