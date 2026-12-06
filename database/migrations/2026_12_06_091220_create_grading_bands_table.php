<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grading_bands', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('grading_system_id')->constrained('grading_systems')->cascadeOnDelete();
            $table->decimal('min_cgpa', 4, 2);
            $table->decimal('max_cgpa', 4, 2);
            $table->string('classification', 80);
            $table->boolean('is_passing')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(1);
            $table->timestamps();

            $table->index(['grading_system_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grading_bands');
    }
};
