<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institution_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('institution_name');
            $table->string('institution_short_name', 80);
            $table->string('address', 500);
            $table->string('logo_path')->nullable();
            $table->string('primary_color', 20)->default('#0b5030');
            $table->string('email')->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('website')->nullable();
            $table->string('footer_text')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institution_settings');
    }
};
