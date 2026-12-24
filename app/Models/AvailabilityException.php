<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AvailabilityException extends Model
{
    protected $fillable = [
        'user_id',
        'exception_date',
        'start_time',
        'end_time',
        'exception_type',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'exception_date' => 'date:Y-m-d',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
