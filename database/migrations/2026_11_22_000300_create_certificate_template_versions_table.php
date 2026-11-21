<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Saving a template creates a new version; existing versions are never changed.
        Schema::create('certificate_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('certificate_templates');
            $table->unsignedInteger('version');
            $table->string('page_size', 10); // A4, Letter
            $table->string('orientation', 10); // landscape, portrait
            $table->foreignId('background_asset_id')->nullable()->constrained('template_assets');
            $table->json('elements');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->unique(['template_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificate_template_versions');
    }
};
