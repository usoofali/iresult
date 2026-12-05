<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('exam_diet_id')->constrained('exam_diets')->cascadeOnDelete();
            $table->string('gateway', 30);
            $table->string('reference', 100)->unique();
            $table->unsignedBigInteger('amount_kobo');
            $table->string('currency', 10)->default('NGN');
            $table->string('status', 30)->default('pending');
            $table->json('gateway_payload_json')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'exam_diet_id', 'status'], 'payment_orders_student_diet_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_orders');
    }
};
