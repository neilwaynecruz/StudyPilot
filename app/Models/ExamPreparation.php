<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamPreparation extends Model
{
    protected $fillable = [
        'user_id',
        'task_id',
        'notes',
        'target_recall_percent',
    ];

    protected function casts(): array
    {
        return [
            'target_recall_percent' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function topics(): HasMany
    {
        return $this->hasMany(ExamTopic::class);
    }

    public function flashcards(): BelongsToMany
    {
        return $this->belongsToMany(Flashcard::class, 'exam_preparation_flashcards');
    }
}
