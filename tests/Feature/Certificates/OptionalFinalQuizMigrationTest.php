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

/** Puts certificates back as they were before the migration: no enrollment_id, quiz_attempt_id NOT NULL with its key. */
function optionalFinalQuizOldSchema(object $migration): void
{
    $migration->down();
    if (collect(Schema::getForeignKeys('certificates'))->contains(fn ($k) => $k['columns'] === ['quiz_attempt_id'])) {
        Schema::table('certificates', fn ($t) => $t->dropForeign(['quiz_attempt_id']));
    }
    DB::statement('ALTER TABLE certificates MODIFY quiz_attempt_id BIGINT UNSIGNED NOT NULL');
    Schema::table('certificates', fn ($t) => $t->foreign('quiz_attempt_id')->references('id')->on('quiz_attempts'));
}

function expectOptionalFinalQuizSchema(): void
{
    $columns = collect(Schema::getColumns('certificates'))->keyBy('name');
    $courseColumns = collect(Schema::getColumns('courses'))->keyBy('name');
    $keys = collect(Schema::getForeignKeys('certificates'))->map(fn ($k) => $k['columns'])->all();
    expect($columns['quiz_attempt_id']['nullable'])->toBeTrue()
        ->and($columns['enrollment_id']['nullable'])->toBeTrue()
        ->and($keys)->toContain(['quiz_attempt_id'])->toContain(['enrollment_id'])
        ->and(collect($keys)->filter(fn ($c) => $c === ['quiz_attempt_id'])->count())->toBe(1)
        ->and(collect($keys)->filter(fn ($c) => $c === ['enrollment_id'])->count())->toBe(1)
        ->and((string) $courseColumns['final_quiz_required']['default'])->toBe('1');
}

// The tests below run DDL for real. DDL commits the test's transaction in MySQL, so they write
// no rows, and each leaves the migrated schema behind whatever happens.
it('adds the switch, the enrolment link and a nullable quiz attempt on the old schema, and runs twice', function () {
    $migration = optionalFinalQuizMigration();
    optionalFinalQuizOldSchema($migration);

    try {
        $migration->up();
        $migration->up();
        expectOptionalFinalQuizSchema();
    } finally {
        $migration->up();
    }
});

it('finishes a run that stopped part way', function (string $state) {
    $migration = optionalFinalQuizMigration();
    optionalFinalQuizOldSchema($migration);

    try {
        // The schema as a run that stopped after that statement leaves it.
        match ($state) {
            'attempt key dropped' => Schema::table('certificates', fn ($t) => $t->dropForeign(['quiz_attempt_id'])),
            'attempt nullable without key' => (function () {
                Schema::table('certificates', fn ($t) => $t->dropForeign(['quiz_attempt_id']));
                DB::statement('ALTER TABLE certificates MODIFY quiz_attempt_id BIGINT UNSIGNED NULL');
            })(),
            'enrolment column without key' => Schema::table('certificates', fn ($t) => $t->unsignedBigInteger('enrollment_id')->nullable()),
            'switch column only' => Schema::table('courses', fn ($t) => $t->boolean('final_quiz_required')->default(true)),
        };
        $keys = collect(Schema::getForeignKeys('certificates'))->map(fn ($k) => $k['columns']);
        expect($keys->contains(['quiz_attempt_id']))->toBe(! str_starts_with($state, 'attempt'));

        $migration->up();
        expectOptionalFinalQuizSchema();
    } finally {
        $migration->up();
    }
})->with(['attempt key dropped', 'attempt nullable without key', 'enrolment column without key', 'switch column only']);
