<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudyBlock extends Model
{
    public const STATUSES = ['scheduled', 'completed', 'missed', 'cancelled', 'rescheduled'];

    public const TYPES = ['task', 'reviewer', 'review', 'recovery', 'manual'];

    protected $fillable = [
        'user_id',
        'study_plan_id',
        'recovery_plan_id',
        'rescheduled_from_block_id',
        'subject_id',
        'task_id',
        'reviewer_id',
        'scheduled_start',
        'scheduled_end',
        'planned_minutes',
        'block_type',
        'status',
        'is_locked',
        'reason',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_start' => 'datetime',
            'scheduled_end' => 'datetime',
            'planned_minutes' => 'integer',
            'is_locked' => 'boolean',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function studyPlan(): BelongsTo
    {
        return $this->belongsTo(StudyPlan::class);
    }

    public function recoveryPlan(): BelongsTo
    {
        return $this->belongsTo(RecoveryPlan::class);
    }

    public function rescheduledFromBlock(): BelongsTo
    {
        return $this->belongsTo(self::class, 'rescheduled_from_block_id');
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

    public function studySessions(): HasMany
    {
        return $this->hasMany(StudySession::class);
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }
}
