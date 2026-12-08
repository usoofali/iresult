<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->decimal('cgpa', 4, 2)->nullable()->index()->after('graduation_year');
            $table->string('graduation_session', 50)->nullable()->index()->after('cgpa');
        });

        if (Schema::hasTable('qualifying_results')) {
            $rows = DB::table('qualifying_results')
                ->orderBy('id')
                ->get(['student_id', 'matric_number', 'graduation_session', 'cgpa']);

            foreach ($rows as $row) {
                DB::table('students')
                    ->where('id', $row->student_id)
                    ->update([
                        'cgpa' => $row->cgpa,
                        'graduation_session' => $row->graduation_session,
                        'matric_number' => $row->matric_number,
                        'normalized_matric_number' => strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $row->matric_number)),
                    ]);
            }
        }

        if (Schema::hasColumn('issued_documents', 'qualifying_result_id')) {
            Schema::table('issued_documents', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('qualifying_result_id');
            });
        }

        Schema::dropIfExists('qualifying_results');
    }

    public function down(): void
    {
        Schema::create('qualifying_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('program_id')->constrained('programs')->cascadeOnDelete();
            $table->foreignId('grading_system_id')->constrained('grading_systems')->restrictOnDelete();
            $table->string('matric_number', 100)->index();
            $table->string('graduation_session', 50)->index();
            $table->decimal('cgpa', 4, 2);
            $table->string('classification', 80);
            $table->boolean('is_passed')->default(true);
            $table->string('remarks')->nullable();
            $table->timestamps();
        });

        Schema::table('issued_documents', function (Blueprint $table): void {
            $table->foreignId('qualifying_result_id')
                ->nullable()
                ->after('attempt_id')
                ->constrained('qualifying_results')
                ->cascadeOnDelete();
        });

        Schema::table('students', function (Blueprint $table): void {
            $table->dropIndex(['cgpa']);
            $table->dropIndex(['graduation_session']);
            $table->dropColumn(['cgpa', 'graduation_session']);
        });
    }
};
