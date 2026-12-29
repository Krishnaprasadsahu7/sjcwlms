<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A course's start and end date. Nullable: courses that exist already have none and run with no
 * limit until an admin gives them dates.
 *
 * In MySQL every DDL statement commits on its own, so each column is guarded by its own check of
 * the schema, and a later `migrate --force` finishes only what is missing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('courses', 'starts_on')) {
            Schema::table('courses', function (Blueprint $table) {
                $table->date('starts_on')->nullable()->after('status');
            });
        }
        if (! Schema::hasColumn('courses', 'ends_on')) {
            Schema::table('courses', function (Blueprint $table) {
                $table->date('ends_on')->nullable()->after('starts_on');
            });
        }
    }

    public function down(): void
    {
        foreach (['starts_on', 'ends_on'] as $column) {
            if (Schema::hasColumn('courses', $column)) {
                Schema::table('courses', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
