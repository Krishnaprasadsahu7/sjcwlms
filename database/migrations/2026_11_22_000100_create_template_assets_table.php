<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Immutable rows: an asset is never updated or deleted (see TemplateAsset::booted()).
        Schema::create('template_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained();
            $table->string('type', 20); // background, logo, signature, image
            $table->string('path');
            $table->string('original_name');
            $table->timestamps();
            $table->index(['department_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('template_assets');
    }
};
