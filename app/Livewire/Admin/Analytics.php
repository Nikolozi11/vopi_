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

        DB::transaction(function () use ($userId, $user, $userEmail) {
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

    public function render()
    {
        $now = now();
        $today = $now->copy()->startOfDay();
        $from = $today->copy()->subDays($this->range - 1);
        $since7 = $today->copy()->subDays(6);
        $since14 = $today->copy()->subDays(13);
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

        $hasAnalyticsReports = Schema::hasTable('ai_analytics_reports');
        $analyticsReports = $hasAnalyticsReports
            ? DB::table('ai_analytics_reports')
                ->get(['user_id', 'report_date', 'refreshed_today', 'created_at', 'updated_at'])
                ->map(function ($r) {
                    $at = $r->updated_at
                        ? Carbon::parse($r->updated_at)
                        : ($r->created_at ? Carbon::parse($r->created_at) : Carbon::parse($r->report_date));

                    return (object) [
                        'user_id' => $r->user_id,
                        'refreshed_today' => (bool) ($r->refreshed_today ?? false),
                        'at' => $at,
                    ];
                })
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
                $decoded = is_string($p->school_days) ? json_decode($p->school_days, true) : (array) $p->school_days;

                return is_array($decoded) && count($decoded) > 0;
            })
            ->pluck('user_id')
            ->unique();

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
        foreach ($analyticsReports as $rep) {
            $markDay($rep->user_id, $rep->at);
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
        $signupsToday = $users->filter(fn ($u) => $u->created_at && $u->created_at->gte($today))->count();
        $signups7d = $users->filter(fn ($u) => $u->created_at && $u->created_at->gte($since7))->count();
        $signups14d = $users->filter(fn ($u) => $u->created_at && $u->created_at->gte($since14))->count();
        $signups30d = $users->filter(fn ($u) => $u->created_at && $u->created_at->gte($since30))->count();
        $signupsRange = $users->filter(fn ($u) => $u->created_at && $u->created_at->gte($from))->count();

        $activeToday = $countActiveUsersBetween($today, $today);
        $active7d = $countActiveUsersBetween($since7, $today);
        $active30d = $countActiveUsersBetween($since30, $today);
        $activeRange = $countActiveUsersBetween($from, $today);

        $evCount = fn (string $type, ?Carbon $after = null) => $events
            ->where('type', $type)
            ->filter(fn ($e) => ! $after || $e->at->gte($after))
            ->count();

        $uniquePlanUsers = fn (string $type) => $events
            ->where('type', $type)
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

        $analyticsUsersCount = $analyticsReports->pluck('user_id')->filter()->unique()->count();
        $analyticsPct = $this->pct($analyticsUsersCount,$totalUsers);
        $schoolDaysPct =$this->pct($usersWithSchoolDays->count(),$totalUsers);

        $tasksTotal =$tasks->count();
        $tasksRange =$tasks->filter(fn ($t) => $t->created_at &&$t->created_at->gte($from))->count();$completedTasks = $tasks->where('is_completed', true)->count();$endedTasks = $tasks->filter(fn ($t) => $t->end_time && $t->end_time->lt($now));
        $endedDone =$endedTasks->where('is_completed', true)->count();

        $usersWithTask =$tasks->pluck('user_id')->unique();
        $usersWithCompleted =$tasks->where('is_completed', true)->pluck('user_id')->unique();
        $usersReturned2Plus = collect($activeDaysByUser)->filter(fn ($d) => count($d) >= 2)->keys();
        $usersHabit4Plus = collect($activeDaysByUser)->filter(fn ($d) => count($d) >= 4)->keys();

        $realNeedUserIds = $users->filter(function ($u) use ($usersWithTask,$usersReturned2Plus, $pushUsers,$usersWithCompleted) {
            return $usersWithTask->contains($u->id)
                && ($usersReturned2Plus->contains($u->id) || $pushUsers->has($u->id) || $usersWithCompleted->contains($u->id));
        })->pluck('id');

        $activationPct =$this->pct($usersWithTask->count(),$totalUsers);
        $returnPct =$this->pct($usersReturned2Plus->count(),$totalUsers);
        $habitPct =$this->pct($usersHabit4Plus->count(),$totalUsers);
        $pushPct =$this->pct($pushUsers->count(),$totalUsers);
        $realNeedPct =$this->pct($realNeedUserIds->count(),$totalUsers);
        $completionPct =$endedTasks->count() > 0
            ? $this->pct($endedDone,$endedTasks->count())
            : $this->pct($completedTasks, $tasksTotal);$aiSharePct = $this->pct($aiTasksRange, max(1, $aiTasksRange +$manualTasksRange));

        if ($totalUsers === 0) {$verdictTitle = 'ჯერ მონაწილეები არ არიან';
            $verdictText = 'როგორც კი პირველი სტუდენტები/მოსწავლეები დარეგისტრირდებიან და დავალებებს დაამატებენ, აქ გამოჩნდება სჭირდებათ თუ არა პლატფორმა.';
            $verdictTone = 'warn';
        } elseif ($realNeedPct >= 40 && $returnPct >= 30) {$verdictTitle = 'ძლიერი სიგნალი: ხალხს რეალურად სჭირდება';
            $verdictText = "მონაწილეთა {$realNeedPct}% არა მხოლოდ ერთხელ მოვიდა, არამედ იყენებს დავალებებს და ბრუნდება ან რთავს მაღვიძარას. ეს კარგი საფუძველია სტარტაპის შემდეგი ნაბიჯისთვის.";
            $verdictTone = 'good';
        } elseif ($activationPct >= 45 && $returnPct < 25) {$verdictTitle = 'ცდილობენ, მაგრამ ჩვევად ჯერ არ იქცა';
            $verdictText = "დავალებას ბევრი ქმნის ({$activationPct}%), მაგრამ უკან მხოლოდ {$returnPct}% ბრუნდება. ნახე, რატომ არ ბრუნდებიან — მაგალითად, მაღვიძარა/შეხსენება ხომ არ აკლიათ ან ყოველდღიური სარგებელი ხომ არ არის ნათელი.";
            $verdictTone = 'warn';
        } else {
            $verdictTitle = 'საწყისი ტესტირება: მეტი დაკვირვება და უკუკავშირი სჭირდება';
            $verdictText = "ჯერ მხოლოდ {$realNeedPct}% აჩვენებს განმეორებით რეალურ გამოყენებას. გაესაუბრე რამდენიმე მონაწილეს — რა აკლიათ ან რა უშლით ხელს ყოველდღიურ გამოყენებაში.";
            $verdictTone = 'bad';
        }

        $series = [];
        for ($d =$from->copy(); $d->lte($today); $d->addDay()) {$key = $d->toDateString();$series[] = [
                'date' => $d->copy(),
                'active' => collect($activeDaysByUser)->filter(fn ($days) => isset($days[$key]))->count(),
                'tasks' => $tasks->filter(fn ($t) => $t->created_at && $t->created_at->toDateString() ===$key)->count(),
                'signups' => $users->filter(fn ($u) =>$u->created_at && $u->created_at->toDateString() ===$key)->count(),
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
        foreach ($featureMap as$type => $label) {$features[] = [
                'label' => $label,
                'inRange' => $evCount($type,$from),
                'last30' => $evCount($type,$since30),
                'total' => $evCount($type),
            ];
        }

        if ($hasAnalyticsReports) {$features[] = [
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

        $rows =$users->map(function ($u) use ($tasks, $events,$analyticsReports, $activeDaysByUser,$pushUsers, $profiles,$realNeedUserIds) {
            $uTasks =$tasks->where('user_id', $u->id);$uEvents = $events->where('user_id',$u->id);
            $uReports =$analyticsReports->where('user_id', $u->id);$taskCnt = $uTasks->count();$doneCnt = $uTasks->where('is_completed', true)->count();$aiCnt = $uEvents->whereIn('type', ['ai_message', 'task_ai'])->count() +$uReports->count();
            $daysCnt = count($activeDaysByUser[$u->id] ?? []);$hasPush = $pushUsers->has($u->id);
            $hasProfile =$profiles->has($u->id);$isRealNeed = $realNeedUserIds->contains($u->id);

            $lastActivity = collect([
                $uEvents->max('at'),$uReports->max('at'),
                $uTasks->max('created_at'),$u->created_at,
            ])->filter()->max();

            $needScore =$taskCnt + ($doneCnt * 3) + ($daysCnt * 2) + $aiCnt + ($hasPush ? 2 : 0);

            if ($isRealNeed) {$statusLabel = 'რეალურად იყენებს';
                $statusType = 'real_need';
            } elseif ($taskCnt > 0 ||$daysCnt > 0 || $uReports->count() > 0) {$statusLabel = 'მხოლოდ მოსინჯა';
                $statusType = 'tried_once';
            } else {
                $statusLabel = 'უმოქმედოა';
                $statusType = 'inactive';
            }

            $role =$u->role ?: 'student';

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

        if ($this->filter !== 'all') {$rows = $rows->filter(fn ($r) => $r['status_type'] ===$this->filter);
        }

        if ($this->search !== '') {
            $q = mb_strtolower(trim($this->search));
            $rows =$rows->filter(fn ($r) => str_contains(mb_strtolower($r['name'] . ' ' . $r['email']),$q));
        }

        $rows = $rows->sortByDesc(function ($r) {
            return $this->sort === 'last' ? ($r['last']?->timestamp ?? 0) : ($r[$this->sort] ?? 0);
        })->values();

        $inspected = null;
        if ($this->selectedUserId) {$foundUser = $users->firstWhere('id',$this->selectedUserId);
            if ($foundUser) {$inspected = [
                    'user' => $foundUser,
                    'events' => $events->where('user_id',$foundUser->id)->sortByDesc('at')->take(15),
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
                'completedTasks' => $completedTasks,
                'completionPct' => $completionPct,
                'activationPct' => $activationPct,
                'returnPct' => $returnPct,
                'habitPct' => $habitPct,
                'pushPct' => $pushPct,
                'analyticsPct' => $analyticsPct,
                'analyticsUsersCount' => $analyticsUsersCount,
                'schoolDaysPct' => $schoolDaysPct,
                'realNeedCount' => $realNeedUserIds->count(),
                'realNeedPct' => $realNeedPct,
                'aiSharePct' => $aiSharePct,
                'aiMessages' => $aiMessagesRange,
                'alarmDone' => $alarmDoneRange,
                'alarmNotDone' => $alarmNotDoneRange,
                'taskDoneEvents' => $taskDoneEventsRange,
                'planBasicUsers' => $uniquePlanUsers('plan_click_basic'),
                'planPlusUsers' => $uniquePlanUsers('plan_click_plus'),
                'planProUsers' => $uniquePlanUsers('plan_click_pro'),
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
