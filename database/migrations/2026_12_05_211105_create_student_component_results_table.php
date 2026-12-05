<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_component_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attempt_id')->constrained('student_exam_attempts')->cascadeOnDelete();
            $table->foreignId('component_id')->constrained('assessment_components')->cascadeOnDelete();
            $table->decimal('raw_score', 8, 2)->nullable();
            $table->decimal('weighted_pct', 8, 2)->nullable();
            $table->string('grade', 10)->nullable();
            $table->string('status', 30);
            $table->string('custom_remark')->nullable();
            $table->timestamps();

            $table->unique(['attempt_id', 'component_id'], 'component_results_attempt_component_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_component_results');
    }
};
