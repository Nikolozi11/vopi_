<?php

namespace App\Livewire\Concerns;

/**
 * Register-ისა და პროფილის გვერდის საერთო ლოგიკა:
 * რეპეტიტორები / წრეები კვირის დღეებითა და საათებით, სკოლის საათები (ერთიანი ან დღეების მიხედვით).
 */
trait ManagesProfileForm
{
    public bool $custom_school_times = false;
    public array $school_day_times = [];
    public bool $has_activity = false;

    public function updatedCustomSchoolTimes(bool $value): void
    {
        $this->initProfileScheduleDefaults();

        if (! $value) {
            $days = collect($this->school_days ?? [])->map(fn ($d) => (int) $d)->sort()->values()->all();
            $firstDay = $days[0] ?? null;

            if ($firstDay !== null && ! empty($this->school_day_times[$firstDay]['start']) && ! empty($this->school_day_times[$firstDay]['end'])) {
                $this->school_start_time = substr((string) $this->school_day_times[$firstDay]['start'], 0, 5);
                $this->school_end_time = substr((string) $this->school_day_times[$firstDay]['end'], 0, 5);
            }
        }
    }

    protected function extractCustomSchoolFlag(mixed $rawDayTimes): bool
    {
        if (is_string($rawDayTimes)) {
            $rawDayTimes = json_decode($rawDayTimes, true) ?: [];
        }
        if (! is_array($rawDayTimes)) {
            return false;
        }
        if (! empty($rawDayTimes['custom'])) {
            return true;
        }

        $baseStart = substr((string) ($this->school_start_time ?? '08:30'), 0, 5);
        $baseEnd = substr((string) ($this->school_end_time ?? '14:30'), 0, 5);
        $days = collect($this->school_days ?? [])->map(fn ($d) => (int) $d)->values()->all();
        $targetDays = ! empty($days) ? $days : array_map('intval', array_keys($rawDayTimes));

        $pairs = [];
        foreach ($targetDays as $d) {
            $row = $rawDayTimes[$d] ?? $rawDayTimes[(string) $d] ?? null;
            if (! is_array($row)) {
                continue;
            }
            $s = ! empty($row['start']) ? substr((string) $row['start'], 0, 5) : $baseStart;
            $e = ! empty($row['end']) ? substr((string) $row['end'], 0, 5) : $baseEnd;
            $pairs[] = $s . '-' . $e;
        }

        if (empty($pairs)) {
            return false;
        }

        return count(array_unique($pairs)) > 1 || $pairs[0] !== ($baseStart . '-' . $baseEnd);
    }

    protected function initProfileScheduleDefaults(): void
    {
        $start = substr((string) ($this->school_start_time ?? '08:30'), 0, 5);
        $end = substr((string) ($this->school_end_time ?? '14:30'), 0, 5);

        $existing = $this->school_day_times;
        if (is_string($existing)) {
            $existing = json_decode($existing, true) ?: [];
        }
        if (! is_array($existing)) {
            $existing = [];
        }

        $normalized = [];

        foreach ([1, 2, 3, 4, 5, 6, 7] as $d) {
            $row = $existing[$d] ?? $existing[(string) $d] ?? [];
            $normalized[$d] = [
                'start' => ! empty($row['start']) ? substr((string) $row['start'], 0, 5) : $start,
                'end' => ! empty($row['end']) ? substr((string) $row['end'], 0, 5) : $end,
            ];
        }

        $this->school_day_times = $normalized;
    }

    protected function blankSlot(): array
    {
        return ['day' => 1, 'start' => '16:00', 'end' => '17:00'];
    }

    protected function blankTutor(): array
    {
        return ['subject' => '', 'schedule' => [$this->blankSlot()]];
    }

    protected function blankActivity(): array
    {
        return ['name' => '', 'schedule' => [$this->blankSlot()]];
    }

    public function addTutorInput(): void
    {
        $this->tutors[] = $this->blankTutor();
    }

    public function removeTutorInput(int $index): void
    {
        unset($this->tutors[$index]);
        $this->tutors = array_values($this->tutors);
    }

    public function addActivityInput(): void
    {
        $this->activities[] = $this->blankActivity();
    }

    public function removeActivityInput(int $index): void
    {
        unset($this->activities[$index]);
        $this->activities = array_values($this->activities);
    }

    public function addSlot(string $group, int $i): void
    {
        if (! in_array($group, ['tutors', 'activities'], true)) {
            return;
        }
        $items = $this->{$group};
        $items[$i]['schedule'][] = $this->blankSlot();
        $this->{$group} = $items;
    }

    public function removeSlot(string $group, int $i, int $j): void
    {
        if (! in_array($group, ['tutors', 'activities'], true)) {
            return;
        }
        $items = $this->{$group};
        unset($items[$i]['schedule'][$j]);
        $items[$i]['schedule'] = array_values($items[$i]['schedule']);
        $this->{$group} = $items;
    }

