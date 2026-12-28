<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->timestamp('published_at')->nullable()->after('status');
        });

        $this->backfill();
    }

    /**
     * Dates the courses published before this column existed: the first "course.published"
     * audit entry, else the day the course was created. Never updated_at, which moves on any
     * edit and would show old courses as new. Self-contained, so later app changes can't alter it.
     */
    public function backfill(): void
    {
        $courses = DB::table('courses')->whereIn('status', ['published', 'archived'])->pluck('created_at', 'id');

        foreach ($courses as $id => $createdAt) {
            $published = DB::table('audit_logs')
                ->where('action', 'course.published')
                ->where('subject_type', 'App\Models\Course')
                ->where('subject_id', $id)
                ->min('created_at');

            DB::table('courses')->where('id', $id)->update(['published_at' => $published ?? $createdAt]);
        }
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn('published_at');
        });
    }
};
