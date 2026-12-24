<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudyPreference extends Model
{
    public const DEFAULTS = [
        'preferred_block_minutes' => 45,
        'min_block_minutes' => 20,
        'max_block_minutes' => 90,
        'break_minutes' => 10,
        'max_daily_study_minutes' => 240,
        'flexibility_reserve_percent' => 15,
    ];

    protected $fillable = [
        'user_id',
        'preferred_block_minutes',
        'min_block_minutes',
        'max_block_minutes',
        'break_minutes',
        'max_daily_study_minutes',
        'flexibility_reserve_percent',
    ];

    protected function casts(): array
    {
        return [
            'preferred_block_minutes' => 'integer',
            'min_block_minutes' => 'integer',
            'max_block_minutes' => 'integer',
            'break_minutes' => 'integer',
            'max_daily_study_minutes' => 'integer',
            'flexibility_reserve_percent' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
