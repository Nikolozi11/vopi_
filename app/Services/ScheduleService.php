<?php

namespace App\Services;

use App\Models\ExtracurricularActivity;
use App\Models\StudentProfile;
use App\Models\Task;
use App\Models\Tutor;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class ScheduleService
{
    public const DAYS = [
        1 => 'mon',
        2 => 'tue',
        3 => 'wed',
        4 => 'thu',
        5 => 'fri',
        6 => 'sat',
        7 => 'sun',
    ];

    /**
     * აბრუნებს განრიგის განმეორებად ბლოკებს (სკოლა, რეპეტიტორები, წრეები) მითითებულ პერიოდში.
     *
     * @return array<int, array{kind: string, label: string, start: Carbon, end: Carbon}>
     */
    public function blocks(User $user, Carbon $from, Carbon $to): array
    {
        $profile = StudentProfile::where('user_id', $user->id)->first();
        $tutors = Tutor::where('user_id', $user->id)->get();
        $activities = ExtracurricularActivity::where('user_id', $user->id)->get();

        $dayTimes = is_array($profile?->school_day_times) ? $profile->school_day_times : [];
        $isCustom = ! empty($dayTimes['custom']);

        $defaultStart = $this->normalizeTime($profile?->school_start_time, '09:00');
        $defaultEnd = $this->normalizeTime($profile?->school_end_time, '14:30');
        $schoolDays = is_array($profile?->school_days) ? $profile->school_days : [1, 2, 3, 4, 5];

        $blocks = [];
        $period = CarbonPeriod::create($from->copy()->startOfDay(), '1 day', $to->copy()->startOfDay());

        foreach ($period as $day) {
            $isoDay = (int) $day->dayOfWeekIso; // 1 = Mon ... 7 = Sun
            $dayKey = $this->dayKey($isoDay);

            // სკოლის ბლოკი
            $schoolSlot = $this->resolveSchoolSlot($dayKey, $isoDay, $dayTimes, $isCustom, $schoolDays, $defaultStart, $defaultEnd);
            if ($schoolSlot !== null) {
                [$sStartStr, $sEndStr] = $schoolSlot;
                $sStart = Carbon::parse($day->toDateString() . ' ' . $sStartStr);
                $sEnd = Carbon::parse($day->toDateString() . ' ' . $sEndStr);
                if ($sEnd->lte($sStart)) {
                    $sEnd->addDay();
                }

                if ($sEnd->gt($from) && $sStart->lt($to)) {
                    $blocks[] = [
                        'kind' => 'school',
                        'label' => 'სკოლა',
                        'start' => $sStart,
                        'end' => $sEnd,
                    ];
                }
            }

            // რეპეტიტორები
            foreach ($tutors as $tutor) {
                if (! $this->matchesDay($tutor->days ?? $tutor->schedule_days ?? null, $isoDay, $dayKey)) {
                    continue;
                }

                $tStartStr = $this->normalizeTime($tutor->start_time ?? null, '');
                $tEndStr = $this->normalizeTime($tutor->end_time ?? null, '');
                if (! $tStartStr || ! $tEndStr) {
                    continue;
                }

                $tStart = Carbon::parse($day->toDateString() . ' ' . $tStartStr);
                $tEnd = Carbon::parse($day->toDateString() . ' ' . $tEndStr);
                if ($tEnd->lte($tStart)) {
                    $tEnd->addDay();
                }

                if ($tEnd->gt($from) && $tStart->lt($to)) {
                    $blocks[] = [
                        'kind' => 'tutor',
                        'label' => (string) ($tutor->subject ?: $tutor->name ?: 'რეპეტიტორი'),
                        'start' => $tStart,
                        'end' => $tEnd,
                    ];
                }
            }

            // წრეები / აქტივობები
            foreach ($activities as $activity) {
                if (! $this->matchesDay($activity->days ?? $activity->schedule_days ?? null, $isoDay, $dayKey)) {
                    continue;
                }

                $aStartStr = $this->normalizeTime($activity->start_time ?? null, '');
                $aEndStr = $this->normalizeTime($activity->end_time ?? null, '');
                if (! $aStartStr || ! $aEndStr) {
                    continue;
                }

                $aStart = Carbon::parse($day->toDateString() . ' ' . $aStartStr);
                $aEnd = Carbon::parse($day->toDateString() . ' ' . $aEndStr);
                if ($aEnd->lte($aStart)) {
                    $aEnd->addDay();
                }

                if ($aEnd->gt($from) && $aStart->lt($to)) {
                    $blocks[] = [
                        'kind' => 'activity',
                        'label' => (string) ($activity->name ?: $activity->title ?: 'წრე / ჰობი'),
                        'start' => $aStart,
                        'end' => $aEnd,
                    ];
                }
            }
        }

        usort($blocks, fn ($a, $b) => $a['start'] <=> $b['start']);

        return $blocks;
    }

    /**
     * ამოწმებს გადაფარვას არსებულ დავალებებთან და განრიგის ბლოკებთან.
     *
     * @return array<int, string>
     */
    public function conflicts(
        User $user,
        Carbon $start,
        Carbon $end,
        string $type = 'school_task',
        ?int $ignoreTaskId = null,
        bool $includeScheduleBlocks = true
    ): array {
        $warnings = [];

        $overlappingTasks = Task::where('user_id', $user->id)
            ->when($ignoreTaskId, fn ($q) => $q->where('id', '!=', $ignoreTaskId))
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->get();

        foreach ($overlappingTasks as $task) {
            $warnings[] = "ემთხვევა დავალებას: „{$task->title}“ ({$task->start_time->format('H:i')}–{$task->end_time->format('H:i')}).";
        }

        if ($includeScheduleBlocks) {
            foreach ($this->blocks($user, $start->copy()->startOfDay(), $end->copy()->endOfDay()) as $block) {
                if ($block['start']->lt($end) && $block['end']->gt($start)) {
                    $warnings[] = "ემთხვევა განრიგის ბლოკს: „{$block['label']}“ ({$block['start']->format('H:i')}–{$block['end']->format('H:i')}).";
                }
            }
        }

        return $warnings;
    }

    /**
     * @param  array<string, mixed>  $dayTimes
     * @param  array<int, mixed>  $schoolDays
     * @return array{0: string, 1: string}|null
     */
    private function resolveSchoolSlot(
        string $dayKey,
        int $isoDay,
        array $dayTimes,
        bool $isCustom,
        array $schoolDays,
        string $defaultStart,
        string $defaultEnd
    ): ?array {
        $entry = $dayTimes[$dayKey] ?? $dayTimes[(string) $isoDay] ?? $dayTimes[$isoDay] ?? null;

        if (is_array($entry)) {
            if (array_key_exists('enabled', $entry) && ! $entry['enabled']) {
                return null;
            }
            $s = $this->normalizeTime($entry['start'] ?? $entry['from'] ?? null, '');
            $e = $this->normalizeTime($entry['end'] ?? $entry['to'] ?? null, '');
            if ($s && $e) {
                return [$s, $e];
            }
            if ($isCustom) {
                return null;
            }
        }

        if (! $isCustom && $this->isDayInList($schoolDays, $isoDay, $dayKey)) {
            return [$defaultStart, $defaultEnd];
        }

        return null;
    }

    private function matchesDay(mixed $days, int $isoDay, string $dayKey): bool
    {
        if (! is_array($days) || empty($days)) {
            return false;
        }

        return $this->isDayInList($days, $isoDay, $dayKey);
    }

    /**
     * @param  array<int, mixed>  $list
     */
    private function isDayInList(array $list, int $isoDay, string $dayKey): bool
    {
        $shortMap = [
            1 => ['mon', 'monday', '1'],
            2 => ['tue', 'tuesday', '2'],
            3 => ['wed', 'wednesday', '3'],
            4 => ['thu', 'thursday', '4'],
            5 => ['fri', 'friday', '5'],
            6 => ['sat', 'saturday', '6'],
            7 => ['sun', 'sunday', '7'],
        ];
        $allowed = array_merge([$dayKey, (string) $isoDay, $isoDay], $shortMap[$isoDay] ?? []);

        foreach ($list as $item) {
            if (is_bool($item)) {
                continue;
            }
            if (is_int($item) && $item === $isoDay) {
                return true;
            }
            $val = strtolower(trim((string) $item));
            if ($val !== '' && in_array($val, $allowed, true)) {
                return true;
            }
        }

        return false;
    }

    private function normalizeTime(mixed $value, string $fallback): string
    {
        if (! is_string($value) || trim($value) === '') {
            return $fallback;
        }
        $v = trim($value);
        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $v, $m)) {
            $h = (int) $m[1];
            $min = (int) $m[2];
            if ($h >= 0 && $h <= 23 && $min >= 0 && $min <= 59) {
                return sprintf('%02d:%02d', $h, $min);
            }
        }

        return $fallback;
    }

    private function dayKey(int $isoDay): string
    {
        return self::DAYS[$isoDay] ?? 'mon';
    }
}
