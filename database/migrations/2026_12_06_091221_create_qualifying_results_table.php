<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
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

            $table->unique(['student_id', 'graduation_session'], 'qualifying_student_session_unique');
            $table->index(['program_id', 'graduation_session', 'is_passed'], 'qualifying_program_session_passed_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qualifying_results');
    }
};
