<?php

namespace App\Livewire\Dashboard;

use App\Models\Task;
use App\Models\User;
use App\Services\AiPlanner;
use App\Services\RecurringScheduleService;
use App\Services\ScheduleService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithFileUploads;
use ReflectionMethod;

class StudentDashboard extends Component
{
    use WithFileUploads;

    public string $view = 'month';
    public string $anchorDate = '';
    public string $addDate = '';
    public string $defaultTime = '16:00';

    public bool $sheetOpen = false;
    public ?int $editingId = null;
    public string $title = '';
    public string $description = '';
    public string $type = 'school_task';
    public string $date = '';
    public string $start = '16:00';
    public string $end = '17:00';
    public array $conflictWarnings = [];
    public bool $ignoreConflicts = false;

    public bool $isChatOpen = false;
    public array $chatHistory = [];
    public string $aiMessage = '';
    public $photo = null;
    public ?string $photoThumb = null;

    public bool $pushEnabled = false;

    public function mount(): void
    {
        $today = now()->toDateString();
        $this->anchorDate = $today;
        $this->addDate = $today;
        $this->date = $today;
    }

    public function setView(string $view): void
    {
        if (in_array($view, ['month', 'week', 'day'], true)) {
            $this->view = $view;
        }
    }

    public function step(int $direction): void
    {
        $cur = Carbon::parse($this->anchorDate ?: now()->toDateString());

        $this->anchorDate = match ($this->view) {
            'month' => $cur->copy()->addMonthsNoOverflow($direction)->toDateString(),
            'day' => $cur->copy()->addDays($direction)->toDateString(),
            default => $cur->copy()->addWeeks($direction)->toDateString(),
        };
    }

    public function goToday(): void
    {
        $today = now()->toDateString();
        $this->anchorDate = $today;
        $this->addDate = $today;
    }

    public function openDay(string $dateKey): void
    {
        $this->anchorDate = Carbon::parse($dateKey)->toDateString();
        $this->addDate = $this->anchorDate;
        $this->view = 'day';
    }

    public function openNew(string $dateKey, string $time = '16:00'): void
    {
        $day = Carbon::parse($dateKey)->toDateString();
        $startMinutes = $this->timeToMinutes($time);
        $endMinutes = min($startMinutes + 60, 23 * 60 + 55);

        $this->resetValidation();
        $this->editingId = null;
        $this->title = '';
        $this->description = '';
        $this->type = 'school_task';
        $this->date = $day;
        $this->start = $this->minutesToTime($startMinutes);
        $this->end = $this->minutesToTime($endMinutes);
        $this->conflictWarnings = [];
        $this->ignoreConflicts = false;
        $this->sheetOpen = true;
    }

    public function editTask(int $taskId): void
    {
        $task = Task::query()
            ->where('user_id', Auth::id())
            ->findOrFail($taskId);

        $this->resetValidation();
        $this->editingId = $task->id;
        $this->title = (string) $task->title;
        $this->description = (string) ($task->description ?? '');
        $this->type = (string) ($task->type ?: 'school_task');
        $this->date = Carbon::parse($task->start_time)->toDateString();
        $this->start = Carbon::parse($task->start_time)->format('H:i');
        $this->end = Carbon::parse($task->end_time)->format('H:i');
        $this->conflictWarnings = [];
        $this->ignoreConflicts = false;
        $this->sheetOpen = true;
    }

    public function materializeVirtual(int $ruleId, string $occurrenceDate): void
    {
        $task = app(RecurringScheduleService::class)->materializeOccurrence(
            (int) Auth::id(),
            $ruleId,
            $occurrenceDate
        );

        $this->editTask($task->id);
    }

    public function confirmConflict(): void
    {
        $this->ignoreConflicts = true;
        $this->saveTask();
    }

