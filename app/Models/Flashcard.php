<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Flashcard extends Model
{
    public const STATES = ['new', 'learning', 'review', 'relearning'];

    public const RATINGS = ['again', 'hard', 'good', 'easy'];

    protected $fillable = [
        'user_id',
        'deck_id',
        'reviewer_id',
        'front',
        'back',
        'hint',
        'topic',
        'notes',
        'tags',
        'state',
        'interval_days',
        'learning_step',
        'repetition_count',
        'lapse_count',
        'due_at',
        'last_reviewed_at',
        'version',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'interval_days' => 'integer',
            'learning_step' => 'integer',
            'repetition_count' => 'integer',
            'lapse_count' => 'integer',
            'due_at' => 'datetime',
            'last_reviewed_at' => 'datetime',
            'version' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function deck(): BelongsTo
    {
        return $this->belongsTo(FlashcardDeck::class, 'deck_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Reviewer::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(FlashcardReview::class);
    }

    public function examPreparations(): BelongsToMany
    {
        return $this->belongsToMany(ExamPreparation::class, 'exam_preparation_flashcards');
    }

    public function subjectTopics(): BelongsToMany
    {
        return $this->belongsToMany(SubjectTopic::class, 'flashcard_subject_topic')->withTimestamps();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    public function scopeArchived(Builder $query): Builder
    {
        return $query->whereNotNull('archived_at');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }
}
