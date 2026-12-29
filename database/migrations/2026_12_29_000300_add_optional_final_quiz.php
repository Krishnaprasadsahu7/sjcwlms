<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The per-course switch "Final quiz needed to complete the course" (on for every course, so
 * nothing changes until a department admin turns it off), and certificates that are issued
 * without a final quiz attempt: quiz_attempt_id becomes nullable and every certificate names
 * its enrolment directly (backfilled from its attempt).
 *
 * In MySQL every DDL statement commits on its own, so a run can stop between any two of them
 * (a timeout, a killed cron run). Each statement is therefore guarded by its own check of the
 * schema, and a later `migrate --force` finishes only what is missing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('courses', 'final_quiz_required')) {
            Schema::table('courses', function (Blueprint $table) {
                $table->boolean('final_quiz_required')->default(true)->after('show_answers');
            });
        }

        // The column, the backfill, then the key: the backfill is not checked row by row against it.
        if (! Schema::hasColumn('certificates', 'enrollment_id')) {
            Schema::table('certificates', function (Blueprint $table) {
                $table->unsignedBigInteger('enrollment_id')->nullable()->after('template_version_id');
            });
        }
        DB::table('certificates')->whereNull('enrollment_id')->whereNotNull('quiz_attempt_id')->update([
            'enrollment_id' => DB::raw('(select quiz_attempts.enrollment_id from quiz_attempts where quiz_attempts.id = certificates.quiz_attempt_id)'),
        ]);
        if (! $this->hasForeignKey('enrollment_id')) {
            // Restricts deletion like the certificate's other references: issued certificates are frozen.
            Schema::table('certificates', function (Blueprint $table) {
                $table->foreign('enrollment_id')->references('id')->on('enrollments');
            });
        }

        // MySQL refuses to change a column under a foreign key, so the key is dropped and put back.
        if (! $this->attemptNullable()) {
            if ($this->hasForeignKey('quiz_attempt_id')) {
                Schema::table('certificates', function (Blueprint $table) {
                    $table->dropForeign(['quiz_attempt_id']);
                });
            }
            Schema::table('certificates', function (Blueprint $table) {
                $table->unsignedBigInteger('quiz_attempt_id')->nullable()->change();
            });
        }
        if (! $this->hasForeignKey('quiz_attempt_id')) {
            Schema::table('certificates', function (Blueprint $table) {
                $table->foreign('quiz_attempt_id')->references('id')->on('quiz_attempts');
            });
        }
    }

    /**
     * Certificates without a quiz attempt cannot be given one, so the column stays nullable;
     * the course switch and the enrolment link go.
     */
    public function down(): void
    {
        if ($this->hasForeignKey('enrollment_id')) {
            Schema::table('certificates', function (Blueprint $table) {
                $table->dropForeign(['enrollment_id']);
            });
        }
        if (Schema::hasColumn('certificates', 'enrollment_id')) {
            Schema::table('certificates', function (Blueprint $table) {
                $table->dropColumn('enrollment_id');
            });
        }
        if (Schema::hasColumn('courses', 'final_quiz_required')) {
            Schema::table('courses', function (Blueprint $table) {
                $table->dropColumn('final_quiz_required');
            });
        }
    }

    private function attemptNullable(): bool
    {
        $column = collect(Schema::getColumns('certificates'))->firstWhere('name', 'quiz_attempt_id');

        return (bool) ($column['nullable'] ?? false);
    }

    /** Whether a foreign key of certificates covers the column (read live, so a half-done run is seen). */
    private function hasForeignKey(string $column): bool
    {
        return collect(Schema::getForeignKeys('certificates'))->contains(fn ($key) => $key['columns'] === [$column]);
    }
};
