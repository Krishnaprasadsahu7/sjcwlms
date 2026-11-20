<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('student')->after('password');
            $table->foreignId('department_id')->nullable()->after('role')
                ->constrained('departments')->restrictOnDelete();
            $table->string('roll_number')->nullable()->unique()->after('department_id');
            $table->string('phone')->nullable()->after('roll_number');
            $table->string('status')->default('active')->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
            $table->dropUnique(['roll_number']);
            $table->dropColumn(['role', 'roll_number', 'phone', 'status']);
        });
    }
};
