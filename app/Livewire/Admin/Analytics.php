<?php

namespace App\Livewire\Admin;

use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;

class Analytics extends Component
{
    public int $range = 14;
    public string $sort = 'need_score';
    public string $search = '';
    public string $filter = 'all'; // all | real_need | tried_once | inactive
    public ?int $selectedUserId = null;

    public array $roleLabels = [
        'student' => 'მოსწავლე',
        'teacher' => 'მასწავლებელი',
        'admin' => 'ადმინი',
    ];

    public function setRange(int $days): void
    {
        $this->range = in_array($days, [7, 14, 30], true) ? $days : 14;
    }

    public function setSort(string $sort): void
    {
        $this->sort = in_array($sort, ['need_score', 'tasks', 'done', 'days', 'last'], true) ? $sort : 'need_score';
    }

    public function setFilter(string $filter): void
    {
        $this->filter = in_array($filter, ['all', 'real_need', 'tried_once', 'inactive'], true) ? $filter : 'all';
    }

    public function selectUser(?int $userId): void
    {
        $this->selectedUserId = $userId;
    }

    public function updateRole(int $userId, string $role): void
    {
        if (! array_key_exists($role, $this->roleLabels)) {
            return;
        }

        if (auth()->check() && auth()->id() === $userId && $role !== 'admin') {
            session()->flash('role_status', 'საკუთარ თავს ადმინის როლს ვერ მოუხსნი.');
            return;
        }

        $user = User::find($userId);
        if (! $user) {
            return;
        }

        $user->forceFill(['role' => $role])->save();

        session()->flash('role_status', "{$user->name} — როლი შეიცვალა: {$this->roleLabels[$role]}.");
    }

    private function pct(float|int $part, float|int $whole): int
    {
        return $whole > 0 ? (int) round(($part / $whole) * 100) : 0;
    }

