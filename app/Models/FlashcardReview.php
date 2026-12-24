<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FlashcardReview extends Model
{
    protected $fillable = [
        'user_id',
        'flashcard_id',
        'review_session_id',
        'idempotency_key',
        'is_scheduled',
        'rating',
        'prev_state',
        'next_state',
        'prev_interval_days',
        'next_interval_days',
        'prev_due_at',
        'next_due_at',
        'reviewed_at',
        'algorithm_version',
    ];

    protected function casts(): array
    {
        return [
            'is_scheduled' => 'boolean',
            'prev_interval_days' => 'integer',
            'next_interval_days' => 'integer',
            'prev_due_at' => 'datetime',
            'next_due_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function flashcard(): BelongsTo
    {
        return $this->belongsTo(Flashcard::class);
    }

    public function reviewSession(): BelongsTo
    {
        return $this->belongsTo(FlashcardReviewSession::class, 'review_session_id');
    }
}
