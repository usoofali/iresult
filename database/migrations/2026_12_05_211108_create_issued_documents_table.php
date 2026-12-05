<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issued_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('attempt_id')->constrained('student_exam_attempts')->cascadeOnDelete();
            $table->string('document_type', 30);
            $table->string('verification_token', 64)->unique();
            $table->date('issued_date');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('snapshot_json');
            $table->unsignedInteger('printed_count')->default(1);
            $table->timestamps();

            $table->index(['student_id', 'attempt_id', 'document_type'], 'issued_docs_student_attempt_type_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issued_documents');
    }
};
