 => $analyticsReportsRange,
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
            $uEventsRange = $events->where('user_id', $u->id)->filter(fn ($e) => $e->at->gte($from));
            $uReportsRange = $analyticsReports->where('user_id', $u->id)->filter(fn ($r) => $r->at->gte($from));

            $taskCnt = $uTasksRange->count();
            $doneCnt = $uTasksRange->where('completed_bool', true)->count();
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

            // შესრულებულს მხოლოდ მცირე წონა (0.5); დამატებულ დავალებებს, დღეებს და AI-ს მეტი წონა
            $needScore = ($taskCnt * 3)
                + ($doneCnt * 0.5)
                + ($daysCnt * 3)
                + ($aiCnt * 2)
                + ($hasPush ? 1.5 : 0);

            if ($isRealNeed) {
                $statusLabel = 'რეალურად იყენებს';
                $statusType = 'real_need';
            } elseif ($taskCnt > 0 || $daysCnt > 0 || $aiCnt > 0 || $uEventsRange->count() > 0 || $hasProfile) {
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
```[cite: 4]

---

### 2. `analytics.blade.php`

```blade
@php
    $months = ['იან','თებ','მარ','აპრ','მაი','ივნ','ივლ','აგვ','სექ','ოქტ','ნოე','დეკ'];
    $eventNames = [
        'visit' => 'შემოვიდა საიტზე',
        'task_manual' => 'შექმნა დავალება ხელით',
        'task_ai' => 'შექმნა დავალება AI-თ',
        'ai_message' => 'მიწერა AI-ს',
        'task_done' => 'მონიშნა შესრულებულად',
        'push_on' => 'ჩართო მაღვიძარა/შეტყობინება',
        'alarm_done' => 'მაღვიძარაზე თქვა „შევასრულე“',
        'alarm_notdone' => 'მაღვიძარაზე თქვა „ვერ შევასრულე“',
        'plan_click_basic' => 'დააჭირა პაკეტს: Vopi Basic (5.90 ₾)',
        'plan_click_plus' => 'დააჭირა პაკეტს: Vopi Plus (11.90 ₾)',
        'plan_click_pro' => 'დააჭირა პაკეტს: Vopi Pro (17.90 ₾)',
    ];
    $ago = function ($d) {
        if (! $d) return '—';
        $m = (int) $d->diffInMinutes(now());
        if ($m < 2) return 'ახლახან';
        if ($m < 60) return $m . ' წთ წინ';
        if ($m < 1440) return intdiv($m, 60) . ' სთ წინ';
        return intdiv($m, 1440) . ' დღის წინ';
    };
    $bars = function (array $vals, array $labels, string $cls = 'a') {
        $max = max(1, max($vals ?: [0]));
        $count = max(1, count($vals));
        $w = 100 / $count;
        $out = '<svg viewBox="0 0 100 44" preserveAspectRatio="none" class="ad-svg" role="img">';
        foreach ($vals as $i => $v) {
            $h = ($v / $max) * 36;
            $x = round($i * $w + ($w * 0.14), 2);
            $y = round(40 - $h, 2);
            $bw = round($w * 0.72, 2);
            $bh = round(max($h, $v ? 0.9 : 0.3), 2);
            $out .= '<rect class="ad-bar ' . $cls . '" x="' . $x . '" y="' . $y . '" width="' . $bw . '" height="' . $bh . '" rx="0.8"><title>' . e($labels[$i]) . ': ' . $v . '</title></rect>';
        }
        return $out . '</svg>';
    };
    $labelsDays = array_map(fn ($s) => $s['date']->day . ' ' . $months[$s['date']->month - 1], $series);
@endphp

<div class="ad"
     x-data="{
         darkMode: localStorage.getItem('darkMode') === 'true' || document.documentElement.classList.contains('dark'),
         syncTheme() {
             this.darkMode = localStorage.getItem('darkMode') === 'true' || document.documentElement.classList.contains('dark');
         }
     }"
     x-init="
         syncTheme();
         window.addEventListener('storage', () => syncTheme());
         const obs = new MutationObserver(() => syncTheme());
         obs.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
     "
     :class="{ 'ad-dark': darkMode }">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Georgian:wght@400;500;600;700&family=Noto+Serif+Georgian:wght@600;700&display=swap" rel="stylesheet">
    <style>
        .ad {
            --bg:#F4F6FB; --surface:#fff; --surface2:#ECEFF8; --ink:#14172B; --muted:#5E6784;
            --line:#E0E4F0; --brand:#5B4DF0; --brand-soft:#E9E7FE; --good:#1FA971; --warn:#E58A00; --bad:#D6336C;
            --shadow:0 1px 2px rgba(20,23,43,.05),0 10px 28px -14px rgba(20,23,43,.16);
            font-family:'Noto Sans Georgian',system-ui,sans-serif; background:var(--bg); color:var(--ink);
            min-height:100vh; padding-bottom:3.5rem; overflow-x:clip;
        }
        .ad.ad-dark {
            --bg:#0A0D1D; --surface:#121731; --surface2:#1A2145; --ink:#E8ECFA; --muted:#98A3C8;
            --line:#262E54; --brand:#8077FF; --brand-soft:#262A5E; --good:#3DD6A0; --warn:#F2B04C; --bad:#FF7AA8;
            --shadow:0 10px 30px -16px rgba(0,0,0,.7);
        }
        .ad *, .ad *::before, .ad *::after { box-sizing:border-box; min-width:0; }
        .ad button, .ad a { cursor:pointer; }
        .ad-wrap { max-width:80rem; margin:0 auto; padding:1rem .9rem 0; }
        @media(min-width:640px) { .ad-wrap { padding:1.25rem 1.25rem 0; } }
        @media(min-width:1024px) { .ad-wrap { padding:2rem 2rem 0; } }

        .ad-top { display:flex; flex-direction:column; gap:.85rem; margin-bottom:1.2rem; }
        @media(min-width:768px) { .ad-top { flex-direction:row; flex-wrap:wrap; align-items:flex-end; justify-content:space-between; } }
        .ad-title { font-family:'Noto Serif Georgian',Georgia,serif; font-weight:700; font-size:clamp(1.45rem,5vw,2.25rem); line-height:1.15; }
        .ad-sub { color:var(--muted); font-size:.84rem; margin-top:.3rem; line-height:1.45; }
        .ad-top-actions { display:flex; align-items:center; justify-content:space-between; gap:.65rem; flex-wrap:wrap; width:100%; }
        @media(min-width:768px) { .ad-top-actions { width:auto; justify-content:flex-end; } }

        .ad-seg { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); width:100%; max-width:19rem; padding:3px; border-radius:14px; background:var(--surface2); border:1px solid var(--line); }
        @media(min-width:640px) { .ad-seg { display:inline-flex; width:auto; max-width:none; } }
        .ad-seg button { height:2.1rem; padding:0 .8rem; border-radius:11px; font-size:.8rem; font-weight:600; color:var(--muted); border:0; background:transparent; white-space:nowrap; }
        .ad-seg button.on { background:var(--surface); color:var(--brand); box-shadow:0 1px 4px rgba(20,23,43,.12); }
        .ad-link { color:var(--brand); font-weight:600; font-size:.84rem; text-decoration:none; white-space:nowrap; }

        .ad-card { background:var(--surface); border:1px solid var(--line); border-radius:20px; box-shadow:var(--shadow); padding:1rem; }
        @media(min-width:640px) { .ad-card { padding:1.15rem; } }

        .ad-reg-banner {
            display:grid;
            grid-template-columns:minmax(0,1fr);
            gap:1rem;
            align-items:center;
            border-left:5px solid var(--brand);
        }
        @media(min-width:860px) {
            .ad-reg-banner {
                grid-template-columns:minmax(0,1.1fr) minmax(0,1.9fr);
                gap:1.5rem;
                padding:1.25rem 1.4rem;
            }
        }
        .ad-reg-kicker { font-size:.82rem; font-weight:700; color:var(--muted); }
        .ad-reg-big {
            font-family:'Noto Serif Georgian',Georgia,serif;
            font-size:clamp(1.9rem,4.5vw,2.5rem);
            font-weight:700;
            line-height:1.08;
            color:var(--brand);
            margin-top:.2rem;
            font-variant-numeric:tabular-nums;
        }
        .ad-reg-sub { color:var(--muted); font-size:.8rem; margin-top:.25rem; line-height:1.45; }
        .ad-reg-periods { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:.65rem; }
        @media(min-width:640px) { .ad-reg-periods { grid-template-columns:repeat(4,minmax(0,1fr)); gap:.75rem; } }
        .ad-reg-period { background:var(--surface2); border:1px solid var(--line); border-radius:15px; padding:.75rem .85rem; }
        .ad-reg-period.active-range { background:var(--brand-soft); border-color:var(--brand); }
        .ad-reg-period span { display:block; font-size:.74rem; font-weight:600; color:var(--muted); }
        .ad-reg-period b {
            display:block; font-family:'Noto Serif Georgian',Georgia,serif; font-size:1.35rem;
            font-weight:700; line-height:1.15; color:var(--good); margin-top:.2rem; font-variant-numeric:tabular-nums;
        }

        .ad-grid { display:grid; gap:.85rem; }
        @media(min-width:640px) { .ad-grid { gap:1rem; } }
        .ad-g4 { grid-template-columns:minmax(0,1fr); }
        @media(min-width:520px) { .ad-g4 { grid-template-columns:repeat(2,minmax(0,1fr)); } }
        @media(min-width:960px) { .ad-g4 { grid-template-columns:repeat(4,minmax(0,1fr)); } }
        .ad-g2 { grid-template-columns:minmax(0,1fr); }
        @media(min-width:960px) { .ad-g2 { grid-template-columns:repeat(2,minmax(0,1fr)); } }

        .ad-plans-grid { display:grid; grid-template-columns:minmax(0,1fr); gap:.75rem; margin-top:.8rem; }
        @media(min-width:720px) { .ad-plans-grid { grid-template-columns:repeat(3,minmax(0,1fr)); gap:.9rem; } }
        .ad-plan-box {
            padding:.9rem 1rem; border-radius:15px; background:var(--surface2); border:1px solid var(--line);
            display:flex; align-items:center; justify-content:space-between; gap:.75rem;
        }
        .ad-plan-box.featured { background:var(--brand-soft); border-color:var(--brand); }
        .ad-plan-name { font-weight:700; font-size:.9rem; line-height:1.35; }
        .ad-plan-stat { display:inline-flex; align-items:baseline; gap:.3rem; white-space:nowrap; flex-shrink:0; }
        .ad-plan-num { font-family:'Noto Serif Georgian',Georgia,serif; font-size:1.5rem; font-weight:700; line-height:1; color:var(--brand); }
        .ad-plan-box.featured .ad-plan-num { color:var(--good); }
        .ad-plan-lbl { font-size:.78rem; font-weight:600; color:var(--muted); }

        .ad-h { font-weight:700; font-size:1rem; margin-bottom:.25rem; }
        .ad-explain { color:var(--muted); font-size:.79rem; line-height:1.5; margin-top:.28rem; }
        .ad-sec { margin-top:1.15rem; }
        @media(min-width:640px) { .ad-sec { margin-top:1.3rem; } }

        .ad-verdict { border-left:5px solid var(--brand); }
        .ad-verdict.good { border-left-color:var(--good); }
        .ad-verdict.warn { border-left-color:var(--warn); }
        .ad-verdict.bad { border-left-color:var(--bad); }

        .ad-kpi b { display:block; font-family:'Noto Serif Georgian',Georgia,serif; font-size:clamp(1.45rem,4.5vw,1.85rem); line-height:1.12; margin:.25rem 0; word-break:break-word; }
        .ad-kpi span { font-size:.8rem; color:var(--muted); font-weight:600; }
        .good { color:var(--good); } .warn { color:var(--warn); } .bad { color:var(--bad); }

        .ad-svg { width:100%; height:7.5rem; display:block; margin-top:.7rem; }
        @media(min-width:640px) { .ad-svg { height:8.8rem; } }
        .ad-bar.a { fill:var(--brand); } .ad-bar.b { fill:var(--good); } .ad-bar.c { fill:var(--warn); }
        .ad-axis { display:flex; justify-content:space-between; gap:.5rem; font-size:.72rem; color:var(--muted); margin-top:.2rem; }

        .ad-scroll { width:100%; overflow-x:auto; -webkit-overflow-scrolling:touch; }
        .ad-table { width:100%; min-width:24rem; border-collapse:collapse; font-size:.8rem; }
        .ad-table.ad-table-users { min-width:34rem; }
        .ad-table th { text-align:left; color:var(--muted); font-weight:600; padding:.5rem .55rem; border-bottom:1px solid var(--line); white-space:nowrap; }
        .ad-table td { padding:.55rem .55rem; border-bottom:1px solid var(--line); vertical-align:middle; }
        .ad-table tr.clickable:hover td { background:var(--surface2); }
        .ad-table td.n, .ad-table th.n { text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap; }
        .ad-email { color:var(--muted); font-size:.72rem; overflow-wrap:anywhere; }

        .ad-filters { display:flex; flex-wrap:wrap; gap:.45rem; align-items:center; margin-bottom:.75rem; }
        .ad-search { width:100%; padding:.52rem .8rem; font-size:15px; border-radius:12px; background:var(--surface2); color:var(--ink); border:1px solid var(--line); font-family:inherit; }
        @media(min-width:640px) { .ad-search { width:auto; max-width:17rem; } }
        .ad-chip { padding:.36rem .7rem; border-radius:999px; background:var(--surface2); border:0; font-size:.75rem; font-weight:600; color:var(--muted); }
        .ad-chip.on { background:var(--brand); color:#fff; }

        .ad-badge-pill { display:inline-block; padding:.14rem .52rem; border-radius:999px; font-size:.7rem; font-weight:700; white-space:nowrap; }
        .ad-badge-pill.real_need { background:rgba(31,169,113,.15); color:var(--good); }
        .ad-badge-pill.tried_once { background:rgba(229,138,0,.15); color:var(--warn); }
        .ad-badge-pill.inactive { background:var(--surface2); color:var(--muted); }

        .ad-role-pill { display:inline-block; padding:.14rem .52rem; border-radius:999px; font-size:.7rem; font-weight:700; white-space:nowrap; }
        .ad-role-pill.admin { background:rgba(214,51,108,.14); color:var(--bad); }
        .ad-role-pill.teacher { background:rgba(229,138,0,.15); color:var(--warn); }
        .ad-role-pill.parent { background:rgba(31,169,113,.15); color:var(--good); }
        .ad-role-pill.student { background:var(--brand-soft); color:var(--brand); }

        .ad-modal-role-box {
            margin-top:.85rem; padding:.8rem .9rem; border-radius:14px;
            background:var(--surface2); border:1px solid var(--line);
            display:flex; flex-direction:column; gap:.75rem;
        }
        .ad-modal-role-top { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:.65rem; }
        .ad-modal-danger-row {
            display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:.65rem;
            padding-top:.65rem; border-top:1px solid var(--line);
        }
        .ad-btn-danger {
            height:2.05rem; padding:0 .8rem; border-radius:10px;
            border:1px solid rgba(214,51,108,.35); background:rgba(214,51,108,.12);
            color:var(--bad); font-size:.75rem; font-weight:700; white-space:nowrap;
        }
        .ad-btn-danger:hover { background:var(--bad); color:#fff; border-color:var(--bad); }
        .ad-role-seg {
            display:inline-flex; align-items:center; flex-wrap:wrap;
            padding:2px; border-radius:10px; background:var(--surface); border:1px solid var(--line);
        }
        .ad-role-btn {
            border:0; background:transparent; color:var(--muted);
            padding:.32rem .65rem; border-radius:8px; font-size:.74rem; font-weight:600; line-height:1.2; white-space:nowrap;
        }
        .ad-role-btn:hover { color:var(--ink); }
        .ad-role-btn.active { background:var(--brand); color:#fff; }
        .ad-role-btn.active.role-admin { background:var(--bad); color:#fff; }
        .ad-role-btn.active.role-teacher { background:var(--warn); color:#fff; }
        .ad-role-btn.active.role-parent { background:var(--good); color:#fff; }
        .ad-role-btn.active.role-student { background:var(--brand); color:#fff; }

        .ad-notice { background:rgba(31,169,113,.14); color:var(--good); border:1px solid rgba(31,169,113,.25); border-radius:12px; padding:.6rem .8rem; font-size:.78rem; font-weight:600; margin-top:.65rem; }
        .ad-warn-box { background:rgba(229,138,0,.14); color:var(--warn); border-radius:14px; padding:.8rem 1rem; font-size:.82rem; margin-bottom:1rem; line-height:1.5; }
        .ad-modal-bg { position:fixed; inset:0; background:rgba(10,13,29,.62); z-index:60; display:flex; align-items:flex-end; justify-content:center; padding:.5rem; }
        @media(min-width:640px) { .ad-modal-bg { align-items:center; padding:1rem; } }
        .ad-modal { width:100%; max-width:42rem; max-height:86vh; overflow-y:auto; background:var(--surface); border:1px solid var(--line); border-radius:20px; padding:1.15rem; }
        .ad-btn { height:2.1rem; padding:0 .85rem; border-radius:11px; border:1px solid var(--line); background:var(--surface2); color:var(--ink); font-size:.8rem; font-weight:600; }
    </style>

    <div class="ad-wrap">
        <header class="ad-top">
            <div>
                <h1 class="ad-title">სჭირდებათ თუ არა Vopi?</h1>
                <p class="ad-sub">
                    მარტივი დაკვირვება პროტოტიპზე ({{ $range }} დღის ჭრილში): აქცენტი დამატებულ დავალებებზე და აქტივობაზეა, უმოქმედო მომხმარებლები გამოყოფილია.
                    @if($since)
                        · მოვლენების ჩაწერა: <b>{{ $since->day }} {{ $months[$since->month - 1] }}</b>-დან.
                    @endif
                </p>
            </div>
            <div class="ad-top-actions">
                <div class="ad-seg">
                    @foreach([7, 14, 30] as $d)
                        <button type="button" wire:click="setRange({{ $d }})" class="{{ $range === $d ? 'on' : '' }}">{{ $d }} დღე</button>
                    @endforeach
                </div>
                <a href="/dashboard" class="ad-link">← განრიგი</a>
            </div>
        </header>

        @unless($hasEvents)
            <div class="ad-warn-box">
                <code>usage_events</code> ცხრილი ჯერ არ არის შექმნილი. გაუშვი <code>php artisan migrate</code>, რომ საიტზე შესვლები, AI-სთან მიმოწერა და მაღვიძარას პასუხებიც ჩაიწეროს.
            </div>
        @endunless

        <section class="ad-card ad-verdict {{ $verdictTone }}">
            <h2 class="ad-h">{{ $verdictTitle }}</h2>
            <p class="ad-explain" style="font-size:.86rem;color:var(--ink)">{{ $verdictText }}</p>
        </section>

        <section class="ad-sec ad-card ad-reg-banner">
            <div>
                <div class="ad-reg-kicker">სულ დარეგისტრირებული მომხმარებელი</div>
                <div class="ad-reg-big">{{ $summary['totalUsers'] }}</div>
                <p class="ad-reg-sub">მთლიანი რეგისტრაციები <code>users</code> ცხრილში და ახალი რეგისტრაციები ზრდადობით (დღეს → 7დ → 14დ → 30დ).</p>
            </div>
            <div class="ad-reg-periods">
                <div class="ad-reg-period">
                    <span>დღეს</span>
                    <b>+{{ $summary['signupsToday'] }}</b>
                </div>
                <div class="ad-reg-period {{ $range === 7 ? 'active-range' : '' }}">
                    <span>7 დღე</span>
                    <b>+{{ $summary['signups7d'] }}</b>
                </div>
                <div class="ad-reg-period {{ $range === 14 ? 'active-range' : '' }}">
                    <span>14 დღე</span>
                    <b>+{{ $range === 14 ? $summary['signupsRange'] : $summary['signups14d'] }}</b>
                </div>
                <div class="ad-reg-period {{ $range === 30 ? 'active-range' : '' }}">
                    <span>30 დღე</span>
                    <b>+{{ $summary['signups30d'] }}</b>
                </div>
            </div>
        </section>

        <div class="ad-grid ad-g4 ad-sec">
            <div class="ad-card ad-kpi">
                <span>რეალურად იყენებს ({{ $range }}დ)</span>
                <b class="{{ $summary['realNeedPct'] >= 35 ? 'good' : ($summary['realNeedPct'] >= 20 ? 'warn' : 'bad') }}">{{ $summary['realNeedPct'] }}% <span style="font-size:.92rem">({{ $summary['realNeedCount'] }}/{{ $summary['totalUsers'] }})</span></b>
                <p class="ad-explain">ვინც დაამატა დავალება, გამოიყენა AI, ან აქტიური იყო ბოლო {{ $range }} დღეში.</p>
            </div>

            <div class="ad-card ad-kpi">
                <span>დავალება დაამატა ({{ $range }}დ)</span>
                <b class="{{ $summary['activationPct'] >= 35 ? 'good' : 'warn' }}">{{ $summary['activationPct'] }}%</b>
                <p class="ad-explain">მომხმარებელთა წილი, ვინც დაამატა მინიმუმ 1 დავალება ბოლო {{ $range }} დღეში (სულ: {{ $summary['tasksTotal'] }}).</p>
            </div>

            <div class="ad-card ad-kpi">
                <span>2+ დღე აქტიური ({{ $range }}დ)</span>
                <b class="{{ $summary['returnPct'] >= 25 ? 'good' : 'warn' }}">{{ $summary['returnPct'] }}%</b>
                <p class="ad-explain">მინიმუმ 2 სხვადასხვა დღეს აქტიური მონაწილეები ბოლო {{ $range }} დღეში.</p>
            </div>

            <div class="ad-card ad-kpi">
                <span>დამატების ტემპი ({{ $range }}დ)</span>
                <b class="{{ $summary['completionPct'] >= 35 ? 'good' : 'warn' }}">{{ $summary['completionPct'] }}%</b>
                <p class="ad-explain">ახალი დამატებული დავალებები: <b>{{ $summary['tasksRange'] }}</b> (სულ ბაზაში: {{ $summary['tasksTotal'] }}; შესრულებული: {{ $summary['completedTasks'] }}).</p>
            </div>
        </div>

        <section class="ad-sec ad-card">
            <h2 class="ad-h">რომელი პაკეტი აარჩიეს ({{ $range }} დღე — უნიკალური მომხმარებლები)</h2>
            <p class="ad-explain">რამდენმა განსხვავებულმა მომხმარებელმა დააჭირა თითოეული პაკეტის არჩევის ღილაკს არჩეულ პერიოდში.</p>
            <div class="ad-plans-grid">
                <div class="ad-plan-box">
                    <span class="ad-plan-name">Vopi Basic (5.90 ₾)</span>
                    <span class="ad-plan-stat">
                        <span class="ad-plan-num">{{ $summary['planBasicUsers'] ?? 0 }}</span>
                        <span class="ad-plan-lbl">მომხმ.</span>
                    </span>
                </div>
                <div class="ad-plan-box featured">
                    <span class="ad-plan-name">Vopi Plus (11.90 ₾)</span>
                    <span class="ad-plan-stat">
                        <span class="ad-plan-num">{{ $summary['planPlusUsers'] ?? 0 }}</span>
                        <span class="ad-plan-lbl">მომხმ.</span>
                    </span>
                </div>
                <div class="ad-plan-box">
                    <span class="ad-plan-name">Vopi Pro (17.90 ₾)</span>
                    <span class="ad-plan-stat">
                        <span class="ad-plan-num">{{ $summary['planProUsers'] ?? 0 }}</span>
                        <span class="ad-plan-lbl">მომხმ.</span>
                    </span>
                </div>
            </div>
        </section>

        <div class="ad-grid ad-g2 ad-sec">
            <div class="ad-card">
                <h2 class="ad-h">რომელ ფუნქციას იყენებენ ყველაზე ხშირად?</h2>
                <p class="ad-explain">გაძლევს პასუხს, რის გამო იყენებენ საიტს: დავალებებისთვის, AI-სთვის, AI ანალიტიკისთვის, პაკეტებისთვის თუ მაღვიძარასთვის ({{ $range }} დღე vs სულ).</p>
                <div class="ad-scroll" style="margin-top:.7rem">
                    <table class="ad-table">
                        <thead>
                            <tr><th>მოქმედება</th><th class="n">{{ $range }} დღე</th><th class="n">სულ</th></tr>
                        </thead>
                        <tbody>
                            @foreach($features as $f)
                                <tr>
                                    <td>{{ $f['label'] }}</td>
                                    <td class="n"><b>{{ $f['inRange'] }}</b></td>
                                    <td class="n ad-email">{{ $f['total'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="ad-explain" style="margin-top:.75rem">
                    • მაღვიძარა/Push ჩართული აქვს მონაწილეთა <b>{{ $summary['pushPct'] }}%</b>-ს ·
                    • AI ანალიტიკით ({{ $range }}დ) ისარგებლა <b>{{ $summary['analyticsPct'] }}%</b>-მა ({{ $summary['analyticsUsersCount'] }}/{{ $summary['totalUsers'] }}) ·
                    • სასწავლო დღეები მითითებული აქვს <b>{{ $summary['schoolDaysPct'] }}%</b>-ს ·
                    • AI დავალებების წილი ({{ $range }}დ): <b>{{ $summary['aiSharePct'] }}%</b> ({{ $summary['aiMessages'] }} AI შეტყობინება) ·
                    • 4+ დღე აქტიური ({{ $range }}დ): <b>{{ $summary['habitPct'] }}%</b>.
                </p>
            </div>

            <div class="ad-card">
                <h2 class="ad-h">აქტიური მომხმარებლები დღეების მიხედვით ({{ $range }} დღე)</h2>
                <p class="ad-explain">დღეს: <b>{{ $summary['activeToday'] }}</b> · 7დ: <b>{{ $summary['active7d'] }}</b> · {{ $range }}დ: <b>{{ $summary['activeRange'] }}</b> · 30დ: <b>{{ $summary['active30d'] }}</b>.</p>
                {!! $bars(array_column($series, 'active'), $labelsDays, 'a') !!}
                <div class="ad-axis">
                    <span>{{ $labelsDays[0] ?? '' }}</span>
                    <span>{{ $labelsDays[count($labelsDays) - 1] ?? '' }}</span>
                </div>

                <h3 class="ad-h" style="margin-top:1.15rem">ახალი რეგისტრაციები დღეების მიხედვით ({{ $range }} დღე)</h3>
                <p class="ad-explain">დღეს: <b>+{{ $summary['signupsToday'] }}</b> · 7დ: <b>+{{ $summary['signups7d'] }}</b> · {{ $range }}დ: <b>+{{ $summary['signupsRange'] }}</b> · 30დ: <b>+{{ $summary['signups30d'] }}</b>.</p>
                {!! $bars(array_column($series, 'signups'), $labelsDays, 'b') !!}
                <div class="ad-axis">
                    <span>{{ $labelsDays[0] ?? '' }}</span>
                    <span>{{ $labelsDays[count($labelsDays) - 1] ?? '' }}</span>
                </div>

                <h3 class="ad-h" style="margin-top:1.15rem">დამატებული დავალებები დღეების მიხედვით ({{ $range }} დღე)</h3>
                <p class="ad-explain">დამატებული საქმეების დინამიკა დღეების მიხედვით.</p>
                {!! $bars(array_column($series, 'tasks'), $labelsDays, 'c') !!}
                <div class="ad-axis">
                    <span>{{ $labelsDays[0] ?? '' }}</span>
                    <span>{{ $labelsDays[count($labelsDays) - 1] ?? '' }}</span>
                </div>
            </div>
        </div>

        <section class="ad-sec ad-card">
            <h2 class="ad-h">თითოეული მონაწილე რას აკეთებს ({{ $range }} დღის ჭრილში)</h2>
            <p class="ad-explain">დააჭირე ადამიანს, რომ ნახო მისი ინფო, მოქმედებები, შეუცვალო როლი ან წაშალო მომხმარებელი.</p>

            @if (session()->has('role_status') && ! $inspected)
                <div class="ad-notice">{{ session('role_status') }}</div>
            @endif

            <div class="ad-filters" style="margin-top:.8rem">
                <input type="search" class="ad-search" wire:model.live.debounce.250ms="search" placeholder="მოძებნე სახელით ან მეილით...">
                @foreach([
                    'all' => 'ყველა',
                    'real_need' => 'რეალურად იყენებს',
                    'tried_once' => 'მხოლოდ მოსინჯა',
                    'inactive' => 'უმოქმედოა',
                ] as $key => $label)
                    <button type="button" wire:click="setFilter('{{ $key }}')" class="ad-chip {{ $filter === $key ? 'on' : '' }}">{{ $label }}</button>
                @endforeach
            </div>

            <div class="ad-filters">
                <span class="ad-email">დალაგება:</span>
                @foreach([
                    'need_score' => 'აქტიურობით',
                    'tasks' => 'დამატებულით',
                    'days' => 'დღეებით',
                    'last' => 'ბოლო ვიზიტით',
                    'done' => 'შესრულებულით',
                ] as $sKey => $sLabel)
                    <button type="button" wire:click="setSort('{{ $sKey }}')" class="ad-chip {{ $sort === $sKey ? 'on' : '' }}">{{ $sLabel }}</button>
                @endforeach
            </div>

            <div class="ad-scroll">
                <table class="ad-table ad-table-users">
                    <thead>
                        <tr>
                            <th>მონაწილე</th>
                            <th>როლი</th>
                            <th>შეფასება</th>
                            <th class="n">დამატებული</th>
                            <th class="n">შესრულდა</th>
                            <th class="n">აქტიური დღე</th>
                            <th>ბოლო აქტივობა</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows->take(100) as $r)
                            <tr class="clickable" wire:key="row-{{ $r['id'] }}" wire:click="selectUser({{ $r['id'] }})">
                                <td>
                                    <b>{{ $r['name'] }}</b>
                                    <div class="ad-email">{{ $r['email'] }}</div>
                                </td>
                                <td><span class="ad-role-pill {{ $r['role'] }}">{{ $r['role_label'] }}</span></td>
                                <td><span class="ad-badge-pill {{ $r['status_type'] }}">{{ $r['status_label'] }}</span></td>
                                <td class="n"><b>{{ $r['tasks'] }}</b></td>
                                <td class="n ad-email">{{ $r['done'] }}</td>
                                <td class="n">{{ $r['days'] }}</td>
                                <td>{{ $ago($r['last']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="ad-email">ამ ფილტრით მონაწილე არ მოიძებნა.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    @if($inspected)
        @php $inspectedRole = $inspected['user']->role ?: 'student'; @endphp
        <div class="ad-modal-bg" wire:click.self="selectUser(null)">
            <div class="ad-modal">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:1rem">
                    <div>
                        <h3 class="ad-h">{{ $inspected['user']->name }}</h3>
                        <p class="ad-explain">{{ $inspected['user']->email }}</p>
                    </div>
                    <button type="button" wire:click="selectUser(null)" class="ad-btn">დახურვა</button>
                </div>

                <div class="ad-modal-role-box">
                    <div class="ad-modal-role-top">
                        <div style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap">
                            <span class="ad-explain" style="margin:0">მიმდინარე როლი:</span>
                            <span class="ad-role-pill {{ $inspectedRole }}">{{ $roleLabels[$inspectedRole] ?? $inspectedRole }}</span>
                        </div>
                        <div class="ad-role-seg" role="group" aria-label="როლის შეცვლა">
                            @foreach($roleLabels as $roleKey => $roleTitle)
                                <button
                                    type="button"
                                    wire:key="modal-role-{{ $inspected['user']->id }}-{{ $roleKey }}"
                                    wire:click="updateRole({{ $inspected['user']->id }}, '{{ $roleKey }}')"
                                    class="ad-role-btn role-{{ $roleKey }} {{ $inspectedRole === $roleKey ? 'active' : '' }}"
                                >
                                    {{ $roleTitle }}
                                </button>
                            @endforeach
                        </div>
                    </div>

                    @if (! auth()->check() || auth()->id() !== $inspected['user']->id)
                        <div class="ad-modal-danger-row">
                            <span class="ad-explain" style="margin:0">ანგარიშისა და მისი დავალებების/რეპორტების სრული წაშლა:</span>
                            <button
                                type="button"
                                wire:key="modal-delete-{{ $inspected['user']->id }}"
                                wire:click="deleteUser({{ $inspected['user']->id }})"
                                wire:confirm="ნამდვილად წავშალოთ მომხმარებელი „{{ $inspected['user']->name }}“ და მისი ყველა მონაცემი?"
                                class="ad-btn-danger"
                            >
                                მომხმარებლის წაშლა
                            </button>
                        </div>
                    @endif
                </div>

                @if (session()->has('role_status'))
                    <div class="ad-notice">{{ session('role_status') }}</div>
                @endif

                <div style="margin-top:1rem">
                    <h4 class="ad-h" style="font-size:.9rem">რა მოქმედებები შეასრულა</h4>
                    @forelse($inspected['events'] as $ev)
                        <div style="padding:.45rem 0;border-bottom:1px solid var(--line);font-size:.8rem;display:flex;justify-content:space-between;gap:.5rem">
                            <span>{{ $eventNames[$ev->type] ?? $ev->type }}</span>
                            <span class="ad-email">{{ $ago($ev->at) }}</span>
                        </div>
                    @empty
                        <p class="ad-explain">მოვლენები ჯერ არ ჩაწერილა.</p>
                    @endforelse
                </div>
            </div>
        </div>
    @endif
</div>