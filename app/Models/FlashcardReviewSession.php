<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FlashcardReviewSession extends Model
{
    public const MODES = ['scheduled', 'free', 'exam'];

    public const STATUSES = ['active', 'completed', 'abandoned'];

    protected $fillable = [
        'user_id',
        'deck_id',
        'exam_preparation_id',
        'study_block_id',
        'study_session_id',
        'mode',
        'status',
        'started_at',
        'completed_at',
        'duration_seconds',
        'cards_reviewed',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'duration_seconds' => 'integer',
            'cards_reviewed' => 'integer',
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

    public function examPreparation(): BelongsTo
    {
        return $this->belongsTo(ExamPreparation::class);
    }

    public function studyBlock(): BelongsTo
    {
        return $this->belongsTo(StudyBlock::class);
    }

    public function studySession(): BelongsTo
    {
        return $this->belongsTo(StudySession::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(FlashcardReview::class, 'review_session_id');
    }
}
