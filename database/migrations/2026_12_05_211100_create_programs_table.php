<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('regulatory_body_id')->constrained('regulatory_bodies')->cascadeOnDelete();
            $table->string('name');
            $table->string('department_name');
            $table->string('cadre_code', 50);
            $table->string('grading_mode', 40);
            $table->json('pass_statuses_json');
            $table->json('statement_columns_config_json')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['regulatory_body_id', 'cadre_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('programs');
    }
};
