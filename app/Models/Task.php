<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Task extends Model
{
    use HasFactory;

    public const TYPES = [
        'Assignment', 'Quiz', 'Exam', 'Project',
        'Report', 'Presentation', 'Reviewer', 'Research', 'Personal',
    ];

    public const PRIORITIES = ['Low', 'Medium', 'High'];

    public const DIFFICULTIES = ['Easy', 'Moderate', 'Hard'];

    public const STATUSES = ['Pending', 'In Progress', 'Completed', 'Overdue'];

    protected $fillable = [
        'user_id',
        'subject_id',
        'title',
        'description',
        'task_type',
        'priority',
        'difficulty',
        'due_date',
        'estimated_hours',
        'progress',
        'status',
        'notes',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date:Y-m-d',
            'estimated_hours' => 'float',
            'progress' => 'integer',
            'completed_at' => 'datetime',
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

    public function subtasks(): HasMany
    {
        return $this->hasMany(TaskSubtask::class);
    }

    public function studySessions(): HasMany
    {
        return $this->hasMany(StudySession::class);
    }

    public function examPreparation(): HasOne
    {
        return $this->hasOne(ExamPreparation::class);
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', '!=', 'Completed');
    }

    public function isEffectivelyOverdue(): bool
    {
        if ($this->status === 'Completed') {
            return false;
        }

        return $this->due_date && $this->due_date->copy()->endOfDay()->isPast();
    }
}
