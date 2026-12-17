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
        1 => 'ორშაბათი',
        2 => 'სამშაბათი',
        3 => 'ოთხშაბათი',
        4 => 'ხუთშაბათი',
        5 => 'პარასკევი',
        6 => 'შაბათი',
        7 => 'კვირა',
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
        $isCustom = (bool) ($profile?->custom_school_times ?? false) || ! empty($dayTimes['custom']);

        $defaultStart = $this->normalizeTime($profile?->school_start_time, '08:30');
        $defaultEnd = $this->normalizeTime($profile?->school_end_time, '14:30');
        $schoolDays = is_array($profile?->school_days) ? $profile->school_days : [1, 2, 3, 4, 5];

        $blocks = [];
        $period = CarbonPeriod::create($from->copy()->startOfDay(), '1 day', $to->copy()->startOfDay());

        foreach ($period as $day) {
            $isoDay = (int) $day->dayOfWeekIso; // 1 = Mon ... 7 = Sun
            $carbonDow = (int) $day->dayOfWeek; // 0 = Sun ... 6 = Sat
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
                $label = (string) ($tutor->subject ?: $tutor->name ?: 'რეპეტიტორი');
                foreach ($this->extractSlots($tutor, $isoDay, $carbonDow, $dayKey) as [$tStartStr, $tEndStr]) {
                    $tStart = Carbon::parse($day->toDateString() . ' ' . $tStartStr);
                    $tEnd = Carbon::parse($day->toDateString() . ' ' . $tEndStr);
                    if ($tEnd->lte($tStart)) {
                        $tEnd->addDay();
                    }

                    if ($tEnd->gt($from) && $tStart->lt($to)) {
                        $blocks[] = [
                            'kind' => 'tutor',
                            'label' => $label,
                            'start' => $tStart,
                            'end' => $tEnd,
                        ];
                    }
                }
            }

            // წრეები / აქტივობები
            foreach ($activities as $activity) {
                $label = (string) ($activity->name ?: $activity->title ?: 'წრე / ჰობი');
                foreach ($this->extractSlots($activity, $isoDay, $carbonDow, $dayKey) as [$aStartStr, $aEndStr]) {
                    $aStart = Carbon::parse($day->toDateString() . ' ' . $aStartStr);
                    $aEnd = Carbon::parse($day->toDateString() . ' ' . $aEndStr);
                    if ($aEnd->lte($aStart)) {
                        $aEnd->addDay();
                    }

                    if ($aEnd->gt($from) && $aStart->lt($to)) {
                        $blocks[] = [
                            'kind' => 'activity',
                            'label' => $label,
                            'start' => $aStart,
                            'end' => $aEnd,
                        ];
                    }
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
     * იღებს კონკრეტული დღის (start, end) დროის წყვილებს მოდელის `schedule` სლოტებიდან ან `days` ველიდან.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    private function extractSlots(object $model, int $isoDay, int $carbonDow, string $dayKey): array
    {
        $slots = [];

        $rawSchedule = $model->schedule ?? null;
        if (is_string($rawSchedule) && $rawSchedule !== '') {
            $decoded = json_decode($rawSchedule, true);
            if (is_array($decoded)) {
                $rawSchedule = $decoded;
            }
        }

        if (is_array($rawSchedule) && ! empty($rawSchedule)) {
            foreach ($rawSchedule as $slot) {
                if (! is_array($slot)) {
                    continue;
                }
                $slotDay = $slot['day'] ?? $slot['day_of_week'] ?? null;
                if ($slotDay === null || ! $this->matchesDay([$slotDay], $isoDay, $carbonDow, $dayKey)) {
                    continue;
                }
                $s = $this->normalizeTime($slot['start'] ?? $slot['start_time'] ?? $slot['from'] ?? null, '');
                $e = $this->normalizeTime($slot['end'] ?? $slot['end_time'] ?? $slot['to'] ?? null, '');
                if ($s && $e) {
                    $slots[] = [$s, $e];
                }
            }

            if (! empty($slots)) {
                return $slots;
            }
        }

        $days = $model->days ?? $model->schedule_days ?? null;
        if ($this->matchesDay($days, $isoDay, $carbonDow, $dayKey)) {
            $s = $this->normalizeTime($model->start_time ?? null, '');
            $e = $this->normalizeTime($model->end_time ?? null, '');
            if ($s && $e) {
                $slots[] = [$s, $e];
            }
        }

        return $slots;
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

    private function matchesDay(mixed $days, int $isoDay, int $carbonDow, string $dayKey): bool
    {
        if (! is_array($days) || empty($days)) {
            return false;
        }

        return $this->isDayInList($days, $isoDay, $dayKey, $carbonDow);
    }

    /**
     * @param  array<int, mixed>  $list
     */
    private function isDayInList(array $list, int $isoDay, string $dayKey, ?int $carbonDow = null): bool
    {
        $shortMap = [
            1 => ['mon', 'monday', '1'],
            2 => ['tue', 'tuesday', '2'],
            3 => ['wed', 'wednesday', '3'],
            4 => ['thu', 'thursday', '4'],
            5 => ['fri', 'friday', '5'],
            6 => ['sat', 'saturday', '6'],
            7 => ['sun', 'sunday', '7', '0'],
        ];
        $allowed = array_merge([$dayKey, (string) $isoDay, $isoDay], $shortMap[$isoDay] ?? []);
        if ($carbonDow !== null) {
            $allowed[] = $carbonDow;
            $allowed[] = (string) $carbonDow;
        }

        foreach ($list as $item) {
            if (is_bool($item)) {
                continue;
            }
            if (is_int($item) && in_array($item, $allowed, true)) {
                return true;
            }
            $val = strtolower(trim((string) $item));
            if ($val !== '' && in_array($val, array_map(fn ($v) => strtolower((string) $v), $allowed), true)) {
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
        $keys = [
            1 => 'mon',
            2 => 'tue',
            3 => 'wed',
            4 => 'thu',
            5 => 'fri',
            6 => 'sat',
            7 => 'sun',
        ];

        return $keys[$isoDay] ?? 'mon';
    }
}
