<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_components', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_id')->constrained('programs')->cascadeOnDelete();
            $table->string('code', 50);
            $table->string('title');
            $table->string('component_type', 30);
            $table->decimal('max_score', 6, 2)->nullable();
            $table->decimal('weight_pct', 6, 2)->nullable();
            $table->decimal('pass_mark', 6, 2)->nullable();
            $table->unsignedTinyInteger('credit_unit')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['program_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_components');
    }
};
