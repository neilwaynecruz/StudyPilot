<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TopicMasterySnapshot extends Model
{
    protected $fillable = [
        'user_id',
        'subject_topic_id',
        'captured_date',
        'algorithm_version',
        'score',
        'status',
        'evidence_count',
        'dimensions',
    ];

    protected function casts(): array
    {
        return [
            'captured_date' => 'date',
            'score' => 'integer',
            'evidence_count' => 'integer',
            'dimensions' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(SubjectTopic::class, 'subject_topic_id');
    }
}
