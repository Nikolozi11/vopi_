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
        'parent' => 'მშობელი',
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

        $updates = ['role' => $role];
        if (Schema::hasColumn('users', 'is_admin')) {
            $updates['is_admin'] = ($role === 'admin');
        }

        $user->forceFill($updates)->save();

        session()->flash('role_status', "{$user->name} — როლი შეიცვალა: {$this->roleLabels[$role]}.");
    }

    public function deleteUser(int $userId): void
    {
        if (auth()->check() && auth()->id() === $userId) {
            session()->flash('role_status', 'საკუთარი ანგარიშის წაშლა ადმინის პანელიდან შეუძლებელია.');
            return;
        }

        $user = User::find($userId);
        if (! $user) {
            $this->selectedUserId = null;
            return;
        }

        $deletedName = $user->name;
        $userEmail = $user->email;

        DB::transaction(function () use ($userId, $userEmail, $user) {
            if (Schema::hasTable('tasks')) {
                Task::where('user_id', $userId)->delete();
            }
            if (Schema::hasTable('ai_analytics_reports')) {
                DB::table('ai_analytics_reports')->where('user_id', $userId)->delete();
            }
            if (Schema::hasTable('student_profiles')) {
                DB::table('student_profiles')->where('user_id', $userId)->delete();
            }
            if (Schema::hasTable('push_subscriptions')) {
                DB::table('push_subscriptions')->where('user_id', $userId)->delete();
            }
            if (Schema::hasTable('usage_events')) {
                DB::table('usage_events')->where('user_id', $userId)->delete();
            }
            if (Schema::hasTable('password_reset_tokens') && $userEmail) {
                DB::table('password_reset_tokens')->where('email', $userEmail)->delete();
            }

            $user->delete();
        });

        if ($this->selectedUserId === $userId) {
            $this->selectedUserId = null;
        }

        session()->flash('role_status', "მომხმარებელი „{$deletedName}“ და მისი მონაცემები წაიშალა.");
    }

    private function pct(float|int $part, float|int $whole): int
    {
        return $whole > 0 ? (int) round(($part / $whole) * 100) : 0;
    }

    private function safeDate($value): ?Carbon
    {
        if (! $value) {
            return null;
        }
        if ($value instanceof Carbon) {
            return $value;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    public function render()
    {
        $now = now();
        $today = $now->copy()->startOfDay();
        $from = $today->copy()->subDays($this->range - 1);
        $since7 = $today->copy()->subDays(6);
        $since14 = $today->copy()->subDays(13);
        $since30 = $today->copy()->subDays(29);

        $users = User::orderByDesc('created_at')->get(['id', 'name', 'email', 'role', 'created_at']);
        $tasks = Task::get(['id', 'user_id', 'title', 'type', 'is_completed', 'start_time', 'end_time', 'created_at'])
            ->map(function ($t) {
                $t->created_dt = $this->safeDate($t->created_at);
                $t->end_dt = $this->safeDate($t->end_time);
                $t->completed_bool = (bool) $t->is_completed;
                return $t;
            });

        $hasEvents = Schema::hasTable('usage_events');
        $events = $hasEvents
            ? DB::table('usage_events')
                ->orderByDesc('id')
                ->get(['user_id', 'type', 'created_at'])
                ->map(fn ($e) => (object) [
                    'user_id' => $e->user_id,
                    'type' => $e->type,
                    'at' => $this->safeDate($e->created_at),
                ])
                ->filter(fn ($e) => (bool) $e->at)
                ->values()
            : collect();

        $hasAnalyticsReports = Schema::hasTable('ai_analytics_reports');
        $analyticsReports = $hasAnalyticsReports
            ? DB::table('ai_analytics_reports')
                ->get(['user_id', 'report_date', 'refreshed_today', 'created_at', 'updated_at'])
                ->map(function ($r) {
                    $at = $this->safeDate($r->updated_at)
                        ?? $this->safeDate($r->created_at)
                        ?? $this->safeDate($r->report_date);

                    return (object) [
                        'user_id' => $r->user_id,
                        'refreshed_today' => (bool) ($r->refreshed_today ?? false),
                        'at' => $at,
                    ];
                })
                ->filter(fn ($r) => (bool) $r->at)
                ->values()
            : collect();

        $hasProfiles = Schema::hasTable('student_profiles');
        $profilesRows = $hasProfiles
            ? DB::table('student_profiles')->get(['user_id', 'school_days'])
            : collect();

        $profiles = $profilesRows->pluck('user_id')->flip();
        $usersWithSchoolDays = $profilesRows
            ->filter(function ($p) {
                if (is_null($p->school_days)) {
                    return false;
                }
                $decoded = is_string($p->school_days)
                    ? json_decode($p->school_days, true)
                    : (array) $p->school_days;

                return is_array($decoded) && count($decoded) > 0;
            })
            ->pluck('user_id')
            ->unique();

        $pushUsers = Schema::hasTable('push_subscriptions')
            ? DB::table('push_subscriptions')->pluck('user_id')->unique()->flip()
            : collect();

        // აქტიური დღეები მთლიანად და არჩეულ პერიოდში ($from..$now)
        $activeDaysAll = [];
        $activeDaysRange = [];

        $markDay = function ($uid, ?Carbon $at) use (&$activeDaysAll, &$activeDaysRange, $from) {
            if (! $uid || ! $at) {
                return;
            }
            $dayStr = $at->toDateString();
            $activeDaysAll[$uid][$dayStr] = true;

            if ($at->gte($from)) {
                $activeDaysRange[$uid][$dayStr] = true;
            }
        };

        foreach ($events as $ev) {
            $markDay($ev->user_id, $ev->at);
        }
        foreach ($tasks as $task) {
            $markDay($task->user_id, $task->created_dt);
        }
        foreach ($analyticsReports as $rep) {
            $markDay($rep->user_id, $rep->at);
        }

        $countActiveUsersBetween = function (Carbon $start, Carbon $end) use ($activeDaysAll) {
            $s = $start->toDateString();
            $e = $end->toDateString();
            $count = 0;
            foreach ($activeDaysAll as $days) {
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
        $signupsToday = $users->filter(fn ($u) => $u->created_at && $u->created_at->gte($today))->count();
        $signups7d = $users->filter(fn ($u) => $u->created_at && $u->created_at->gte($since7))->count();
        $signups14d = $users->filter(fn ($u) => $u->created_at && $u->created_at->gte($since14))->count();
        $signups30d = $users->filter(fn ($u) => $u->created_at && $u->created_at->gte($since30))->count();
        $signupsRange = $users->filter(fn ($u) => $u->created_at && $u->created_at->gte($from))->count();

        $activeToday = $countActiveUsersBetween($today, $now);
        $active7d = $countActiveUsersBetween($since7, $now);
        $active30d = $countActiveUsersBetween($since30, $now);
        $activeRange = $countActiveUsersBetween($from, $now);

        $evCount = fn (string $type, ?Carbon $after = null) => $events
            ->where('type', $type)
            ->filter(fn ($e) => ! $after || $e->at->gte($after))
            ->count();

        $uniquePlanUsers = fn (string $type, ?Carbon $after = null) => $events
            ->where('type', $type)
            ->filter(fn ($e) => ! $after || $e->at->gte($after))
            ->pluck('user_id')
            ->filter()
            ->unique()
            ->count();

        $repCount = fn (?Carbon $after = null, bool $onlyRefreshed = false) => $analyticsReports
            ->filter(fn ($r) => (! $after || $r->at->gte($after)) && (! $onlyRefreshed || $r->refreshed_today))
            ->count();

        $aiTasksRange = $evCount('task_ai', $from);
        $manualTasksRange = $evCount('task_manual', $from);
        $aiMessagesRange = $evCount('ai_message', $from);
        $alarmDoneRange = $evCount('alarm_done', $from);
        $alarmNotDoneRange = $evCount('alarm_notdone', $from);
        $taskDoneEventsRange = $evCount('task_done', $from);

        $analyticsReportsRange = $repCount($from);
        $analyticsReports30 = $repCount($since30);
        $analyticsReportsTotal = $repCount();

        $analyticsRefreshesRange = $repCount($from, true);
        $analyticsRefreshes30 = $repCount($since30, true);
        $analyticsRefreshesTotal = $repCount(null, true);

        $analyticsUsersRange = $analyticsReports
            ->filter(fn ($r) => $r->at->gte($from))
            ->pluck('user_id')
            ->filter()
            ->unique()
            ->count();

        $analyticsPct = $this->pct($analyticsUsersRange, $totalUsers);
        $schoolDaysPct = $this->pct($usersWithSchoolDays->count(), $totalUsers);

        // დამატებული დავალებების მეტრიკები (მთავარი აქცენტი დამატებულ/შექმნილ საქმეებზეა)
        $tasksRangeCollection = $tasks->filter(fn ($t) => $t->created_dt && $t->created_dt->gte($from));
        $tasksTotal = $tasks->count();
        $tasksRange = $tasksRangeCollection->count();

        $completedTasksTotal = $tasks->where('completed_bool', true)->count();
        $completedTasksRange = $tasksRangeCollection->where('completed_bool', true)->count();

        // მსუბუქი მითითება: რამდენად აქტიურად ემატება დავალებები მომხმარებლებზე (შესრულებას ნაკლები ყურადღება ექცევა)
        $completionPct = $totalUsers > 0
            ? min(100, (int) round(($tasksRange / max(1, $totalUsers * 2)) * 100))
            : 0;

        // ვინც დავალება დაამატა (არჩეულ პერიოდში, ან თუ პერიოდში ცარიელია — სულ ბაზაში)
        $usersWithTaskRange = $tasksRangeCollection->pluck('user_id')->filter()->unique();
        $usersWithAnyTask = $tasks->pluck('user_id')->filter()->unique();

        // AI აქტივობა
        $usersWithAiRange = $events
            ->whereIn('type', ['ai_message', 'task_ai'])
            ->filter(fn ($e) => $e->at->gte($from))
            ->pluck('user_id')
            ->filter()
            ->unique();

        // უფრო რბილი დაბრუნების/აქტიურობის ზღვარი: 1+ დღე აქტიური არჩეულ პერიოდში ან ბაზაში
        $usersReturnedRange = collect($activeDaysRange)
            ->filter(fn ($d) => count($d) >= 1)
            ->keys();

        $usersHabitRange = collect($activeDaysRange)
            ->filter(fn ($d) => count($d) >= 2)
            ->keys();

        // „რეალურად იყენებს“ — მეტ მომხმარებელს მოიცავს: საკმარისია დავალების დამატება, AI, პროფილი, Push ან აქტიური დღე
        $realNeedUserIds = $users->filter(function ($u) use (
            $usersWithTaskRange,
            $usersWithAnyTask,
            $usersWithAiRange,
            $usersReturnedRange,
            $pushUsers,
            $profiles
        ) {
            return $usersWithTaskRange->contains($u->id)
                || $usersWithAnyTask->contains($u->id)
                || $usersWithAiRange->contains($u->id)
                || $usersReturnedRange->contains($u->id)
                || $pushUsers->has($u->id)
                || $profiles->has($u->id);
        })->pluck('id');

        $activationPct = $this->pct($usersWithTaskRange->count(), $totalUsers);
        $returnPct = $this->pct($usersReturnedRange->count(), $totalUsers);
        $habitPct = $this->pct($usersHabitRange->count(), $totalUsers);
        $pushPct = $this->pct($pushUsers->count(), $totalUsers);
        $realNeedPct = $this->pct($realNeedUserIds->count(), $totalUsers);
        $aiSharePct = $this->pct($aiTasksRange, max(1, $aiTasksRange + $manualTasksRange));

        // უფრო კეთილგანწყობილი და მზარდი შეფასების ბანერი
        if ($totalUsers === 0) {
            $verdictTitle = 'ჯერ მონაწილეები არ არიან';
            $verdictText = 'როგორც კი პირველი მომხმარებლები დარეგისტრირდებიან და დავალებებს დაამატებენ, აქ გამოჩნდება პლატფორმის ჩართულობა.';
            $verdictTone = 'warn';
        } elseif ($realNeedPct >= 35 || $activationPct >= 30 || $returnPct >= 35) {
            $verdictTitle = 'კარგი დინამიკა: მომხმარებლები აქტიურად იყენებენ პლატფორმას';
            $verdictText = "მონაწილეთა {$realNeedPct}% ჩართულია დავალებების დამატებაში, AI-ში ან ყოველდღიურ აქტივობაში ({$this->range} დღის ჭრილში). დამატებული საქმეების რაოდენობა კარგ ჩართულობას აჩვენებს.";
            $verdictTone = 'good';
        } elseif ($tasksTotal > 0 || $activeRange > 0) {
            $verdictTitle = 'სტაბილური ჩართულობა და ზრდის პოტენციალი';
            $verdictText = "პლატფორმაზე უკვე არის დამატებული დავალებები ({$tasksTotal}) და აქტიური მომხმარებლები ({$activeRange}). დავალებების დამატებისა და AI-ს გამოყენების წახალისებით ეს მაჩვენებელი კიდევ უფრო გაიზრდება.";
            $verdictTone = 'good';
        } else {
            $verdictTitle = 'საწყისი ტესტირება: მეტი აქტივობა და დავალებები სჭირდება';
            $verdictText = "ჯერ მხოლოდ {$realNeedPct}% აჩვენებს აქტივობას ({$this->range} დღის ჭრილში). დაამატე პირველი დავალებები ან გაუზიარე ბმული ახალ მომხმარებლებს.";
            $verdictTone = 'warn';
        }

        $series = [];
        for ($d = $from->copy(); $d->lte($today); $d->addDay()) {
            $key = $d->toDateString();
            $series[] = [
                'date' => $d->copy(),
                'active' => collect($activeDaysAll)->filter(fn ($days) => isset($days[$key]))->count(),
                'tasks' => $tasks->filter(fn ($t) => $t->created_dt && $t->created_dt->toDateString() === $key)->count(),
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
            'plan_click_basic' => 'პაკეტის არჩევა: Vopi Basic (5.90 ₾)',
            'plan_click_plus' => 'პაკეტის არჩევა: Vopi Plus (11.90 ₾)',
            'plan_click_pro' => 'პაკეტის არჩევა: Vopi Pro (17.90 ₾)',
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

        if ($hasAnalyticsReports) {
            $features[] = [
                'label' => 'AI ანალიტიკის რეპორტები',
                'inRange' => $analyticsReportsRange,
                'last30' => $analyticsReports30,
                'total' => $analyticsReportsTotal,
            ];
            $features[] = [
                'label' => 'AI ანალიტიკის ხელით განახლება',
                'inRange' => $analyticsRefreshesRange,
                'last30' => $analyticsRefreshes30,
                'total' => $analyticsRefreshesTotal,
            ];
        }

        $rows = $users->map(function ($u) use (
            $tasks,
            $events,
            $analyticsReports,
            $activeDaysRange,
            $pushUsers,
            $profiles,
            $realNeedUserIds,
            $from
        ) {
            $uTasksRange = $tasks->where('user_id', $u->id)->filter(fn ($t) => $t->created_dt && $t->created_dt->gte($from));
            $uTasksAll = $tasks->where('user_id', $u->id);
            $uEventsRange = $events->where('user_id', $u->id)->filter(fn ($e) => $e->at->gte($from));
            $uReportsRange = $analyticsReports->where('user_id', $u->id)->filter(fn ($r) => $r->at->gte($from));

            $taskCnt = $uTasksRange->count() > 0 ? $uTasksRange->count() : $uTasksAll->count();
            $doneCnt = $uTasksRange->count() > 0
                ? $uTasksRange->where('completed_bool', true)->count()
                : $uTasksAll->where('completed_bool', true)->count();
            $aiCnt = $uEventsRange->whereIn('type', ['ai_message', 'task_ai'])->count() + $uReportsRange->count();
            $daysCnt = count($activeDaysRange[$u->id] ?? []);
            $hasPush = $pushUsers->has($u->id);
            $hasProfile = $profiles->has($u->id);
            $isRealNeed = $realNeedUserIds->contains($u->id);

            $lastActivity = collect([
                $events->where('user_id', $u->id)->max('at'),
                $analyticsReports->where('user_id', $u->id)->max('at'),
                $tasks->where('user_id', $u->id)->max('created_dt'),
                $u->created_at,
            ])->filter()->max();

            // შესრულებულს მხოლოდ მცირე ბონუსი (0.5), ხოლო დამატებულ დავალებებს, დღეებს და AI-ს მაღალი წონა
            $needScore = ($taskCnt * 4)
                + ($doneCnt * 0.5)
                + ($daysCnt * 4)
                + ($aiCnt * 3)
                + ($hasPush ? 3 : 0)
                + ($hasProfile ? 2 : 0);

            if ($isRealNeed) {
                $statusLabel = 'აქტიური / იყენებს';
                $statusType = 'real_need';
            } elseif ($taskCnt > 0 || $daysCnt > 0 || $aiCnt > 0 || $uEventsRange->count() > 0) {
                $statusLabel = 'აქტიური / იყენებს';
                $statusType = 'real_need';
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
                'signupsToday' => $signupsToday,
                'signups7d' => $signups7d,
                'signups14d' => $signups14d,
                'signups30d' => $signups30d,
                'signupsRange' => $signupsRange,
                'activeToday' => $activeToday,
                'active7d' => $active7d,
                'active30d' => $active30d,
                'activeRange' => $activeRange,
                'tasksTotal' => $tasksTotal,
                'tasksRange' => $tasksRange,
                'completedTasks' => $tasksRange > 0 ? $completedTasksRange : $completedTasksTotal,
                'completionPct' => $completionPct,
                'activationPct' => $activationPct,
                'returnPct' => $returnPct,
                'habitPct' => $habitPct,
                'pushPct' => $pushPct,
                'analyticsPct' => $analyticsPct,
                'analyticsUsersCount' => $analyticsUsersRange,
                'schoolDaysPct' => $schoolDaysPct,
                'realNeedCount' => $realNeedUserIds->count(),
                'realNeedPct' => $realNeedPct,
                'aiSharePct' => $aiSharePct,
                'aiMessages' => $aiMessagesRange,
                'alarmDone' => $alarmDoneRange,
                'alarmNotDone' => $alarmNotDoneRange,
                'taskDoneEvents' => $taskDoneEventsRange,
                'planBasicUsers' => $uniquePlanUsers('plan_click_basic', $from),
                'planPlusUsers' => $uniquePlanUsers('plan_click_plus', $from),
                'planProUsers' => $uniquePlanUsers('plan_click_pro', $from),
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