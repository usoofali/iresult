<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_id')->constrained('programs')->cascadeOnDelete();
            $table->string('exam_number', 100)->unique();
            $table->string('normalized_exam_number', 100)->index();
            $table->string('full_name');
            $table->string('gender', 20)->nullable();
            $table->unsignedSmallInteger('entry_year')->nullable();
            $table->unsignedSmallInteger('graduation_year')->nullable();
            $table->string('passport_path')->nullable();
            $table->string('academic_record', 100)->default('Good');
            $table->string('conduct', 100)->default('Good');
            $table->string('testimonial_comment', 150)->default('Satisfactory');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
