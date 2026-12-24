<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 24)->default('active'); // active | superseded
            $table->timestamp('generated_at');
            $table->string('algorithm_version', 24)->default('greedy-v1');
            $table->string('fingerprint', 64)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'period_start']);
        });

        Schema::create('study_blocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('study_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('scheduled_start');
            $table->dateTime('scheduled_end');
            $table->unsignedSmallInteger('planned_minutes');
            $table->string('block_type', 24)->default('task'); // task | reviewer | recovery | manual
            $table->string('status', 24)->default('scheduled'); // scheduled | completed | missed | cancelled
            $table->boolean('is_locked')->default(false);
            $table->text('reason')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'scheduled_start']);
            $table->index(['user_id', 'status', 'scheduled_start']);
        });

        Schema::table('study_sessions', function (Blueprint $table): void {
            $table->foreignId('study_block_id')->nullable()->after('reviewer_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('study_sessions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('study_block_id');
        });
        Schema::dropIfExists('study_blocks');
        Schema::dropIfExists('study_plans');
    }
};