    public function render()
    {
        $now = now();
        $today = $now->copy()->startOfDay();
        $from = $today->copy()->subDays($this->range - 1);
        $since7 = $today->copy()->subDays(6);
        $since30 = $today->copy()->subDays(29);

        $users = User::orderByDesc('created_at')->get(['id', 'name', 'email', 'role', 'created_at']);
        $tasks = Task::get(['id', 'user_id', 'title', 'type', 'is_completed', 'start_time', 'end_time', 'created_at']);

        $hasEvents = Schema::hasTable('usage_events');
        $events = $hasEvents
            ? DB::table('usage_events')
                ->orderByDesc('id')
                ->limit(80000)
                ->get(['user_id', 'type', 'created_at'])
                ->map(fn ($e) => (object) [
                    'user_id' => $e->user_id,
                    'type' => $e->type,
                    'at' => Carbon::parse($e->created_at),
                ])
            : collect();

        $profiles = Schema::hasTable('student_profiles')
            ? DB::table('student_profiles')->pluck('user_id')->flip()
            : collect();

        $pushUsers = Schema::hasTable('push_subscriptions')
            ? DB::table('push_subscriptions')->pluck('user_id')->unique()->flip()
            : collect();

        $activeDaysByUser = [];
        $markDay = function ($uid, Carbon $at) use (&$activeDaysByUser) {
            if ($uid) {
                $activeDaysByUser[$uid][$at->toDateString()] = true;
            }
        };
        foreach ($events as $ev) {
            $markDay($ev->user_id, $ev->at);
        }
        foreach ($tasks as $task) {
            $markDay($task->user_id, $task->created_at ?? $now);
        }

        $countActiveUsersBetween = function (Carbon $start, Carbon $end) use ($activeDaysByUser) {
            $s = $start->toDateString();
            $e = $end->toDateString();
            $count = 0;
            foreach ($activeDaysByUser as $days) {
                foreach ($days as $day => $_) {
                    if ($day >= $s && $day <= $e) {
                        $count++;
                        break;
                    }
                }
            }

            return $count;
        };

        $totalUsers = $users->count();
        $activeToday = $countActiveUsersBetween($today, $today);
        $active7d = $countActiveUsersBetween($since7, $today);
        $active30d = $countActiveUsersBetween($since30, $today);
        $activeRange = $countActiveUsersBetween($from, $today);

        $evCount = fn (string $type, ?Carbon $after = null) => $events
            ->where('type', $type)
            ->filter(fn ($e) => ! $after || $e->at->gte($after))
            ->count();

        $aiTasksRange = $evCount('task_ai', $from);
        $manualTasksRange = $evCount('task_manual', $from);
        $aiMessagesRange = $evCount('ai_message', $from);
        $alarmDoneRange = $evCount('alarm_done', $from);
        $alarmNotDoneRange = $evCount('alarm_notdone', $from);
        $taskDoneEventsRange = $evCount('task_done', $from);

        $tasksTotal = $tasks->count();
        $tasksRange = $tasks->filter(fn ($t) => $t->created_at && $t->created_at->gte($from))->count();
        $completedTasks = $tasks->where('is_completed', true)->count();
        $endedTasks = $tasks->filter(fn ($t) => $t->end_time && $t->end_time->lt($now));
        $endedDone = $endedTasks->where('is_completed', true)->count();

        $usersWithTask = $tasks->pluck('user_id')->unique();
        $usersWithCompleted = $tasks->where('is_completed', true)->pluck('user_id')->unique();
        $usersReturned2Plus = collect($activeDaysByUser)->filter(fn ($d) => count($d) >= 2)->keys();
        $usersHabit4Plus = collect($activeDaysByUser)->filter(fn ($d) => count($d) >= 4)->keys();

        $realNeedUserIds = $users->filter(function ($u) use ($usersWithTask, $usersReturned2Plus, $pushUsers, $usersWithCompleted) {
            return $usersWithTask->contains($u->id)
                && ($usersReturned2Plus->contains($u->id) || $pushUsers->has($u->id) || $usersWithCompleted->contains($u->id));
        })->pluck('id');

        $activationPct = $this->pct($usersWithTask->count(), $totalUsers);
        $returnPct = $this->pct($usersReturned2Plus->count(), $totalUsers);
        $habitPct = $this->pct($usersHabit4Plus->count(), $totalUsers);
        $pushPct = $this->pct($pushUsers->count(), $totalUsers);
        $realNeedPct = $this->pct($realNeedUserIds->count(), $totalUsers);
        $completionPct = $endedTasks->count() > 0
            ? $this->pct($endedDone, $endedTasks->count())
            : $this->pct($completedTasks, $tasksTotal);
        $aiSharePct = $this->pct($aiTasksRange, max(1, $aiTasksRange + $manualTasksRange));

        if ($totalUsers === 0) {
            $verdictTitle = 'ჯერ მონაწილეები არ არიან';
            $verdictText = 'როგორც კი პირველი სტუდენტები/მოსწავლეები დარეგისტრირდებიან და დავალებებს დაამატებენ, აქ გამოჩნდება სჭირდებათ თუ არა პლატფორმა.';
            $verdictTone = 'warn';
        } elseif ($realNeedPct >= 40 && $returnPct >= 30) {
            $verdictTitle = 'ძლიერი სიგნალი: ხალხს რეალურად სჭირდება';
            $verdictText = "მონაწილეთა {$realNeedPct}% არა მხოლოდ ერთხელ მოვიდა, არამედ იყენებს დავალებებს და ბრუნდება ან რთავს მაღვიძარას. ეს კარგი საფუძველია სტარტაპის შემდეგი ნაბიჯისთვის.";
            $verdictTone = 'good';
        } elseif ($activationPct >= 45 && $returnPct < 25) {
            $verdictTitle = 'ცდილობენ, მაგრამ ჩვევად ჯერ არ იქცა';
            $verdictText = "დავალებას ბევრი ქმნის ({$activationPct}%), მაგრამ უკან მხოლოდ {$returnPct}% ბრუნდება. ნახე, რატომ არ ბრუნდებიან — მაგალითად, მაღვიძარა/შეხსენება ხომ არ აკლიათ ან ყოველდღიური სარგებელი ხომ არ არის ნათელი.";
            $verdictTone = 'warn';
        } else {
            $verdictTitle = 'საწყისი ტესტირება: მეტი დაკვირვება და უკუკავშირი სჭირდება';
            $verdictText = "ჯერ მხოლოდ {$realNeedPct}% აჩვენებს განმეორებით რეალურ გამოყენებას. გაესაუბრე რამდენიმე მონაწილეს — რა აკლიათ ან რა უშლით ხელს ყოველდღიურ გამოყენებაში.";
            $verdictTone = 'bad';
        }

        $series = [];
        for ($d = $from->copy(); $d->lte($today); $d->addDay()) {
            $key = $d->toDateString();
            $series[] = [
                'date' => $d->copy(),
                'active' => collect($activeDaysByUser)->filter(fn ($days) => isset($days[$key]))->count(),
                'tasks' => $tasks->filter(fn ($t) => $t->created_at && $t->created_at->toDateString() === $key)->count(),
                'signups' => $users->filter(fn ($u) => $u->created_at && $u->created_at->toDateString() === $key)->count(),
            ];
        }

        $featureMap = [
            'visit' => 'საიტზე შესვლა / გახსნა',
            'task_manual' => 'დავალების ხელით შექმნა',
            'task_ai' => 'დავალების შექმნა AI-თ',
            'ai_message' => 'AI ასისტენტთან მიმოწერა',
            'task_done' => 'დავალების შესრულებულად მონიშვნა',
            'push_on' => 'მაღვიძარას / შეტყობინების ჩართვა',
            'alarm_done' => 'მაღვიძარაზე პასუხი: „შევასრულე“',
            'alarm_notdone' => 'მაღვიძარაზე პასუხი: „ვერ შევასრულე“',
        ];
        $features = [];
        foreach ($featureMap as $type => $label) {
            $features[] = [
                'label' => $label,
                'inRange' => $evCount($type, $from),
                'last30' => $evCount($type, $since30),
                'total' => $evCount($type),
            ];
        }

        $rows = $users->map(function ($u) use ($tasks, $events, $activeDaysByUser, $pushUsers, $profiles, $realNeedUserIds) {
            $uTasks = $tasks->where('user_id', $u->id);
            $uEvents = $events->where('user_id', $u->id);
            $taskCnt = $uTasks->count();
            $doneCnt = $uTasks->where('is_completed', true)->count();
            $aiCnt = $uEvents->whereIn('type', ['ai_message', 'task_ai'])->count();
            $daysCnt = count($activeDaysByUser[$u->id] ?? []);
            $hasPush = $pushUsers->has($u->id);
            $hasProfile = $profiles->has($u->id);
            $isRealNeed = $realNeedUserIds->contains($u->id);

            $lastActivity = collect([
                $uEvents->max('at'),
                $uTasks->max('created_at'),
                $u->created_at,
            ])->filter()->max();

            $needScore = $taskCnt + ($doneCnt * 3) + ($daysCnt * 2) + $aiCnt + ($hasPush ? 2 : 0);

            if ($isRealNeed) {
                $statusLabel = 'რეალურად იყენებს';
                $statusType = 'real_need';
            } elseif ($taskCnt > 0 || $daysCnt > 0) {
                $statusLabel = 'მხოლოდ მოსინჯა';
                $statusType = 'tried_once';
            } else {
                $statusLabel = 'უმოქმედოა';
                $statusType = 'inactive';
            }

            $role = $u->role ?: 'student';

            return [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $role,
                'role_label' => $this->roleLabels[$role] ?? $role,
                'joined' => $u->created_at,
                'has_push' => $hasPush,
                'has_profile' => $hasProfile,
                'tasks' => $taskCnt,
                'done' => $doneCnt,
                'ai' => $aiCnt,
                'days' => $daysCnt,
                'last' => $lastActivity,
                'need_score' => $needScore,
                'status_label' => $statusLabel,
                'status_type' => $statusType,
            ];
        });

        if ($this->filter !== 'all') {
            $rows = $rows->filter(fn ($r) => $r['status_type'] === $this->filter);
        }

        if ($this->search !== '') {
            $q = mb_strtolower(trim($this->search));
            $rows = $rows->filter(fn ($r) => str_contains(mb_strtolower($r['name'] . ' ' . $r['email']), $q));
        }

        $rows = $rows->sortByDesc(function ($r) {
            return $this->sort === 'last' ? ($r['last']?->timestamp ?? 0) : ($r[$this->sort] ?? 0);
        })->values();

        $inspected = null;
        if ($this->selectedUserId) {
            $foundUser = $users->firstWhere('id', $this->selectedUserId);
            if ($foundUser) {
                $inspected = [
                    'user' => $foundUser,
                    'tasks' => $tasks->where('user_id', $foundUser->id)->sortByDesc('created_at')->take(10),
                    'events' => $events->where('user_id', $foundUser->id)->sortByDesc('at')->take(15),
                ];
            }
        }

        return view('livewire.admin.analytics', [
            'verdictTitle' => $verdictTitle,
            'verdictText' => $verdictText,
            'verdictTone' => $verdictTone,
            'summary' => [
                'totalUsers' => $totalUsers,
                'activeToday' => $activeToday,
                'active7d' => $active7d,
                'active30d' => $active30d,
                'activeRange' => $activeRange,
                'tasksTotal' => $tasksTotal,
                'tasksRange' => $tasksRange,
                'completedTasks' => $completedTasks,
                'completionPct' => $completionPct,
                'activationPct' => $activationPct,
                'returnPct' => $returnPct,
                'habitPct' => $habitPct,
                'pushPct' => $pushPct,
                'realNeedCount' => $realNeedUserIds->count(),
                'realNeedPct' => $realNeedPct,
                'aiSharePct' => $aiSharePct,
                'aiMessages' => $aiMessagesRange,
                'alarmDone' => $alarmDoneRange,
                'alarmNotDone' => $alarmNotDoneRange,
                'taskDoneEvents' => $taskDoneEventsRange,
            ],
            'series' => $series,
            'features' => $features,
            'rows' => $rows,
            'inspected' => $inspected,
            'hasEvents' => $hasEvents,
            'since' => $events->min('at'),
        ])->layout('layouts.app');
    }
}