    public function saveTask(): void
    {
        $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'type' => ['required', 'in:school_task,task,tutor,activity,break'],
            'date' => ['required', 'date'],
            'start' => ['required', 'date_format:H:i'],
            'end' => ['required', 'date_format:H:i'],
        ]);

        $startAt = Carbon::parse($this->date . ' ' . $this->start . ':00');
        $endAt = Carbon::parse($this->date . ' ' . $this->end . ':00');

        if ($endAt->lessThanOrEqualTo($startAt)) {
            $this->addError('end', 'დასრულების დრო დაწყების დროზე გვიან უნდა იყოს.');
            return;
        }

        if (! $this->ignoreConflicts) {
            $warnings = $this->detectConflicts((int) Auth::id(), $startAt, $endAt, $this->editingId);
            if (! empty($warnings)) {
                $this->conflictWarnings = $warnings;
                return;
            }
        }

        $payload = [
            'user_id' => Auth::id(),
            'title' => $this->title,
            'description' => $this->description !== '' ? $this->description : null,
            'type' => $this->type,
            'occurrence_date' => $startAt->toDateString(),
            'start_time' => $startAt,
            'end_time' => $endAt,
            'is_cancelled' => false,
            'notified_at' => null,
            'start_notified_at' => null,
            'notify_count' => 0,
        ];

        if ($this->editingId) {
            $task = Task::query()
                ->where('user_id', Auth::id())
                ->findOrFail($this->editingId);

            $task->update($payload);
        } else {
            Task::query()->create(array_merge($payload, [
                'is_completed' => false,
            ]));
        }

        $this->closeSheet();
    }

    public function deleteTask(int $taskId): void
    {
        $task = Task::query()
            ->where('user_id', Auth::id())
            ->findOrFail($taskId);

        if ($task->recurring_schedule_id && $task->occurrence_date) {
            $task->update([
                'is_cancelled' => true,
                'is_completed' => false,
            ]);
        } else {
            $task->delete();
        }

        if ($this->editingId === $taskId) {
            $this->closeSheet();
        }
    }

    public function closeSheet(): void
    {
        $this->sheetOpen = false;
        $this->editingId = null;
        $this->conflictWarnings = [];
        $this->ignoreConflicts = false;
    }

    public function resolveAlarm(int|string $alarmId, bool $completed): void
    {
        if (is_string($alarmId) && str_starts_with($alarmId, 'v:')) {
            $parts = explode(':', $alarmId);
            if (count($parts) === 3) {
                app(RecurringScheduleService::class)->materializeOccurrence(
                    (int) Auth::id(),
                    (int) $parts[1],
                    $parts[2],
                    [
                        'is_completed' => $completed,
                        'is_cancelled' => false,
                        'notify_count' => 99,
                    ]
                );
            }

            return;
        }

        $task = Task::query()
            ->where('user_id', Auth::id())
            ->find((int) $alarmId);

        if ($task) {
            $task->update([
                'is_completed' => $completed,
                'notify_count' => 99,
            ]);
        }
    }

    public function toggleChat(): void
    {
        $this->isChatOpen = ! $this->isChatOpen;
    }

    public function removePhoto(): void
    {
        $this->photo = null;
        $this->photoThumb = null;
    }

    public function sendMessageToAi(AiPlanner $planner): void
    {
        $userText = trim($this->aiMessage);
        if ($userText === '' && ! $this->photo) {
            return;
        }

        $imageDataUri = null;
        if ($this->photo) {
            $mime = $this->photo->getMimeType() ?: 'image/jpeg';
            $data = base64_encode(file_get_contents($this->photo->getRealPath()));
            $imageDataUri = "data:{$mime};base64,{$data}";
        }

        $this->chatHistory[] = [
            'sender' => 'user',
            'text' => $userText !== '' ? $userText : 'ფოტო გაიგზავნა',
            'image' => $this->photoThumb,
        ];

        $this->aiMessage = '';
        $this->photo = null;
        $this->photoThumb = null;

        try {
            /** @var User $user */
            $user = Auth::user();
            $reply = $planner->chat($user, $this->chatHistory, $imageDataUri);
        } catch (\Throwable $e) {
            logger()->error('AI Chat Error: ' . $e->getMessage());
            $reply = 'სამწუხაროდ, AI-სთან დაკავშირება ვერ მოხერხდა. სცადე მოგვიანებით.';
        }

        $this->chatHistory[] = [
            'sender' => 'ai',
            'text' => $reply,
        ];
    }

    public function savePushSubscription(array $subscription): void
    {
    }

    public function deletePushSubscription(?string $endpoint): void
    {
    }

    public function sendTestPush(): void
    {
        $this->dispatch('push-test-result', message: 'სატესტო შეტყობინება გაიგზავნა.');
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function computeRange(Carbon $cur): array
    {
        return match ($this->view) {
            'month' => [
                $cur->copy()->startOfMonth()->startOfWeek(Carbon::MONDAY),
                $cur->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY),
            ],
            'day' => [
                $cur->copy()->startOfDay(),
                $cur->copy()->endOfDay(),
            ],
            default => [
                $cur->copy()->startOfWeek(Carbon::MONDAY),
                $cur->copy()->endOfWeek(Carbon::SUNDAY),
            ],
        };
    }

    protected function detectConflicts(int $userId, Carbon $startAt, Carbon $endAt, ?int $ignoreTaskId = null): array
    {
        $warnings = [];

        $overlappingTasks = Task::query()
            ->where('user_id', $userId)
            ->where('is_cancelled', false)
            ->when($ignoreTaskId, fn ($q) => $q->where('id', '!=', $ignoreTaskId))
            ->where('start_time', '<', $endAt)
            ->where('end_time', '>', $startAt)
            ->get();

        foreach ($overlappingTasks as $task) {
            $warnings[] = $task->title . ' (' . Carbon::parse($task->start_time)->format('H:i') . '–' . Carbon::parse($task->end_time)->format('H:i') . ')';
        }

        /** @var User|null $user */
        $user = Auth::user();
        if ($user) {
            $profile = $user->profile ?? (object) [
                'avg_study_hours_per_day' => 2,
                'avg_minutes_per_subject' => 45,
                'school_start_time' => '08:30',
                'school_end_time' => '14:30',
            ];

            $blocksByDay = $this->serviceBlocksByDay(
                $user,
                $startAt->copy()->startOfDay(),
                $endAt->copy()->endOfDay(),
                $profile
            );

            $cursor = $startAt->copy()->startOfDay();
            $lastDay = $endAt->copy()->endOfDay();

            while ($cursor->lte($lastDay)) {
                $dayKey = $cursor->toDateString();
                $dayStartMin = $dayKey === $startAt->toDateString()
                    ? ($startAt->hour * 60 + $startAt->minute)
                    : 0;
                $dayEndMin = $dayKey === $endAt->toDateString()
                    ? ($endAt->hour * 60 + $endAt->minute)
                    : 24 * 60;

                if ($dayKey !== $endAt->toDateString() && $dayEndMin === 0) {
                    $dayEndMin = 24 * 60;
                }

                foreach ($blocksByDay->get($dayKey, []) as $blk) {
                    $bsm = (int) ($blk['sm'] ?? 0);
                    $bem = (int) ($blk['em'] ?? 0);
                    if ($bsm < $dayEndMin && $bem > $dayStartMin) {
                        $label = (string) ($blk['label'] ?? 'სკოლა');
                        $fromStr = sprintf('%02d:%02d', intdiv($bsm, 60), $bsm % 60);
                        $toStr = $bem >= 1440 ? '24:00' : sprintf('%02d:%02d', intdiv($bem, 60), $bem % 60);
                        $warnings[] = "{$label} ({$fromStr}–{$toStr})";
                    }
                }

                $cursor->addDay();
            }
        }

        return array_values(array_unique($warnings));
    }

    /**
     * @return Collection<string, array<int, array<string, mixed>>>
     */
    protected function serviceBlocksByDay(User $user, Carbon $from, Carbon $to, $profile): Collection
    {
        $byDay = collect();

        if (class_exists(ScheduleService::class) && method_exists(ScheduleService::class, 'blocks')) {
            $method = new ReflectionMethod(ScheduleService::class, 'blocks');
            $service = app(ScheduleService::class);
            $rawBlocks = $method->isStatic()
                ? ScheduleService::blocks($user, $from->copy()->startOfDay(), $to->copy()->endOfDay())
                : $service->blocks($user, $from->copy()->startOfDay(), $to->copy()->endOfDay());

            if (is_iterable($rawBlocks)) {
                foreach ($rawBlocks as $blk) {
                    $start = isset($blk['start']) ? Carbon::parse($blk['start']) : null;
                    $end = isset($blk['end']) ? Carbon::parse($blk['end']) : null;
                    if (! $start || ! $end || $end->lessThanOrEqualTo($start)) {
                        continue;
                    }

                    $dayKey = $start->toDateString();
                    $sm = $start->hour * 60 + $start->minute;
                    $em = $end->hour * 60 + $end->minute;
                    if ($end->toDateString() !== $dayKey && $em === 0) {
                        $em = 24 * 60;
                    }

                    $existing = $byDay->get($dayKey, []);
                    $existing[] = [
                        'kind' => (string) ($blk['kind'] ?? 'school'),
                        'label' => (string) ($blk['label'] ?? 'სკოლა'),
                        'sm' => $sm,
                        'em' => $em,
                    ];
                    $byDay->put($dayKey, $existing);
                }

                return $byDay;
            }
        }

        $cursor = $from->copy()->startOfDay();
        $endDay = $to->copy()->startOfDay();
        while ($cursor->lte($endDay)) {
            if ($cursor->isWeekday()) {
                $sm = $this->timeToMinutes((string) ($profile->school_start_time ?? '08:30'));
                $em = $this->timeToMinutes((string) ($profile->school_end_time ?? '14:30'));
                if ($em > $sm) {
                    $byDay->put($cursor->toDateString(), [[
                        'kind' => 'school',
                        'label' => 'სკოლა',
                        'sm' => $sm,
                        'em' => $em,
                    ]]);
                }
            }
            $cursor->addDay();
        }

        return $byDay;
    }

    /**
     * @param  Collection<int, mixed>  \$dayTasks
     * @param  Collection<int, array<string, mixed>>  \$dayVirtuals
     * @param  array<int, array<string, mixed>>  \$dayBlocks
     * @return Collection<int, array<string, mixed>>
     */
    protected function combinedMonthEntries(string $dayKey, Collection $dayTasks, Collection $dayVirtuals, array $dayBlocks): Collection
    {
        $entries = collect();

        foreach ($dayTasks as $t) {
            $startAt = Carbon::parse($t->start_time);
            $entries->push([
                'key' => 'task-' . $t->id,
                'kind' => (string) ($t->type ?: 'task'),
                'title' => (string) $t->title,
                'time' => $startAt->format('H:i'),
                'sortMinutes' => $startAt->hour * 60 + $startAt->minute,
                'done' => (bool) $t->is_completed,
                'virtual' => false,
                'task_id' => $t->id,
                'rule_id' => null,
                'occurrence_date' => null,
            ]);
        }

        foreach ($dayVirtuals as $vs) {
            $sm = $this->timeToMinutes((string) ($vs['start_time'] ?? '00:00'));
            $entries->push([
                'key' => 'virt-' . ($vs['virtual_key'] ?? ($vs['rule_id'] . ':' . $dayKey)),
                'kind' => (string) ($vs['type'] ?: 'activity'),
                'title' => (string) ($vs['title'] ?? ''),
                'time' => substr((string) ($vs['start_time'] ?? '00:00'), 0, 5),
                'sortMinutes' => $sm,
                'done' => false,
                'virtual' => true,
                'task_id' => null,
                'rule_id' => (int) ($vs['rule_id'] ?? 0),
                'occurrence_date' => (string) ($vs['occurrence_date'] ?? $dayKey),
            ]);
        }

        foreach ($dayBlocks as $idx => $blk) {
            $kind = (string) ($blk['kind'] ?? 'school');
            if ($kind === 'school') {
                continue;
            }
            $sm = (int) ($blk['sm'] ?? 0);
            $timeStr = sprintf('%02d:%02d', intdiv($sm, 60), $sm % 60);
            $entries->push([
                'key' => 'blk-' . $dayKey . '-' . $idx,
                'kind' => $kind,
                'title' => (string) ($blk['label'] ?? $kind),
                'time' => $timeStr,
                'sortMinutes' => $sm,
                'done' => false,
                'virtual' => true,
                'task_id' => null,
                'rule_id' => null,
                'occurrence_date' => $dayKey,
            ]);
        }

        return $entries->sortBy('sortMinutes')->values();
    }

    protected function buildMonthGrid(
        Carbon $cur,
        Carbon $from,
        Carbon $to,
        Collection $tasksByDay,
        Collection $virtualByDay,
        Collection $blocksByDay,
        int $limitMinutes
    ): array {
        $weeks = [];
        $cursor = $from->copy()->startOfDay();
        $todayKey = now()->toDateString();

        while ($cursor->lte($to)) {
            $row = [];
            for ($i = 0; $i < 7; $i++) {
                $key = $cursor->toDateString();
                $dayTasks = $tasksByDay->get($key, collect());
                $dayVirtuals = $virtualByDay->get($key, collect());
                $dayBlocks = $blocksByDay->get($key, []);
                $entries = $this->combinedMonthEntries($key, $dayTasks, $dayVirtuals, $dayBlocks);

                $taskMinutes = $dayTasks->sum(function ($t) {
                    $s = Carbon::parse($t->start_time);
                    $e = Carbon::parse($t->end_time);

                    return max(0, $s->diffInMinutes($e, false));
                });

                $virtualMinutes = $dayVirtuals->sum(function ($vs) {
                    $s = $this->timeToMinutes((string) $vs['start_time']);
                    $e = $this->timeToMinutes((string) $vs['end_time']);

                    return max(0, $e - $s);
                });

                $totalMinutes = $taskMinutes + $virtualMinutes;
                $loadPct = $limitMinutes > 0 ? min(100, (int) round($totalMinutes / $limitMinutes * 100)) : 0;

                $row[] = [
                    'key' => $key,
                    'num' => $cursor->day,
                    'inMonth' => $cursor->month === $cur->month && $cursor->year === $cur->year,
                    'today' => $key === $todayKey,
                    'count' => $entries->count(),
                    'tasks' => $dayTasks,
                    'virtuals' => $dayVirtuals->values()->all(),
                    'entries' => $entries->all(),
                    'load' => $loadPct,
                    'over' => $totalMinutes > $limitMinutes,
                ];

                $cursor->addDay();
            }
            $weeks[] = $row;
        }

        return $weeks;
    }

    protected function buildWeekRows(Carbon $from, Collection $tasksByDay, Collection $virtualByDay, Collection $blocksByDay): array
    {
        $rows = [];
        $todayKey = now()->toDateString();
        $scaleStart = 6 * 60;
        $scaleSpan = 18 * 60;

        for ($d = 0; $d < 7; $d++) {
            $dayDate = $from->copy()->addDays($d);
            $key = $dayDate->toDateString();
            $dayTasks = $tasksByDay->get($key, collect());
            $dayVirtuals = $virtualByDay->get($key, collect());
            $dayBlocks = $blocksByDay->get($key, []);
            $segs = [];

            foreach ($dayBlocks as $blk) {
                $sm = (int) ($blk['sm'] ?? 0);
                $em = (int) ($blk['em'] ?? 0);
                $clampedStart = max($scaleStart, $sm);
                $clampedEnd = min($scaleStart + $scaleSpan, $em);
                if ($clampedEnd > $clampedStart) {
                    $segs[] = [
                        'kind' => $blk['kind'] ?? 'school',
                        'label' => $blk['label'] ?? 'სკოლა',
                        'left' => (($clampedStart - $scaleStart) / $scaleSpan) * 100,
                        'width' => (($clampedEnd - $clampedStart) / $scaleSpan) * 100,
                        'virtual' => false,
                        'done' => false,
                    ];
                }
            }

            foreach ($dayTasks as $t) {
                $s = Carbon::parse($t->start_time);
                $e = Carbon::parse($t->end_time);
                $sm = $s->hour * 60 + $s->minute;
                $em = max($sm + 15, $e->hour * 60 + $e->minute);
                $clampedStart = max($scaleStart, $sm);
                $clampedEnd = min($scaleStart + $scaleSpan, $em);
                if ($clampedEnd > $clampedStart) {
                    $segs[] = [
                        'kind' => $t->type ?: 'task',
                        'label' => $t->title,
                        'left' => (($clampedStart - $scaleStart) / $scaleSpan) * 100,
                        'width' => (($clampedEnd - $clampedStart) / $scaleSpan) * 100,
                        'virtual' => false,
                        'done' => (bool) $t->is_completed,
                    ];
                }
            }

            foreach ($dayVirtuals as $vs) {
                $sm = $this->timeToMinutes((string) $vs['start_time']);
                $em = max($sm + 15, $this->timeToMinutes((string) $vs['end_time']));
                $clampedStart = max($scaleStart, $sm);
                $clampedEnd = min($scaleStart + $scaleSpan, $em);
                if ($clampedEnd > $clampedStart) {
                    $segs[] = [
                        'kind' => $vs['type'] ?: 'activity',
                        'label' => $vs['title'],
                        'left' => (($clampedStart - $scaleStart) / $scaleSpan) * 100,
                        'width' => (($clampedEnd - $clampedStart) / $scaleSpan) * 100,
                        'virtual' => true,
                        'done' => false,
                    ];
                }
            }

            $rows[] = [
                'key' => $key,
                'date' => $dayDate,
                'today' => $key === $todayKey,
                'segs' => $segs,
                'count' => $dayTasks->count() + $dayVirtuals->count(),
                'done' => $dayTasks->where('is_completed', true)->count(),
            ];
        }

        return $rows;
    }

    protected function buildDayData(Carbon $cur, Collection $dayTasks, Collection $dayVirtuals, array $dayBlocks): array
    {
        $hStart = 6;
        $hEnd = 24;
        $key = $cur->toDateString();
        $bands = [];
        $scheduleEvents = [];

        foreach ($dayBlocks as $blk) {
            $kind = (string) ($blk['kind'] ?? 'school');
            $sm = (int) ($blk['sm'] ?? 0);
            $em = (int) ($blk['em'] ?? 0);

            if ($kind === 'school') {
                $bands[] = [
                    'kind' => $kind,
                    'label' => (string) ($blk['label'] ?? 'სკოლა'),
                    'sm' => $sm,
                    'em' => $em,
                ];
            } else {
                $clampedEm = max($sm + 15, $em);
                $scheduleEvents[] = [
                    'rule_id' => null,
                    'occurrence_date' => $key,
                    'title' => (string) ($blk['label'] ?? ($kind === 'tutor' ? 'რეპეტიტორი' : 'წრე / ჰობი')),
                    'description' => null,
                    'type' => $kind,
                    'start_time' => $this->minutesToTime($sm),
                    'end_time' => $this->minutesToTime(min(1440, $em)),
                    'sm' => $sm,
                    'em' => $clampedEm,
                    'lane' => 0,
                    'lanes' => 1,
                ];
            }
        }

        $events = [];
        foreach ($dayTasks as $t) {
            $s = Carbon::parse($t->start_time);
            $e = Carbon::parse($t->end_time);
            $sm = $s->hour * 60 + $s->minute;
            $em = max($sm + 15, $e->hour * 60 + $e->minute);
            $events[] = [
                'task' => $t,
                'sm' => $sm,
                'em' => $em,
                'lane' => 0,
                'lanes' => 1,
            ];
        }

        $virtualEvents = [];
        foreach ($dayVirtuals as $vs) {
            $sm = $this->timeToMinutes((string) $vs['start_time']);
            $em = max($sm + 15, $this->timeToMinutes((string) $vs['end_time']));
            $virtualEvents[] = [
                'rule_id' => $vs['rule_id'],
                'occurrence_date' => $vs['occurrence_date'],
                'title' => $vs['title'],
                'description' => $vs['description'] ?? null,
                'type' => $vs['type'] ?: 'activity',
                'start_time' => $vs['start_time'],
                'end_time' => $vs['end_time'],
                'sm' => $sm,
                'em' => $em,
                'lane' => 0,
                'lanes' => 1,
            ];
        }

        $allDayEvents = array_merge($scheduleEvents, $virtualEvents);
        $this->layoutIntervals($allDayEvents);

        $nowTop = null;
        if ($cur->isToday()) {
            $nowMinutes = now()->hour * 60 + now()->minute;
            if ($nowMinutes >= $hStart * 60 && $nowMinutes <= $hEnd * 60) {
                $nowTop = ($nowMinutes - $hStart * 60) / 60;
            }
        }

        return [
            'key' => $key,
            'hStart' => $hStart,
            'hEnd' => $hEnd,
            'bands' => $bands,
            'events' => $events,
            'virtualEvents' => $allDayEvents,
            'nowTop' => $nowTop,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  \$items
     */
    protected function layoutIntervals(array &$items): void
    {
        if (count($items) <= 1) {
            return;
        }

        usort($items, fn ($a, $b) => ($a['sm'] <=> $b['sm']) ?: ($a['em'] <=> $b['em']));

        $laneEnds = [];
        foreach ($items as &$item) {
            $placed = false;
            foreach ($laneEnds as $idx => $endMin) {
                if ($item['sm'] >= $endMin) {
                    $item['lane'] = $idx;
                    $laneEnds[$idx] = $item['em'];
                    $placed = true;
                    break;
                }
            }
            if (! $placed) {
                $item['lane'] = count($laneEnds);
                $laneEnds[] = $item['em'];
            }
        }
        unset($item);

        foreach ($items as &$item) {
            $maxLane = $item['lane'];
            foreach ($items as $other) {
                if ($other['sm'] < $item['em'] && $other['em'] > $item['sm']) {
                    $maxLane = max($maxLane, $other['lane']);
                }
            }
            $item['lanes'] = $maxLane + 1;
        }
        unset($item);
    }

    protected function timeToMinutes(string $time): int
    {
        $parts = explode(':', $time);

        return ((int) ($parts[0] ?? 0)) * 60 + ((int) ($parts[1] ?? 0));
    }

    protected function minutesToTime(int $minutes): string
    {
        $clamped = max(0, min(1439, $minutes));

        return sprintf('%02d:%02d', intdiv($clamped, 60), $clamped % 60);
    }

    public function render()
    {
        /** @var User $user */
        $user = Auth::user();
        $userId = (int) $user->id;
        $profile = $user->profile ?? (object) [
            'avg_study_hours_per_day' => 2,
            'avg_minutes_per_subject' => 45,
            'school_start_time' => '08:30',
            'school_end_time' => '14:30',
        ];

        $cur = Carbon::parse($this->anchorDate ?: now()->toDateString());
        [$from, $to] = $this->computeRange($cur);

        $rangeTasks = Task::query()
            ->where('user_id', $userId)
            ->where('is_cancelled', false)
            ->whereBetween('start_time', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->orderBy('start_time')
            ->get();

        $allRangeTasksForDedup = Task::query()
            ->where('user_id', $userId)
            ->whereNotNull('recurring_schedule_id')
            ->where(function ($q) use ($from, $to) {
                $q->whereBetween('occurrence_date', [$from->toDateString(), $to->toDateString()])
                    ->orWhereBetween('start_time', [$from->copy()->startOfDay(), $to->copy()->endOfDay()]);
            })
            ->get();

        $tasksByDay = $rangeTasks->groupBy(fn (Task $t) => Carbon::parse($t->start_time)->toDateString());

        $virtualSlots = app(RecurringScheduleService::class)
            ->virtualSlotsForRange($userId, $from, $to, $allRangeTasksForDedup);

        $virtualByDay = $virtualSlots->groupBy('occurrence_date');
        $blocksByDay = $this->serviceBlocksByDay($user, $from, $to, $profile);

        $todayKey = now()->toDateString();
        $todayTasks = Task::query()
            ->where('user_id', $userId)
            ->where('is_cancelled', false)
            ->whereBetween('start_time', [now()->copy()->startOfDay(), now()->copy()->endOfDay()])
            ->orderBy('start_time')
            ->get();

        $todayVirtuals = $virtualByDay->get($todayKey, collect());
        $todayDone = $todayTasks->where('is_completed', true)->count();
        $todayTotal = $todayTasks->count() + $todayVirtuals->count();

        $upcomingTasks = Task::query()
            ->where('user_id', $userId)
            ->where('is_cancelled', false)
            ->where('is_completed', false)
            ->where('end_time', '>', now())
            ->orderBy('start_time')
            ->get()
            ->map(function (Task $t) {
                $kindMap = [
                    'school_task' => 'task',
                    'task' => 'task',
                    'tutor' => 'tutor',
                    'activity' => 'activity',
                    'break' => 'break',
                ];
                $s = Carbon::parse($t->start_time);
                $e = Carbon::parse($t->end_time);

                return [
                    'id' => $t->id,
                    'title' => $t->title,
                    'kind' => $kindMap[$t->type] ?? 'task',
                    'timeLabel' => $s->format('H:i') . '–' . $e->format('H:i'),
                    'start' => $s->toIso8601String(),
                    'end' => $e->toIso8601String(),
                ];
            });

        $alarms = collect();
        foreach ($todayTasks->where('is_completed', false) as $t) {
            $alarms->push([
                'id' => $t->id,
                'title' => $t->title,
                'description' => $t->description,
                'start' => Carbon::parse($t->start_time)->toIso8601String(),
                'end' => Carbon::parse($t->end_time)->toIso8601String(),
                'recurring' => false,
            ]);
        }

        foreach ($todayVirtuals as $vs) {
            $alarms->push([
                'id' => 'v:' . $vs['rule_id'] . ':' . $vs['occurrence_date'],
                'title' => $vs['title'],
                'description' => $vs['description'] ?? null,
                'start' => Carbon::parse($vs['occurrence_date'] . ' ' . $vs['start_time'])->toIso8601String(),
                'end' => Carbon::parse($vs['occurrence_date'] . ' ' . $vs['end_time'])->toIso8601String(),
                'recurring' => true,
            ]);
        }

        $limitMinutes = (int) (($profile->avg_study_hours_per_day ?? 2) * 60);
        $firstName = explode(' ', trim((string) ($user->name ?? 'სტუდენტი')))[0] ?: 'სტუდენტი';

        return view('livewire.dashboard.student-dashboard', [
            'firstName' => $firstName,
            'cur' => $cur,
            'from' => $from,
            'to' => $to,
            'profile' => $profile,
            'todayDone' => $todayDone,
            'todayTotal' => $todayTotal,
            'upcomingTasks' => $upcomingTasks,
            'alarms' => $alarms,
            'month' => $this->buildMonthGrid($cur, $from, $to, $tasksByDay, $virtualByDay, $blocksByDay, $limitMinutes),
            'week' => $this->buildWeekRows($from, $tasksByDay, $virtualByDay, $blocksByDay),
            'day' => $this->buildDayData(
                $cur,
                $tasksByDay->get($cur->toDateString(), collect()),
                $virtualByDay->get($cur->toDateString(), collect()),
                $blocksByDay->get($cur->toDateString(), [])
            ),
        ]);
    }
}
