<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubjectTopic extends Model
{
    protected $fillable = [
        'user_id',
        'subject_id',
        'parent_id',
        'name',
        'description',
        'display_order',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'display_order' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('display_order')->orderBy('name');
    }

    public function flashcards(): BelongsToMany
    {
        return $this->belongsToMany(Flashcard::class, 'flashcard_subject_topic')->withTimestamps();
    }

    public function flashcardDecks(): BelongsToMany
    {
        return $this->belongsToMany(FlashcardDeck::class, 'flashcard_deck_subject_topic')->withTimestamps();
    }

    public function reviewers(): BelongsToMany
    {
        return $this->belongsToMany(Reviewer::class, 'reviewer_subject_topic')->withTimestamps();
    }

    public function examTopics(): HasMany
    {
        return $this->hasMany(ExamTopic::class, 'subject_topic_id');
    }

    public function evidenceEvents(): HasMany
    {
        return $this->hasMany(LearningEvidenceEvent::class, 'subject_topic_id');
    }

    public function masterySnapshots(): HasMany
    {
        return $this->hasMany(TopicMasterySnapshot::class, 'subject_topic_id');
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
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
