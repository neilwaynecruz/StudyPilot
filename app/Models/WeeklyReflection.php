<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WeeklyReflection extends Model
{
    protected $fillable = [
        'user_id',
        'week_start_date',
        'went_well',
        'challenges',
        'improvements',
        'next_week_priorities',
    ];

    protected function casts(): array
    {
        return [
            'week_start_date' => 'date:Y-m-d',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
