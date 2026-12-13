<?php

namespace App\Livewire\Dashboard;

use App\Models\StudentProfile;
use App\Models\Task;
use App\Services\AiPlanner;
use App\Services\ScheduleService;
use App\Support\Usage;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithFileUploads;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class StudentDashboard extends Component
{
    use WithFileUploads;

    // კალენდარი: month | week | day
    public string $view = 'month';
    public string $cursor = '';

    // დავალების ფანჯარა (ქვემოდან ამოსული)
    public bool $sheetOpen = false;
    public ?int $editingId = null;
    public string $title = '';
    public string $description = '';
    public string $type = 'school_task';
    public string $date = '';
    public string $start = '16:00';
    public string $end = '16:45';
    public bool $ignoreConflicts = false;
    public array $conflictWarnings = [];

    // AI ჩატი
    public bool $isChatOpen = false;
    public string $aiMessage = '';
    public $photo = null;
    public string $photoThumb = '';
    public bool $pushEnabled = false;

    /** @var array<int, array{sender: string, text: string}> */
    public array $chatHistory = [];

    public function mount(): void
    {
        $this->cursor = now()->toDateString();

        $this->chatHistory[] = [
            'sender' => 'ai',
            'text' => 'გამარჯობა! მე ვარ შენი სასწავლო ასისტენტი. მომწერე ან ხმით მითხარი დავალება (მაგ: "მათემატიკა გვ. 45 №3"), ან ატვირთე შენი გრაფიკის ფოტო — დანარჩენს მე მივხედავ!',
        ];

        $this->pushEnabled = DB::table('push_subscriptions')->where('user_id', Auth::id())->exists();
    }

    public function toggleChat(): void
    {
        $this->isChatOpen = ! $this->isChatOpen;
    }

    // ------------------------------------------------------------ კალენდარის ნავიგაცია

    private function cur(): Carbon
    {
        try {
            return Carbon::parse($this->cursor)->startOfDay();
        } catch (\Throwable) {
            return now()->startOfDay();
        }
    }

    private function cleanDate(string $d): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : null;
    }

    public function setView(string $v): void
    {
        if (in_array($v, ['month', 'week', 'day'], true)) {
            $this->view = $v;
        }
    }

    public function openDay(string $date): void
    {
        if ($d = $this->cleanDate($date)) {
            $this->cursor = $d;
            $this->view = 'day';
        }
    }

    public function openWeek(string $date): void
    {
        if ($d = $this->cleanDate($date)) {
            $this->cursor = $d;
            $this->view = 'week';
        }
    }

    public function goToday(): void
    {
        $this->cursor = now()->toDateString();
    }

    public function step(int $dir): void
    {
        $dir = $dir >= 0 ? 1 : -1;
        $c = $this->cur();

        $c = match ($this->view) {
            'month' => $c->copy()->startOfMonth()->addMonthsNoOverflow($dir),
            'week' => $c->addWeeks($dir),
            default => $c->addDays($dir),
        };

        $this->cursor = $c->toDateString();
    }

    // ------------------------------------------------------------ დავალების ფანჯარა

    public function openNew(string $date, string $time = '16:00'): void
    {
        $d = $this->cleanDate($date) ?? now()->toDateString();
        if (! preg_match('/^\d{2}:\d{2}$/', $time)) {
            $time = '16:00';
        }

        $this->resetForm();

        $minutes = (int) (StudentProfile::where('user_id', Auth::id())->value('avg_minutes_per_subject') ?: 45);
        $start = Carbon::parse("$d $time");
        $end = $start->copy()->addMinutes($minutes);
        if (! $end->isSameDay($start)) {
            $end = $start->copy()->setTime(23, 59);
        }

        $this->date = $d;
        $this->start = $start->format('H:i');
        $this->end = $end->format('H:i');
        $this->sheetOpen = true;
    }

    public function editTask(int $taskId): void
    {
        $t = Task::where('user_id', Auth::id())->findOrFail($taskId);

        $this->resetForm();
        $this->editingId = $t->id;
        $this->title = $t->title;
        $this->description = (string) $t->description;
        $this->type = $t->type;
        $this->date = $t->start_time->toDateString();
        $this->start = $t->start_time->format('H:i');
        $this->end = $t->end_time->format('H:i');
        $this->sheetOpen = true;
    }

    public function closeSheet(): void
    {
        $this->resetForm();
    }

    public function saveTask(ScheduleService $schedule): void
    {
        $this->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'type' => 'required|in:school_task,tutor,activity,break',
            'date' => 'required|date_format:Y-m-d',
            'start' => 'required|date_format:H:i',
            'end' => 'required|date_format:H:i|after:start',
        ], [
            'title.required' => 'ჩაწერე საგანი ან დავალების სახელი.',
            'start.required' => 'მიუთითე დაწყების დრო.',
            'end.required' => 'მიუთითე დასრულების დრო.',
            'end.after' => 'დასრულება დაწყების შემდეგ უნდა იყოს.',
            '*.date_format' => 'არასწორი ფორმატი.',
        ]);

        $start = Carbon::parse("{$this->date} {$this->start}");
        $end = Carbon::parse("{$this->date} {$this->end}");

        if (! $this->ignoreConflicts) {
            $this->conflictWarnings = $schedule->conflicts(Auth::user(), $start, $end, $this->type, $this->editingId, false);
            if ($this->conflictWarnings) {
                return;
            }
        }

        $data = [
            'title' => $this->title,
            'description' => $this->description ?: null,
            'type' => $this->type,
            'start_time' => $start,
            'end_time' => $end,
        ];

        if ($this->editingId) {
            $data += ['notified_at' => null, 'start_notified_at' => null, 'notify_count' => 0];
            Task::where('user_id', Auth::id())->findOrFail($this->editingId)->update($data);
        } else {
            Task::create($data + ['user_id' => Auth::id(), 'is_completed' => false]);
            Usage::log('task_manual');
        }

        $this->resetForm();
    }

    public function confirmConflict(ScheduleService $schedule): void
    {
        $this->ignoreConflicts = true;
        $this->saveTask($schedule);
    }

    /** მაღვიძარას პასუხი: შევასრულე / ვერ შევასრულე */
    public function resolveAlarm(int $taskId, bool $done): void
    {
        $task = Task::where('id', $taskId)->where('user_id', Auth::id())->first();
        if (! $task) {
            return;
        }
        $task->forceFill(['is_completed' => $done, 'notify_count' => 99])->save();
        Usage::log($done ? 'alarm_done' : 'alarm_notdone');
        if ($done) {
            Usage::log('task_done');
        }
    }

    public function deleteTask(int $taskId): void
    {
        Task::where('user_id', Auth::id())->where('id', $taskId)->delete();
        $this->resetForm();
    }

    public function toggleTaskCompletion(int $taskId): void
    {
        $task = Task::where('user_id', Auth::id())->findOrFail($taskId);
        $task->update(['is_completed' => ! $task->is_completed]);
        if ($task->is_completed) {
            Usage::log('task_done');
        }
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset(['title', 'description', 'date', 'editingId', 'ignoreConflicts', 'conflictWarnings', 'sheetOpen']);
        $this->type = 'school_task';
        $this->start = '16:00';
        $this->end = '16:45';
        $this->resetErrorBag();
    }

    // ------------------------------------------------------------ Push

    public function savePushSubscription(array $subscription): void
    {
        if (empty($subscription['endpoint']) || empty($subscription['keys']['p256dh']) || empty($subscription['keys']['auth'])) {
            $this->dispatch('push-test-result', message: 'გამოწერა არასრულია (გასაღებები არ მოვიდა). გამორთე და ხელახლა ჩართე გადამრთველი.');
            return;
        }

        DB::table('push_subscriptions')->updateOrInsert(
            ['user_id' => Auth::id(), 'endpoint' => $subscription['endpoint']],
            [
                'public_key' => $subscription['keys']['p256dh'] ?? null,
                'auth_token' => $subscription['keys']['auth'] ?? null,
                'content_encoding' => 'aes128gcm',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
        $this->pushEnabled = true;
        Usage::log('push_on');
    }

    public function sendTestPush(): void
    {
        $subs = DB::table('push_subscriptions')->where('user_id', Auth::id())->get();
        $public = trim((string) config('services.vapid.public'), " \t\n\r\"'");
        $private = trim((string) config('services.vapid.private'), " \t\n\r\"'");

        if ($subs->isEmpty()) {
            $msg = 'ამ ანგარიშზე გამოწერა შენახული არ არის. ჯერ ჩართე შეხსენებების გადამრთველი.';
        } elseif (! preg_match('/^[A-Za-z0-9_-]{86,88}$/', $public)) {
            $msg = 'სერვერზე VAPID_PUBLIC_KEY არასწორია (უნდა იყოს ~87 ლათინური სიმბოლო, ბრჭყალების და ჰარების გარეშე). ახლა სიგრძეა: ' . strlen($public);
        } elseif (! preg_match('/^[A-Za-z0-9_-]{42,44}$/', $private)) {
            $msg = 'სერვერზე VAPID_PRIVATE_KEY არასწორია (უნდა იყოს ~43 ლათინური სიმბოლო, მხოლოდ გასაღები, "VAPID_PRIVATE_KEY=" წინსართის, ბრჭყალების და ჰარების გარეშე). ახლა სიგრძეა: ' . strlen($private);
        } elseif (! $public || ! $private) {
            $msg = 'სერვერზე VAPID გასაღებები არ არის კონფიგურირებული (public/private).';
        } else {
            try {
                $webPush = new WebPush(['VAPID' => [
                    'subject' => config('services.vapid.subject') ?: config('app.url'),
                    'publicKey' => $public,
                    'privateKey' => $private,
                ]], ['TTL' => 300, 'urgency' => 'high']);

                $payload = json_encode([
                    'title' => 'ტესტი: შეტყობინებები მუშაობს',
                    'body' => "დაიწყო · " . now()->format('H:i') . "\nთუ ამას ხედავ, მაღვიძარაც მოვა.",
                    'url' => '/dashboard',
                    'tag' => 'push-test',
                ], JSON_UNESCAPED_UNICODE);

                $ok = 0;
                $errors = [];
                foreach ($subs as $s) {
                    $bad = fn ($v, $len) => ! $v || strlen((string) base64_decode(strtr($v, '-_', '+/'))) !== $len;
                    if ($bad($s->public_key, 65) || $bad($s->auth_token, 16)) {
                        DB::table('push_subscriptions')->where('id', $s->id ?? 0)->orWhere('endpoint', $s->endpoint)->delete();
                        $errors[] = 'ერთ მოწყობილობას გამოწერის გასაღებები არასწორი ჰქონდა და წაიშალა. გამორთე და ხელახლა ჩართე გადამრთველი ამ მოწყობილობაზე';
                        continue;
                    }
                    try {
                        $webPush->queueNotification(Subscription::create([
                            'endpoint' => $s->endpoint,
                            'publicKey' => $s->public_key,
                            'authToken' => $s->auth_token,
                            'contentEncoding' => $s->content_encoding ?: 'aes128gcm',
                        ]), $payload);
                        foreach ($webPush->flush() as $report) {
                            if ($report->isSuccess()) {
                                $ok++;
                            } else {
                                $errors[] = $report->getReason();
                                if ($report->isSubscriptionExpired()) {
                                    DB::table('push_subscriptions')->where('endpoint', $report->getEndpoint())->delete();
                                }
                            }
                        }
                    } catch (\Throwable $e) {
                        $errors[] = 'სერვერი: ' . class_basename($e) . ': ' . mb_substr($e->getMessage(), 0, 160) . ' [' . basename($e->getFile()) . ':' . $e->getLine() . ']';
                    }
                }

                $msg = $ok > 0
                    ? "გაიგზავნა {$ok} მოწყობილობაზე. რამდენიმე წამში უნდა მოვიდეს."
                    : 'ვერ გაიგზავნა: ' . implode(' | ', array_unique($errors)) . ' (თუ გამოწერა ამოიწურა, გამორთე და ხელახლა ჩართე გადამრთველი)';
            } catch (\Throwable $e) {
                $msg = 'სერვერის შეცდომა: ' . class_basename($e) . ': ' . $e->getMessage() . ' [' . basename($e->getFile()) . ':' . $e->getLine() . ']';
            }
        }

        $this->dispatch('push-test-result', message: $msg);
    }

    public function deletePushSubscription(?string $endpoint = null): void
    {
        $q = DB::table('push_subscriptions')->where('user_id', Auth::id());
        if ($endpoint) {
            $q->where('endpoint', $endpoint);
        }
        $q->delete();
        $this->pushEnabled = false;
    }

    // ------------------------------------------------------------ AI

    public function sendMessageToAi(AiPlanner $planner): void
    {
        $text = trim($this->aiMessage);
        $hasPhoto = $this->photo !== null;

        if ($text === '' && ! $hasPhoto) {
            return;
        }

        $this->validate([
            'aiMessage' => 'nullable|string|max:2000',
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:8192',
        ]);

        $imageUri = null;
        $thumb = null;
        if ($hasPhoto) {
            $thumb = $this->validThumb($this->photoThumb) ?? $this->makeThumbnail($this->photo->getRealPath());
            $imageUri = 'data:' . $this->photo->getMimeType() . ';base64,' . base64_encode(file_get_contents($this->photo->getRealPath()));
            $this->photo->delete();
            $this->photo = null;
        }
        $this->photoThumb = '';

        $shown = $text !== '' ? $text : 'გავაგზავნე გრაფიკის ფოტო';
        $this->chatHistory[] = ['sender' => 'user', 'text' => $shown, 'image' => $thumb];
        $this->aiMessage = '';

        if (! config('services.openrouter.key')) {
            $this->chatHistory[] = ['sender' => 'ai', 'text' => 'AI სერვისი ამჟამად მიუწვდომელია (კონფიგურაციის ხარვეზი).'];
            return;
        }

        $history = $this->chatHistory;
        if ($hasPhoto) {
            $history[array_key_last($history)]['text'] = $text !== ''
                ? $text
                : 'ამოიკითხე ამ ფოტოზე დაწერილი დავალებები და ჩამიწერე განრიგში.';
        }

        Usage::log('ai_message', null, ['photo' => $hasPhoto]);

        try {
            $reply = $planner->chat(Auth::user(), $history, $imageUri);
        } catch (\Throwable $e) {
            logger()->error('AI exception: ' . $e->getMessage());
            $reply = 'ბოდიში, კავშირის დროს შეფერხებაა. სცადე თავიდან.';
        }

        $this->chatHistory[] = ['sender' => 'ai', 'text' => $reply];
    }

    public function removePhoto(): void
    {
        if ($this->photo) {
            $this->photo->delete();
        }
        $this->photo = null;
        $this->photoThumb = '';
    }

    private function validThumb(string $uri): ?string
    {
        return strlen($uri) <= 80000 && preg_match('#^data:image/jpeg;base64,[A-Za-z0-9+/=]+$#', $uri) ? $uri : null;
    }

    private function makeThumbnail(string $path, int $max = 240): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }
        $img = @imagecreatefromstring((string) file_get_contents($path));
        if (! $img) {
            return null;
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, $max / max($w, $h));
        $tw = max(1, (int) round($w * $scale));
        $th = max(1, (int) round($h * $scale));

        $out = imagecreatetruecolor($tw, $th);
        imagecopyresampled($out, $img, 0, 0, 0, 0, $tw, $th, $w, $h);

        ob_start();
        imagejpeg($out, null, 72);
        $data = (string) ob_get_clean();
        imagedestroy($img);
        imagedestroy($out);

        return 'data:image/jpeg;base64,' . base64_encode($data);
    }

    // ------------------------------------------------------------ მონაცემები ხედისთვის

    private function mins(Carbon $c, Carbon $day): int
    {
        return $c->isSameDay($day) ? $c->hour * 60 + $c->minute : 1440;
    }

    private function layoutLanes(array $items): array
    {
        usort($items, fn ($a, $b) => $a['sm'] <=> $b['sm']);

        $groups = [];
        $cur = [];
        $curEnd = -1;
        foreach ($items as $it) {
            if ($cur && $it['sm'] >= $curEnd) {
                $groups[] = $cur;
                $cur = [];
                $curEnd = -1;
            }
            $cur[] = $it;
            $curEnd = max($curEnd, $it['em']);
        }
        if ($cur) {
            $groups[] = $cur;
        }

        $out = [];
        foreach ($groups as $g) {
            $laneEnds = [];
            foreach ($g as $k => $it) {
                $lane = null;
                foreach ($laneEnds as $i => $e) {
                    if ($e <= $it['sm']) {
                        $lane = $i;
                        break;
                    }
                }
                if ($lane === null) {
                    $lane = count($laneEnds);
                }
                $laneEnds[$lane] = $it['em'];
                $g[$k]['lane'] = $lane;
            }
            foreach ($g as $it) {
                $it['lanes'] = count($laneEnds);
                $out[] = $it;
            }
        }

        return $out;
    }

    public function render(ScheduleService $schedule)
    {
        $user = Auth::user();
        $profile = StudentProfile::where('user_id', $user->id)->first();
        $cur = $this->cur();

        [$from, $to] = match ($this->view) {
            'month' => [
                $cur->copy()->startOfMonth()->startOfWeek(Carbon::MONDAY),
                $cur->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY),
            ],
            'week' => [$cur->copy()->startOfWeek(Carbon::MONDAY), $cur->copy()->startOfWeek(Carbon::MONDAY)->addDays(6)->endOfDay()],
            default => [$cur->copy(), $cur->copy()->endOfDay()],
        };

        $tasks = Task::where('user_id', $user->id)
            ->whereBetween('start_time', [$from, $to])
            ->orderBy('start_time')->get();

        $tasksBy = $tasks->groupBy(fn ($t) => $t->start_time->toDateString());
        $blocksBy = $this->view === 'month'
            ? collect()
            : collect($schedule->blocks($user, $from, $to))->groupBy(fn ($b) => $b['start']->toDateString());

        $month = [];
        $week = [];
        $day = [];

        if ($this->view === 'month') {
            $limit = max(30, (int) ($profile->avg_study_hours_per_day ?? 2) * 60);
            $i = 0;
            for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
                $k = $d->toDateString();
                $dt = $tasksBy->get($k, collect());
                $study = (int) round($dt->where('type', 'school_task')->sum(fn ($t) => abs($t->start_time->diffInMinutes($t->end_time))));

                $month[intdiv($i, 7)][] = [
                    'key' => $k,
                    'num' => $d->day,
                    'inMonth' => $d->month === $cur->month,
                    'today' => $d->isToday(),
                    'tasks' => $dt->take(40)->values(),
                    'count' => $dt->count(),
                    'done' => $dt->where('is_completed', true)->count(),
                    'load' => min(100, (int) round($study / $limit * 100)),
                    'over' => $study > $limit,
                ];
                $i++;
            }
        } elseif ($this->view === 'week') {
            $wStart = 6 * 60;
            $span = 18 * 60;

            for ($i = 0; $i < 7; $i++) {
                $d = $from->copy()->addDays($i);
                $k = $d->toDateString();
                $segs = [];

                $push = function (string $kind, string $label, int $sm, int $em, bool $done) use (&$segs, $wStart, $span) {
                    $l = max(0, ($sm - $wStart) / $span * 100);
                    $r = min(100, ($em - $wStart) / $span * 100);
                    if ($r - $l > 0.4) {
                        $segs[] = ['kind' => $kind, 'label' => $label, 'left' => round($l, 2), 'width' => round($r - $l, 2), 'done' => $done];
                    }
                };

                foreach ($blocksBy->get($k, []) as $b) {
                    $push($b['kind'], $b['label'], $b['start']->hour * 60 + $b['start']->minute, $this->mins($b['end'], $d), false);
                }
                foreach ($tasksBy->get($k, collect()) as $t) {
                    $push($t->type === 'school_task' ? 'task' : $t->type, $t->title, $t->start_time->hour * 60 + $t->start_time->minute, $this->mins($t->end_time, $d), (bool) $t->is_completed);
                }

                $dt = $tasksBy->get($k, collect());
                $week[] = [
                    'key' => $k, 'date' => $d, 'today' => $d->isToday(), 'segs' => $segs,
                    'count' => $dt->count(), 'done' => $dt->where('is_completed', true)->count(),
                ];
            }
        } else {
            $k = $cur->toDateString();
            $events = [];
            $bands = [];
            $hStart = 6;
            $hEnd = 24;

            foreach ($blocksBy->get($k, []) as $b) {
                $sm = $b['start']->hour * 60 + $b['start']->minute;
                $em = $this->mins($b['end'], $cur);
                $bands[] = ['kind' => $b['kind'], 'label' => $b['label'], 'sm' => $sm, 'em' => $em];
                $hStart = min($hStart, intdiv($sm, 60));
                $hEnd = max($hEnd, (int) ceil($em / 60));
            }
            foreach ($tasksBy->get($k, collect()) as $t) {
                $sm = $t->start_time->hour * 60 + $t->start_time->minute;
                $em = $this->mins($t->end_time, $cur);
                $events[] = ['task' => $t, 'sm' => $sm, 'em' => max($em, $sm + 15)];
                $hStart = min($hStart, intdiv($sm, 60));
                $hEnd = max($hEnd, (int) ceil($em / 60));
            }

            $hStart = max(0, $hStart);
            $hEnd = min(24, max($hEnd, $hStart + 1));

            $events = $this->layoutLanes($events);
            $nowTop = null;
            if ($cur->isToday()) {
                $nm = now()->hour * 60 + now()->minute;
                if ($nm >= $hStart * 60 && $nm <= $hEnd * 60) {
                    $nowTop = round(($nm - $hStart * 60) / 60, 3);
                }
            }

            $day = ['hStart' => $hStart, 'hEnd' => $hEnd, 'events' => $events, 'bands' => $bands, 'nowTop' => $nowTop, 'key' => $k];
        }

        $todayTasks = Task::where('user_id', $user->id)
            ->whereBetween('start_time', [now()->startOfDay(), now()->endOfDay()])->get();

        $shortMonths = ['იან','თებ','მარ','აპრ','მაი','ივნ','ივლ','აგვ','სექ','ოქტ','ნოე','დეკ'];

        $upcomingTasks = Task::where('user_id', $user->id)
            ->where('is_completed', false)
            ->where('end_time', '>=', now())
            ->orderBy('start_time')
            ->limit(25)
            ->get()
            ->map(fn ($t) => [
                'id' => $t->id,
                'title' => $t->title,
                'description' => $t->description,
                'type' => $t->type,
                'kind' => match ($t->type) {
                    'tutor' => 'tutor',
                    'activity' => 'activity',
                    'break' => 'break',
                    default => 'task',
                },
                'start' => $t->start_time->toIso8601String(),
                'end' => $t->end_time->toIso8601String(),
                'timeLabel' => ($t->start_time->isToday()
                        ? 'დღეს '
                        : ($t->start_time->isTomorrow()
                            ? 'ხვალ '
                            : $t->start_time->day . ' ' . $shortMonths[$t->start_time->month - 1] . ' '))
                    . $t->start_time->format('H:i') . '–' . $t->end_time->format('H:i'),
            ])->values();

        $nh = now()->hour + 1;
        $defaultTime = $nh >= 6 && $nh <= 21 ? sprintf('%02d:00', $nh) : '16:00';

        $alarms = Task::where('user_id', Auth::id())
            ->where('is_completed', false)
            ->where('notify_count', '<', 99)
            ->where('end_time', '>=', now()->subHours(6))
            ->where('end_time', '<=', now()->addDay()->endOfDay())
            ->orderBy('end_time')
            ->limit(40)
            ->get()
            ->map(fn ($t) => [
                'id' => $t->id,
                'title' => $t->title,
                'description' => $t->description,
                'start' => $t->start_time->toIso8601String(),
                'end' => $t->end_time->toIso8601String(),
            ])->values();

        return view('livewire.dashboard.student-dashboard', [
            'alarms' => $alarms,
            'cur' => $cur,
            'from' => $from,
            'to' => $to,
            'month' => $month,
            'week' => $week,
            'day' => $day,
            'upcomingTasks' => $upcomingTasks,
            'todayTotal' => $todayTasks->count(),
            'todayDone' => $todayTasks->where('is_completed', true)->count(),
            'profile' => $profile,
            'firstName' => explode(' ', trim($user->name))[0] ?? '',
            'addDate' => $this->view === 'day' ? $cur->toDateString() : now()->toDateString(),
            'defaultTime' => $defaultTime,
        ])->layout('layouts.app');
    }
}
