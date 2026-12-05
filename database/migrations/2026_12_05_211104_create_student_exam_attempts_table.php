<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_exam_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('exam_diet_id')->constrained('exam_diets')->cascadeOnDelete();
            $table->unsignedSmallInteger('attempt_number')->default(1);
            $table->decimal('sub_total', 8, 2)->nullable();
            $table->decimal('sub_total_pct', 6, 2)->nullable();
            $table->decimal('total_pct', 6, 2)->nullable();
            $table->string('overall_status', 40);
            $table->string('overall_remark')->nullable();
            $table->text('referred_or_carryover_items')->nullable();
            $table->boolean('is_passed')->default(false);
            $table->json('raw_import_row_json')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'exam_diet_id', 'attempt_number'], 'attempts_student_diet_attempt_unique');
            $table->index(['exam_diet_id', 'is_passed']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_exam_attempts');
    }
};
