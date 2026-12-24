<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecoveryPlan extends Model
{
    public const STRATEGIES = ['balanced', 'deadline_first', 'light', 'focused'];

    public const STATUSES = ['accepted', 'rejected', 'superseded'];

    protected $fillable = [
        'user_id',
        'study_plan_id',
        'strategy',
        'status',
        'period_start',
        'period_end',
        'schedule_fingerprint',
        'idempotency_key',
        'recovery_reason',
        'assessment_snapshot',
        'original_schedule_snapshot',
        'proposed_schedule_snapshot',
        'changes_summary',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date:Y-m-d',
            'period_end' => 'date:Y-m-d',
            'assessment_snapshot' => 'array',
            'original_schedule_snapshot' => 'array',
            'proposed_schedule_snapshot' => 'array',
            'changes_summary' => 'array',
            'decided_at' => 'datetime',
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

    public function blocks(): HasMany
    {
        return $this->hasMany(StudyBlock::class, 'recovery_plan_id');
    }
}
