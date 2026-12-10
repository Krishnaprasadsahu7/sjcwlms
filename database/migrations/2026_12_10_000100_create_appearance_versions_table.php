<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('appearance_versions')) {
            return;
        }

        // Published appearance snapshots; immutable, never updated or deleted. The latest row is live.
        Schema::create('appearance_versions', function (Blueprint $table) {
            $table->id();
            $table->json('data');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appearance_versions');
    }
};
