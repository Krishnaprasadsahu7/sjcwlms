<?php

use App\Models\Certificate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function optionalFinalQuizMigration(): object
{
    return require database_path('migrations/2026_12_29_000300_add_optional_final_quiz.php');
}

// DML only (every column already exists), so the test's transaction rolls it back.
it('links existing certificates to their enrolment through the quiz attempt', function () {
    $cert = Certificate::factory()->create();
    $enrollmentId = $cert->enrollment_id;
    DB::table('certificates')->where('id', $cert->id)->update(['enrollment_id' => null]);

    optionalFinalQuizMigration()->up();

    expect(DB::table('certificates')->where('id', $cert->id)->value('enrollment_id'))->toBe($enrollmentId);
});

// Runs down() and up() for real, from the schema before the migration (quiz_attempt_id NOT NULL).
// DDL commits the test's transaction in MySQL, so the test writes no rows.
it('adds the switch, the enrolment link and a nullable quiz attempt on the old schema, and runs twice', function () {
    $migration = optionalFinalQuizMigration();
    $migration->down();
    Schema::table('certificates', fn ($t) => $t->dropForeign(['quiz_attempt_id']));
    DB::statement('ALTER TABLE certificates MODIFY quiz_attempt_id BIGINT UNSIGNED NOT NULL');
    Schema::table('certificates', fn ($t) => $t->foreign('quiz_attempt_id')->references('id')->on('quiz_attempts'));

    try {
        $migration->up();
        $migration->up();

        $columns = collect(Schema::getColumns('certificates'))->keyBy('name');
        $courseColumns = collect(Schema::getColumns('courses'))->keyBy('name');
        $keys = collect(Schema::getForeignKeys('certificates'))->flatMap(fn ($k) => $k['columns'])->all();
        expect($columns['quiz_attempt_id']['nullable'])->toBeTrue()
            ->and($columns['enrollment_id']['nullable'])->toBeTrue()
            ->and($keys)->toContain('quiz_attempt_id')->toContain('enrollment_id')
            ->and((string) $courseColumns['final_quiz_required']['default'])->toBe('1');
    } finally {
        $migration->up();
    }
});
