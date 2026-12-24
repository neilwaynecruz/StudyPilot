<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_evidence_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_topic_id')->constrained('subject_topics')->cascadeOnDelete();
            $table->string('source_module', 32);
            $table->string('source_type', 32);
            $table->unsignedBigInteger('source_id');
            $table->decimal('result_score', 4, 3);
            $table->boolean('is_positive')->default(false);
            $table->boolean('is_scheduled')->default(true);
            $table->string('rating', 16)->nullable();
            $table->string('self_confidence', 32)->nullable();
            $table->timestamp('occurred_at');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'subject_topic_id', 'source_type', 'source_id'], 'evidence_idem_unique');
            $table->index(['user_id', 'subject_topic_id', 'occurred_at'], 'evidence_user_topic_time_idx');
            $table->index(['user_id', 'subject_id', 'occurred_at'], 'evidence_user_subject_time_idx');
        });

        Schema::create('topic_mastery_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_topic_id')->constrained('subject_topics')->cascadeOnDelete();
            $table->date('captured_date');
            $table->string('algorithm_version', 24)->default('mastery-v1');
            $table->unsignedTinyInteger('score')->nullable();
            $table->string('status', 24);
            $table->unsignedInteger('evidence_count')->default(0);
            $table->json('dimensions')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'subject_topic_id', 'captured_date', 'algorithm_version'], 'mastery_snap_unique');
            $table->index(['user_id', 'subject_topic_id', 'captured_date'], 'mastery_snap_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('topic_mastery_snapshots');
        Schema::dropIfExists('learning_evidence_events');
    }
};
