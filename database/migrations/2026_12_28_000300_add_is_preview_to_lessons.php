<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->boolean('is_preview')->default(false)->after('title');
        });

        $this->backfill();
    }

    /** Makes the first lesson of every course (lowest position, ties by id) a free preview. */
    public function backfill(): void
    {
        $first = DB::table('lessons')
            ->orderBy('course_id')->orderBy('position')->orderBy('id')
            ->get(['id', 'course_id'])
            ->unique('course_id')
            ->pluck('id');

        foreach ($first->chunk(500) as $ids) {
            DB::table('lessons')->whereIn('id', $ids->all())->update(['is_preview' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->dropColumn('is_preview');
        });
    }
};
