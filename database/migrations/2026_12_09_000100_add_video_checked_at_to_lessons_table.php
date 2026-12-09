<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('lessons', 'video_checked_at')) {
            Schema::table('lessons', function (Blueprint $table) {
                $table->timestamp('video_checked_at')->nullable()->after('video_status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('lessons', 'video_checked_at')) {
            Schema::table('lessons', function (Blueprint $table) {
                $table->dropColumn('video_checked_at');
            });
        }
    }
};
