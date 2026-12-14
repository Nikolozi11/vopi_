<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiAnalyticsReport extends Model
{
    protected $fillable = [
        'user_id',
        'report_date',
        'refreshed_today',
        'report',
    ];

    protected function casts(): array
    {
        return [
            'refreshed_today' => 'boolean',
            'report' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
