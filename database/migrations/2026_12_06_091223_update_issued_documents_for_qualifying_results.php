<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('issued_documents', function (Blueprint $table): void {
            $table->unsignedBigInteger('attempt_id')->nullable()->change();
            $table->foreignId('qualifying_result_id')
                ->nullable()
                ->after('attempt_id')
                ->constrained('qualifying_results')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('issued_documents', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('qualifying_result_id');
            $table->unsignedBigInteger('attempt_id')->nullable(false)->change();
        });
    }
};
