<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recovery_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('study_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('strategy', 24);
            $table->string('status', 24)->default('accepted'); // accepted | rejected | superseded
            $table->date('period_start');
            $table->date('period_end');
            $table->string('schedule_fingerprint', 64);
            $table->string('idempotency_key', 64)->nullable();
            $table->text('recovery_reason')->nullable();
            $table->json('assessment_snapshot')->nullable();
            $table->json('original_schedule_snapshot')->nullable();
            $table->json('proposed_schedule_snapshot')->nullable();
            $table->json('changes_summary')->nullable();
            $table->timestamp('decided_at');
            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key'], 'recovery_plans_user_idem_unique');
            $table->index(['user_id', 'status', 'decided_at'], 'recovery_plans_user_status_idx');
        });

        Schema::table('study_blocks', function (Blueprint $table): void {
            $table->foreignId('recovery_plan_id')
                ->nullable()
                ->after('study_plan_id')
                ->constrained('recovery_plans')
                ->nullOnDelete();
            $table->foreignId('rescheduled_from_block_id')
                ->nullable()
                ->after('recovery_plan_id')
                ->constrained('study_blocks')
                ->nullOnDelete();

            $table->index('recovery_plan_id', 'study_blocks_recovery_plan_idx');
            $table->index('rescheduled_from_block_id', 'study_blocks_rescheduled_from_idx');
        });
    }

    public function down(): void
    {
        Schema::table('study_blocks', function (Blueprint $table): void {
            $table->dropForeign(['rescheduled_from_block_id']);
            $table->dropForeign(['recovery_plan_id']);
            $table->dropIndex('study_blocks_rescheduled_from_idx');
            $table->dropIndex('study_blocks_recovery_plan_idx');
            $table->dropColumn(['rescheduled_from_block_id', 'recovery_plan_id']);
        });

        Schema::dropIfExists('recovery_plans');
    }
};
