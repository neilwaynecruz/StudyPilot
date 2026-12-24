<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LearningEvidenceEvent extends Model
{
    public const SOURCE_FLASHCARD_SCHEDULED = 'flashcard_scheduled';

    public const SOURCE_FLASHCARD_FREE = 'flashcard_free';

    public const SOURCE_FLASHCARD_EXAM = 'flashcard_exam';

    public const SOURCE_ASSESSMENT_ANSWER = 'assessment_answer';

    protected $fillable = [
        'user_id',
        'subject_id',
        'subject_topic_id',
        'source_module',
        'source_type',
        'source_id',
        'result_score',
        'is_positive',
        'is_scheduled',
        'rating',
        'self_confidence',
        'occurred_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'result_score' => 'float',
            'is_positive' => 'boolean',
            'is_scheduled' => 'boolean',
            'occurred_at' => 'datetime',
            'metadata' => 'array',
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

    public function topic(): BelongsTo
    {
        return $this->belongsTo(SubjectTopic::class, 'subject_topic_id');
    }
}
