<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_diets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('regulatory_body_id')->constrained('regulatory_bodies')->cascadeOnDelete();
            $table->foreignId('program_id')->nullable()->constrained('programs')->nullOnDelete();
            $table->string('title');
            $table->unsignedSmallInteger('exam_year');
            $table->string('exam_period', 80)->nullable();
            $table->string('exam_type', 30)->default('regular');
            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['regulatory_body_id', 'exam_year', 'exam_type'], 'exam_diets_body_year_type_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_diets');
    }
};
