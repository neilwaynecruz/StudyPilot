<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudySession extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'subject_id',
        'task_id',
        'reviewer_id',
        'study_block_id',
        'duration_minutes',
        'session_date',
        'notes',
        'focus_rating',
        'focus_session_id',
    ];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'session_date' => 'date:Y-m-d',
            'focus_rating' => 'integer',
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

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Reviewer::class);
    }

    public function studyBlock(): BelongsTo
    {
        return $this->belongsTo(StudyBlock::class);
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }
}
