<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programs', function (Blueprint $table): void {
            $table->foreignId('grading_system_id')
                ->nullable()
                ->after('grading_mode')
                ->constrained('grading_systems')
                ->nullOnDelete();
        });

        Schema::table('students', function (Blueprint $table): void {
            $table->string('matric_number', 100)->nullable()->unique()->after('normalized_exam_number');
            $table->string('normalized_matric_number', 100)->nullable()->index()->after('matric_number');
        });
    }

    public function down(): void
    {
        Schema::table('programs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('grading_system_id');
        });

        Schema::table('students', function (Blueprint $table): void {
            $table->dropIndex(['normalized_matric_number']);
            $table->dropUnique(['matric_number']);
            $table->dropColumn(['matric_number', 'normalized_matric_number']);
        });
    }
};
