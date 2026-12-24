<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('task_type', 32)->default('Assignment');
            $table->string('priority', 16)->default('Medium');
            $table->string('difficulty', 16)->default('Moderate');
            $table->date('due_date')->index();
            $table->decimal('estimated_hours', 5, 2)->default(1.00);
            $table->unsignedTinyInteger('progress')->default(0);
            $table->string('status', 24)->default('Pending');
            $table->text('notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
