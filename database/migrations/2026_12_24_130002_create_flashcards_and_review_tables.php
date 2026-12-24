<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flashcard_decks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'subject_id', 'archived_at'], 'decks_user_subject_arch_idx');
        });

        Schema::create('flashcards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deck_id')->constrained('flashcard_decks')->cascadeOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained()->nullOnDelete();
            $table->text('front');
            $table->text('back');
            $table->text('hint')->nullable();
            $table->string('topic', 160)->nullable();
            $table->text('notes')->nullable();
            $table->json('tags')->nullable();
            $table->string('state', 20)->default('new');
            $table->unsignedInteger('interval_days')->default(0);
            $table->unsignedTinyInteger('learning_step')->default(0);
            $table->unsignedInteger('repetition_count')->default(0);
            $table->unsignedInteger('lapse_count')->default(0);
            $table->timestamp('due_at')->nullable();
            $table->timestamp('last_reviewed_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'state', 'due_at'], 'cards_user_state_due_idx');
            $table->index(['deck_id', 'archived_at'], 'cards_deck_arch_idx');
            $table->index(['user_id', 'reviewer_id'], 'cards_user_reviewer_idx');
        });

        Schema::create('exam_preparations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('notes')->nullable();
            $table->unsignedTinyInteger('target_recall_percent')->default(80);
            $table->timestamps();

            $table->index('user_id', 'exam_prep_user_idx');
        });

        Schema::create('exam_topics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_preparation_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->boolean('is_reviewed')->default(false);
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('deck_id')->nullable()->constrained('flashcard_decks')->nullOnDelete();
            $table->timestamps();

            $table->index(['exam_preparation_id', 'is_reviewed'], 'exam_topics_prep_rev_idx');
        });

        Schema::create('exam_preparation_flashcards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_preparation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('flashcard_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['exam_preparation_id', 'flashcard_id'], 'exam_prep_card_unique');
        });

        Schema::create('flashcard_review_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deck_id')->nullable()->constrained('flashcard_decks')->nullOnDelete();
            $table->foreignId('exam_preparation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('study_block_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('study_session_id')->nullable()->constrained()->nullOnDelete();
            $table->string('mode', 20)->default('scheduled');
            $table->string('status', 20)->default('active');
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->unsignedInteger('cards_reviewed')->default(0);
            $table->timestamps();

            $table->index(['user_id', 'status', 'started_at'], 'rev_sess_user_status_idx');
        });

        Schema::create('flashcard_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('flashcard_id')->constrained()->cascadeOnDelete();
            $table->foreignId('review_session_id')->constrained('flashcard_review_sessions')->cascadeOnDelete();
            $table->string('idempotency_key', 64);
            $table->boolean('is_scheduled')->default(true);
            $table->string('rating', 10);
            $table->string('prev_state', 20);
            $table->string('next_state', 20);
            $table->unsignedInteger('prev_interval_days')->default(0);
            $table->unsignedInteger('next_interval_days')->default(0);
            $table->timestamp('prev_due_at')->nullable();
            $table->timestamp('next_due_at')->nullable();
            $table->timestamp('reviewed_at');
            $table->string('algorithm_version', 24)->default('interval-v1');
            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key'], 'reviews_user_idem_unique');
            $table->index(['flashcard_id', 'reviewed_at'], 'reviews_card_time_idx');
            $table->index(['user_id', 'is_scheduled', 'reviewed_at'], 'reviews_user_sched_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flashcard_reviews');
        Schema::dropIfExists('flashcard_review_sessions');
        Schema::dropIfExists('exam_preparation_flashcards');
        Schema::dropIfExists('exam_topics');
        Schema::dropIfExists('exam_preparations');
        Schema::dropIfExists('flashcards');
        Schema::dropIfExists('flashcard_decks');
    }
};
