<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subject_topics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('subject_topics')->nullOnDelete();
            $table->string('name', 140);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'subject_id', 'archived_at'], 'topics_user_subject_arch_idx');
            $table->index(['subject_id', 'parent_id', 'display_order'], 'topics_subject_parent_order_idx');
        });

        Schema::create('flashcard_subject_topic', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('flashcard_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_topic_id')->constrained('subject_topics')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['flashcard_id', 'subject_topic_id'], 'card_topic_unique');
            $table->index('subject_topic_id', 'card_topic_topic_idx');
        });

        Schema::create('flashcard_deck_subject_topic', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('flashcard_deck_id')->constrained('flashcard_decks')->cascadeOnDelete();
            $table->foreignId('subject_topic_id')->constrained('subject_topics')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['flashcard_deck_id', 'subject_topic_id'], 'deck_topic_unique');
            $table->index('subject_topic_id', 'deck_topic_topic_idx');
        });

        Schema::create('reviewer_subject_topic', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reviewer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_topic_id')->constrained('subject_topics')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['reviewer_id', 'subject_topic_id'], 'reviewer_topic_unique');
            $table->index('subject_topic_id', 'reviewer_topic_topic_idx');
        });

        Schema::table('exam_topics', function (Blueprint $table): void {
            $table->foreignId('subject_topic_id')
                ->nullable()
                ->after('deck_id')
                ->constrained('subject_topics')
                ->nullOnDelete();
            $table->index('subject_topic_id', 'exam_topics_subject_topic_idx');
        });
    }

    public function down(): void
    {
        Schema::table('exam_topics', function (Blueprint $table): void {
            $table->dropForeign(['subject_topic_id']);
            $table->dropIndex('exam_topics_subject_topic_idx');
            $table->dropColumn('subject_topic_id');
        });

        Schema::dropIfExists('reviewer_subject_topic');
        Schema::dropIfExists('flashcard_deck_subject_topic');
        Schema::dropIfExists('flashcard_subject_topic');
        Schema::dropIfExists('subject_topics');
    }
};
