<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Reviewer extends Model
{
    use HasFactory;

    public const CONFIDENCE_LABELS = [
        'not_understood' => 'I do not understand yet',
        'little' => 'I understand a little',
        'can_explain' => 'I can explain it',
        'ready' => 'I am ready for quiz or exam',
    ];

    public const WEAK_LEVELS = ['not_understood', 'little'];

    protected $fillable = [
        'user_id',
        'subject_id',
        'title',
        'topic',
        'content',
        'tags',
        'confidence_level',
        'attachment_path',
        'attachment_name',
        'last_reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'last_reviewed_at' => 'datetime',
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

    public function studySessions(): HasMany
    {
        return $this->hasMany(StudySession::class);
    }

    public function flashcards(): HasMany
    {
        return $this->hasMany(Flashcard::class);
    }

    public function subjectTopics(): BelongsToMany
    {
        return $this->belongsToMany(SubjectTopic::class, 'reviewer_subject_topic')->withTimestamps();
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function scopeWeak(Builder $query): Builder
    {
        return $query->whereIn('confidence_level', self::WEAK_LEVELS);
    }

    public function isWeak(): bool
    {
        return in_array($this->confidence_level, self::WEAK_LEVELS, true);
    }

    public function confidenceLabel(): string
    {
        return self::CONFIDENCE_LABELS[$this->confidence_level] ?? 'I understand a little';
    }
}
