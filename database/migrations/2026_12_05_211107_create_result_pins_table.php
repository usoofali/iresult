<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('result_pins', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('exam_diet_id')->constrained('exam_diets')->cascadeOnDelete();
            $table->text('pin_code_encrypted');
            $table->string('pin_lookup_hash', 64)->index();
            $table->string('batch_reference', 100)->nullable()->index();
            $table->string('status', 30)->default('active');
            $table->unsignedInteger('usage_count')->default(0);
            $table->unsignedInteger('max_uses')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('payment_order_id')->nullable()->constrained('payment_orders')->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'exam_diet_id', 'status'], 'result_pins_student_diet_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('result_pins');
    }
};
