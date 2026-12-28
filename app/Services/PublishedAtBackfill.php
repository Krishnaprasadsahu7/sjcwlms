<?php

namespace App\Services;

use App\Models\Course;
use Illuminate\Support\Facades\DB;

/**
 * Dates the courses that were published before courses.published_at existed: the first
 * "course.published" audit entry, else the day the course was created. Never updated_at,
 * which moves on any edit and would show old courses as new.
 */
class PublishedAtBackfill
{
    public static function run(): void
    {
        $courses = DB::table('courses')->whereIn('status', ['published', 'archived'])->pluck('created_at', 'id');

        foreach ($courses as $id => $createdAt) {
            $published = DB::table('audit_logs')
                ->where('action', 'course.published')
                ->where('subject_type', Course::class)
                ->where('subject_id', $id)
                ->min('created_at');

            DB::table('courses')->where('id', $id)->update(['published_at' => $published ?? $createdAt]);
        }
    }
}