    protected function profileRules(): array
    {
        $slot = fn (string $p) => [
            "$p.*.schedule.*.day" => ['integer', 'between:1,7'],
            "$p.*.schedule.*.start" => ['required', 'date_format:H:i'],
            "$p.*.schedule.*.end" => ['required', 'date_format:H:i', "after:$p.*.schedule.*.start"],
        ];

        $rules = [
            'avg_study_hours_per_day' => ['required', 'integer', 'min:1', 'max:12'],
            'avg_minutes_per_subject' => ['required', 'integer', 'min:15', 'max:180'],
            'custom_school_times' => ['boolean'],
            'school_start_time' => ['required', 'date_format:H:i'],
            'school_end_time' => ['required', 'date_format:H:i', 'after:school_start_time'],
            'school_days' => ['array'],
            'school_days.*' => ['integer', 'between:1,7'],
            'has_tutor' => ['boolean'],
            'has_activity' => ['boolean'],
            'tutors.*.subject' => ['nullable', 'string', 'max:100'],
            'activities.*.name' => ['nullable', 'string', 'max:100'],
        ] + $slot('tutors') + $slot('activities');

        if ($this->custom_school_times) {
            foreach ($this->school_days ?? [] as $d) {
                $day = (int) $d;
                $rules["school_day_times.$day.start"] = ['required', 'date_format:H:i'];
                $rules["school_day_times.$day.end"] = ['required', 'date_format:H:i', "after:school_day_times.$day.start"];
            }
        }

        return $rules;
    }

    protected function profileMessages(): array
    {
        return [
            'school_end_time.after' => 'სკოლის დასრულება დაწყების შემდეგ უნდა იყოს.',
            'school_day_times.*.end.after' => 'დასრულება დაწყების შემდეგ უნდა იყოს.',
            'tutors.*.schedule.*.end.after' => 'დასრულება დაწყების შემდეგ უნდა იყოს.',
            'activities.*.schedule.*.end.after' => 'დასრულება დაწყების შემდეგ უნდა იყოს.',
            '*.date_format' => 'არასწორი დროის ფორმატი.',
        ];
    }

    protected function validateProfile(): void
    {
        $this->validate($this->profileRules(), $this->profileMessages());
    }

    protected function cleanSlots(array $slots): array
    {
        $out = [];
        foreach ($slots as $s) {
            if (empty($s['start']) || empty($s['end'])) {
                continue;
            }
            $out[] = [
                'day' => (int) ($s['day'] ?? 1),
                'start' => substr((string) $s['start'], 0, 5),
                'end' => substr((string) $s['end'], 0, 5),
            ];
        }

        return $out;
    }

    /** @return array<int|string, mixed> */
    protected function normalizedSchoolDayTimes(): array
    {
        $days = array_values(array_unique(array_map('intval', $this->school_days ?? [])));
        $result = [];

        foreach ($days as $day) {
            if ($this->custom_school_times && ! empty($this->school_day_times[$day]['start']) && ! empty($this->school_day_times[$day]['end'])) {
                $result[$day] = [
                    'start' => substr((string) $this->school_day_times[$day]['start'], 0, 5),
                    'end' => substr((string) $this->school_day_times[$day]['end'], 0, 5),
                ];
            } else {
                $result[$day] = [
                    'start' => substr((string) $this->school_start_time, 0, 5),
                    'end' => substr((string) $this->school_end_time, 0, 5),
                ];
            }
        }

        if ($this->custom_school_times) {
            $result['custom'] = true;
        }

        return $result;
    }

    /** @return array<int, array> ბაზაში ჩასაწერი რეპეტიტორები */
    protected function tutorRows(): array
    {
        if (! $this->has_tutor) {
            return [];
        }

        $rows = [];
        foreach ($this->tutors as $t) {
            $subject = trim((string) ($t['subject'] ?? ''));
            if ($subject === '') {
                continue;
            }
            $slots = $this->cleanSlots($t['schedule'] ?? []);
            $hours = $slots
                ? round(array_sum(array_map(fn ($s) => (strtotime($s['end']) - strtotime($s['start'])) / 3600, $slots)) / count($slots) * 2) / 2
                : 1.0;
            $rows[] = [
                'subject' => $subject,
                'schedule' => $slots,
                'sessions_per_week' => max(1, count($slots)),
                'hours_per_session' => min(9.9, max(0.5, $hours)),
            ];
        }

        return $rows;
    }

    /** @return array<int, array> */
    protected function activityRows(): array
    {
        if (! $this->has_activity) {
            return [];
        }

        $rows = [];
        foreach ($this->activities as $a) {
            $name = trim((string) ($a['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $slots = $this->cleanSlots($a['schedule'] ?? []);
            $rows[] = [
                'name' => $name,
                'schedule' => $slots,
                'days_per_week' => max(1, count(array_unique(array_column($slots, 'day')))),
            ];
        }

        return $rows;
    }
}
