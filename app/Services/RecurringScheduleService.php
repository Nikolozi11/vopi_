<?php

namespace App\Services;

use App\Models\RecurringSchedule;
use App\Models\Task;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

class RecurringScheduleService
{
    public function virtualSlotsForRange(
        int $userId,
        Carbon $from,
        Carbon $to,
        ?Collection $existingTasks = null
    ): Collection {
        $rules = RecurringSchedule::query()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->get();

        if ($rules->isEmpty()) {
            return collect();
        }

        $rangeStart = $from->copy()->startOfDay();
        $rangeEnd = $to->copy()->endOfDay();

        $tasks = $existingTasks ?? Task::query()
            ->where('user_id', $userId)
            ->whereNotNull('recurring_schedule_id')
            ->where(function ($query) use ($rangeStart, $rangeEnd) {
                $query->whereBetween('occurrence_date', [
                    $rangeStart->toDateString(),
                    $rangeEnd->toDateString(),
                ])->orWhereBetween('start_time', [$rangeStart, $rangeEnd]);
            })
            ->get();

        $overriddenKeys = [];

        foreach ($tasks as $task) {
            if (! $task->recurring_schedule_id) {
                continue;
            }

            $dateString = $task->occurrence_date
                ? Carbon::parse($task->occurrence_date)->toDateString()
                : ($task->start_time ? Carbon::parse($task->start_time)->toDateString() : null);

            if ($dateString !== null) {
                $overriddenKeys[$task->recurring_schedule_id . ':' . $dateString] = true;
            }
        }

        $slots = collect();
        $period = CarbonPeriod::create($rangeStart, '1 day', $rangeEnd->copy()->startOfDay());

        foreach ($period as $day) {
            $dateString = $day->toDateString();
            $dayOfWeek = $day->dayOfWeek;

            foreach ($rules as $rule) {
                if ((int) $rule->day_of_week !== (int) $dayOfWeek) {
                    continue;
                }

                $key = $rule->id . ':' . $dateString;
                if (isset($overriddenKeys[$key])) {
                    continue;
                }

                [$startAt, $endAt] = $this->resolveStartEndForDay($day, (string) $rule->start_time, (string) $rule->end_time);

                $slots->push([
                    'id' => null,
                    'virtual_key' => $rule->id . ':' . $dateString,
                    'is_virtual' => true,
                    'rule_id' => $rule->id,
                    'recurring_schedule_id' => $rule->id,
                    'occurrence_date' => $dateString,
                    'title' => $rule->title,
                    'description' => $rule->description,
                    'type' => $rule->type ?: 'activity',
                    'start_time' => $startAt->format('H:i'),
                    'end_time' => $endAt->format('H:i'),
                    'start_at' => $startAt,
                    'end_at' => $endAt,
                    'is_completed' => false,
                    'is_cancelled' => false,
                ]);
            }
        }

        return $slots->sortBy('start_at')->values();
    }

    public function materializeOccurrence(
        int $userId,
        int $ruleId,
        string $occurrenceDate,
        array $attributes = []
    ): Task {
        $rule = RecurringSchedule::query()
            ->where('user_id', $userId)
            ->findOrFail($ruleId);

        $day = Carbon::parse($occurrenceDate)->startOfDay();
        [$defaultStart, $defaultEnd] = $this->resolveStartEndForDay($day, (string) $rule->start_time, (string) $rule->end_time);

        $task = Task::query()->firstOrNew([
            'user_id' => $userId,
            'recurring_schedule_id' => $rule->id,
            'occurrence_date' => $day->toDateString(),
        ]);

        if (! $task->exists) {
            $task->fill([
                'title' => $rule->title,
                'description' => $rule->description,
                'type' => $rule->type ?: 'activity',
                'start_time' => $defaultStart,
                'end_time' => $defaultEnd,
                'is_completed' => false,
                'is_cancelled' => false,
                'notify_count' => 0,
            ]);
        }

        $task->fill($attributes);
        $task->notified_at = null;
        $task->start_notified_at = null;
        $task->save();

        return $task;
    }

    public function cancelOccurrence(int $userId, int $ruleId, string $occurrenceDate): Task
    {
        return $this->materializeOccurrence($userId, $ruleId, $occurrenceDate, [
            'is_cancelled' => true,
            'is_completed' => false,
        ]);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolveStartEndForDay(Carbon $day, string $startTime, string $endTime): array
    {
        $startParts = explode(':', $startTime);
        $endParts = explode(':', $endTime);

        $startAt = $day->copy()->setTime(
            (int) ($startParts[0] ?? 0),
            (int) ($startParts[1] ?? 0),
            (int) ($startParts[2] ?? 0)
        );

        $endAt = $day->copy()->setTime(
            (int) ($endParts[0] ?? 0),
            (int) ($endParts[1] ?? 0),
            (int) ($endParts[2] ?? 0)
        );

        if ($endAt->lessThanOrEqualTo($startAt)) {
            $endAt = $startAt->copy()->addHour();
        }

        return [$startAt, $endAt];
    }
}
