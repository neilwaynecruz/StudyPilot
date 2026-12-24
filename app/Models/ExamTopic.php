<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamTopic extends Model
{
    protected $fillable = [
        'exam_preparation_id',
        'title',
        'description',
        'is_reviewed',
        'reviewed_at',
        'reviewer_id',
        'deck_id',
        'subject_topic_id',
    ];

    protected function casts(): array
    {
        return [
            'is_reviewed' => 'boolean',
            'reviewed_at' => 'datetime',
        ];
    }

    public function examPreparation(): BelongsTo
    {
        return $this->belongsTo(ExamPreparation::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Reviewer::class);
    }

    public function deck(): BelongsTo
    {
        return $this->belongsTo(FlashcardDeck::class, 'deck_id');
    }

    public function subjectTopic(): BelongsTo
    {
        return $this->belongsTo(SubjectTopic::class, 'subject_topic_id');
    }
}
