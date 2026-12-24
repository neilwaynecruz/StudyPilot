<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subjects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 32);
            $table->string('instructor')->nullable();
            $table->string('schedule')->nullable();
            $table->string('difficulty_level', 16)->default('Moderate');
            $table->string('color', 7)->default('#0F6E5C');
            $table->string('semester', 64)->default('1st Semester 2026-2027');
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'semester']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subjects');
    }
};
