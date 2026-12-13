<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiAnalyticsReport extends Model
{
    protected $fillable = [
        'user_id',
        'report_date',
        'report',
        'refreshed_today',
    ];

    protected function casts(): array
    {
        return [
            'report_date' => 'date',
            'report' => 'array',
            'refreshed_today' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
