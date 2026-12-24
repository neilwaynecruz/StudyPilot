<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_availabilities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 1 (Mon) .. 7 (Sun)
            $table->time('start_time');
            $table->time('end_time');
            $table->timestamps();

            $table->index(['user_id', 'day_of_week']);
        });

        Schema::create('availability_exceptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('exception_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('exception_type', 24); // available | unavailable
            $table->string('description', 200)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'exception_date']);
        });

        Schema::create('study_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('preferred_block_minutes')->default(45);
            $table->unsignedSmallInteger('min_block_minutes')->default(20);
            $table->unsignedSmallInteger('max_block_minutes')->default(90);
            $table->unsignedSmallInteger('break_minutes')->default(10);
            $table->unsignedSmallInteger('max_daily_study_minutes')->default(240);
            $table->unsignedTinyInteger('flexibility_reserve_percent')->default(15);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_preferences');
        Schema::dropIfExists('availability_exceptions');
        Schema::dropIfExists('study_availabilities');
    }
};
