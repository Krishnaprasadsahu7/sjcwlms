<?php

use Illuminate\Support\Facades\DB;

// Runs the migration's down() and up() for real. DDL commits the test's transaction in MySQL,
// so the test writes only its own department row and deletes it itself.
it('clears dangling default templates before adding the departments foreign key', function () {
    $migration = require database_path('migrations/2026_11_22_000700_add_certificate_columns_to_departments_courses_enrollments.php');
    $migration->down();
    $id = DB::table('departments')->insertGetId(['name' => 'Dangling', 'code' => 'DANGLE', 'default_template_id' => 999999]);

    try {
        $migration->up();
        expect(DB::table('departments')->where('id', $id)->value('default_template_id'))->toBeNull();
    } finally {
        DB::table('departments')->where('id', $id)->delete();
    }
});
