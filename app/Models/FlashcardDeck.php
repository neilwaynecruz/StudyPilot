<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FlashcardDeck extends Model
{
    protected $fillable = [
        'user_id',
        'subject_id',
        'name',
        'description',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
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

    public function cards(): HasMany
    {
        return $this->hasMany(Flashcard::class, 'deck_id');
    }

    public function reviewSessions(): HasMany
    {
        return $this->hasMany(FlashcardReviewSession::class, 'deck_id');
    }

    public function subjectTopics(): BelongsToMany
    {
        return $this->belongsToMany(SubjectTopic::class, 'flashcard_deck_subject_topic')->withTimestamps();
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
