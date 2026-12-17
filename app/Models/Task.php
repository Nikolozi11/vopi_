<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'recurring_schedule_id',
        'occurrence_date',
        'title',
        'description',
        'type',
        'start_time',
        'end_time',
        'is_completed',
        'is_cancelled',
        'notified_at',
        'start_notified_at',
        'notify_count',
    ];

    protected $casts = [
        'occurrence_date' => 'date',
        'start_time' => 'datetime',
        'end_time' => 'datetime',
        'is_completed' => 'boolean',
        'is_cancelled' => 'boolean',
        'notified_at' => 'datetime',
        'start_notified_at' => 'datetime',
        'notify_count' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recurringSchedule(): BelongsTo
    {
        return $this->belongsTo(RecurringSchedule::class, 'recurring_schedule_id');
    }
}
