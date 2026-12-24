<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weekly_reflections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('week_start_date');
            $table->text('went_well')->nullable();
            $table->text('challenges')->nullable();
            $table->text('improvements')->nullable();
            $table->text('next_week_priorities')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'week_start_date'], 'weekly_reflections_user_week_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weekly_reflections');
    }
};
