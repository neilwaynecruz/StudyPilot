<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LearningRecommendationState extends Model
{
    public const STATUSES = ['viewed', 'accepted', 'dismissed', 'completed'];

    protected $fillable = [
        'user_id',
        'recommendation_key',
        'status',
        'acted_at',
        'cooldown_until',
    ];

    protected function casts(): array
    {
        return [
            'acted_at' => 'datetime',
            'cooldown_until' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
