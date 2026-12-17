<?php

namespace App\Services;

use App\Models\Task;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AiAnalyticsService
{
    private const DAYS_SHORT = [
        1 => 'ორშ', 2 => 'სამ', 3 => 'ოთხ', 4 => 'ხუთ',
        5 => 'პარ', 6 => 'შაბ', 7 => 'კვი',
    ];

    private const DAYS_FULL = [
        1 => 'ორშაბათი', 2 => 'სამშაბათი', 3 => 'ოთხშაბათი', 4 => 'ხუთშაბათი',
        5 => 'პარასკევი', 6 => 'შაბათი', 7 => 'კვირა',
    ];

    private const GROQ_FALLBACK_MODELS = [
        'openai/gpt-oss-120b',
        'openai/gpt-oss-20b',
        'qwen/qwen3.8-27b',
    ];

    public function gatherUserAnalytics(int $userId): array
    {
        $now = Carbon::now();

        $tasks = Task::query()
            ->where('user_id', $userId)
            ->select(['id', 'title', 'type', 'start_time', 'end_time', 'is_completed'])
            ->orderBy('start_time')
            ->get();

        $total = $tasks->count();
        $completed = $tasks->where('is_completed', true)->count();
        $overdue = $tasks->where('is_completed', false)
            ->filter(fn ($t) => $t->end_time && Carbon::parse($t->end_time)->lt($now))
            ->count();
        $overallRate = $total > 0 ? (int) round(($completed / $total) * 100) : 0;

        $weekDays = [];
        $activeDaysCount = 0;
        for ($i = 6; $i >= 0; $i--) {
            $d = $now->copy()->subDays($i);
            $dayTasks = $tasks->filter(function ($t) use ($d) {
                if (! $t->start_time) {
                    return false;
                }
                return Carbon::parse($t->start_time)->isSameDay($d);
            });

            $dTot = $dayTasks->count();
            $dDone = $dayTasks->where('is_completed', true)->count();
            $dRate = $dTot > 0 ? (int) round(($dDone / $dTot) * 100) : 0;

            if ($dDone > 0) {
                $activeDaysCount++;
            }

            $status = 'empty';
            if ($dTot > 0 && $dDone === $dTot) {
                $status = 'full';
            } elseif ($dDone > 0) {
                $status = 'partial';
            } elseif ($dTot > 0) {
                $status = 'missed';
            }

            $weekDays[] = [
                'day' => self::DAYS_SHORT[$d->dayOfWeekIso] ?? '',
                'date' => $d->format('d.m'),
                'is_today' => $i === 0,
                'total' => $dTot,
                'done' => $dDone,
                'rate' => $dRate,
                'status' => $status,
            ];
        }

        $subjects = $tasks
            ->filter(fn ($t) => ($t->type ?? '') !== 'break')
            ->groupBy(fn ($t) => trim((string) $t->title) ?: 'სხვა საქმე')
            ->map(function ($group, $title) use ($now) {
                $tot = $group->count();
                $done = $group->where('is_completed', true)->count();
                $missed = $group->where('is_completed', false)
                    ->filter(fn ($t) => $t->end_time && Carbon::parse($t->end_time)->lt($now))
                    ->count();
                $rate = $tot > 0 ? (int) round(($done / $tot) * 100) : 0;

                return [
                    'title' => $title,
                    'total' => $tot,
                    'done' => $done,
                    'missed' => $missed,
                    'rate' => $rate,
                    'level' => $rate >= 70 ? 'good' : ($rate >= 40 ? 'mid' : 'low'),
                ];
            })
            ->sortByDesc('total')
            ->values()
            ->take(6)
            ->all();

        $bestDay = collect(range(1, 7))
            ->map(function ($dow) use ($tasks) {
                $g = $tasks->filter(function ($t) use ($dow) {
                    if (! $t->start_time) {
                        return false;
                    }
                    return Carbon::parse($t->start_time)->dayOfWeekIso === $dow;
                });
                $tot = $g->count();
                $done = $g->where('is_completed', true)->count();

                return [
                    'day' => self::DAYS_FULL[$dow],
                    'total' => $tot,
                    'done' => $done,
                    'rate' => $tot > 0 ? (int) round(($done / $tot) * 100) : 0,
                ];
            })
            ->filter(fn ($d) => $d['total'] > 0)
            ->sortByDesc('rate')
            ->first();

        $tutorSubjects = Schema::hasTable('tutors')
            ? DB::table('tutors')
                ->when(Schema::hasColumn('tutors', 'user_id'), fn ($q) => $q->where('user_id', $userId))
                ->pluck('subject')
                ->filter()
                ->countBy()
                ->sortDesc()
                ->keys()
                ->take(6)
                ->values()
                ->all()
            : [];

        $activityNames = Schema::hasTable('extracurricular_activities')
            ? DB::table('extracurricular_activities')
                ->when(Schema::hasColumn('extracurricular_activities', 'user_id'), fn ($q) => $q->where('user_id', $userId))
                ->pluck('name')
                ->filter()
                ->countBy()
                ->sortDesc()
                ->keys()
                ->take(6)
                ->values()
                ->all()
            : [];

        return [
            'totals' => [
                'all' => $total,
                'completed' => $completed,
                'overdue' => $overdue,
                'rate' => $overallRate,
                'active_days_7' => $activeDaysCount,
            ],
            'week_days' => $weekDays,
            'subjects' => $subjects,
            'best_day' => $bestDay,
            'popular_tutor_subjects' => $tutorSubjects,
            'popular_activities' => $activityNames,
        ];
    }

    public function generateAiReport(array $data): array
    {
        if (empty($data)) {
            return $this->buildFallbackReport([]);
        }

        $systemPrompt = <<<'PROMPT'
შენ ხარ მოსწავლის პირადი სასწავლო და ორგანიზებულობის მრჩეველი Vopi-ში.
შენი კონტექსტია მოსწავლის მიმდინარე შედეგები, დავალებების შესრულება, საგნების პროგრესი, კვირის დინამიკა და დატვირთვა.
შენი ამოცანაა, ამ შედეგებიდან და მონაცემებიდან გამომდინარე შეაფასო რა მდგომარეობაა და მისცე მოსწავლეს ("შენ") პრაქტიკული რჩევები, თუ როგორ განავითაროს თავისი შედეგი და უკეთესად ორგანიზებული იყოს.

მკაცრი წესები:
- ელაპარაკე მხოლოდ მომხმარებელს ("შენ", "შენი") — არა როგორც ადმინს ან სისტემურ ზედამხედველს.
- დაეყრდენი მხოლოდ მოწოდებულ შედეგებსა და მონაცემებს (დავალებების რაოდენობა, შესრულებული/ჩარჩენილი, საგნები, დღეების აქტივობა). არ გამოიგონო პირადი ფაქტები ან სახელები.
- არ ახსენო „წუთები“ (მაგ. „5 წთ“, „45 წთ“) ან „სთ“.
- გამოიყენე ბუნებრივი, მკაფიო, მეგობრული ქართული.

დააბრუნე მხოლოდ ვალიდური JSON ზუსტად ამ სტრუქტურით:
{
  "headline": "მოკლე სათაური შენი შედეგების კონტექსტზე (მაქს 8-10 სიტყვა)",
  "summary": "2-3 წინადადება პირდაპირ შენს შედეგებზე დაყრდნობით — რა ჩანს შენს მონაცემებში და რა გაძლიერებს შედეგსა და ორგანიზებულობაში",
  "tips": [
    {
      "badge": "პრიორიტეტი",
      "title": "მოკლე რჩევის სათაური 1",
      "text": "კონკრეტული რჩევა ("შენ..."), როგორ შეარჩიო მთავარი საქმეები და მიხედო ყველაზე დაბალი შედეგის ან ჩარჩენილ საგნებს/დავალებებს"
    },
    {
      "badge": "რიტმი",
      "title": "მოკლე რჩევის სათაური 2",
      "text": "კონკრეტული რჩევა ("შენ..."), როგორ ააწყო სტაბილური ყოველდღიური რიტმი შენი აქტიურობის მიხედვით"
    },
    {
      "badge": "ორგანიზება",
      "title": "მოკლე რჩევის სათაური 3",
      "text": "კონკრეტული რჩევა ("შენ..."), როგორ გადაანაწილო დავალებები ისე, რომ არ გადაიტვირთოს და არ დაგროვდეს"
    }
  ]
}
PROMPT;

        $userContent = json_encode($data, JSON_UNESCAPED_UNICODE);

        $openRouterKey = trim((string) (config('services.openrouter.key') ?? env('OPENROUTER_API_KEY', '')));
        $openRouterModel = trim((string) (config('services.openrouter.model') ?? env('OPENROUTER_MODEL', 'openai/gpt-4o-mini')));

        if ($openRouterKey !== '') {
            try {
                $response = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $openRouterKey,
                    'HTTP-Referer' => config('app.url', 'http://localhost'),
                    'X-Title' => 'Vopi Coach',
                ])->timeout(25)->post('https://openrouter.ai/api/v1/chat/completions', [
                    'model' => $openRouterModel,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => $userContent],
                    ],
                ]);

                if ($response->successful()) {
                    $decoded = $this->parseReportJson((string) data_get($response->json(), 'choices.0.message.content', ''));
                    if ($decoded !== null) {
                        $decoded['source'] = 'ai';
                        return $decoded;
                    }
                } else {
                    Log::warning('OpenRouter analytics failed', [
                        'status' => $response->status(),
                        'body' => $response->body(),
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('AI analytics failed: ' . $e->getMessage());
            }
        }

        if ($groqReport = $this->requestGroqReport($systemPrompt, $userContent)) {
            $groqReport['source'] = 'ai';
            return $groqReport;
        }

        return $this->buildFallbackReport($data);
    }

    private function requestGroqReport(string $systemPrompt, string $userContent): ?array
    {
        $groqKey = trim((string) (config('services.groq.key') ?? env('GROQ_API_KEY', '')));
        if ($groqKey === '') {
            return null;
        }

        $models = [];
        $configured = trim((string) (config('services.groq.model') ?? env('GROQ_MODEL', '')));
        if ($configured !== '') {
            $models[] = $configured;
        }
        foreach (self::GROQ_FALLBACK_MODELS as $model) {
            if (! in_array($model, $models, true)) {
                $models[] = $model;
            }
        }

        foreach ($models as $model) {
            try {
                $response = Http::withToken($groqKey)
                    ->timeout(20)
                    ->retry(0)
                    ->post('https://api.groq.com/openai/v1/chat/completions', [
                        'model' => $model,
                        'temperature' => 0.2,
                        'response_format' => ['type' => 'json_object'],
                        'messages' => [
                            ['role' => 'system', 'content' => $systemPrompt],
                            ['role' => 'user', 'content' => $userContent],
                        ],
                    ]);

                if ($response->successful()) {
                    $decoded = $this->parseReportJson((string) data_get($response->json(), 'choices.0.message.content', ''));
                    if ($decoded !== null) {
                        return $decoded;
                    }
                } else {
                    Log::warning('Groq analytics model fallback', [
                        'model' => $model,
                        'status' => $response->status(),
                        'body' => $response->body(),
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('Groq analytics exception', [
                    'model' => $model,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return null;
    }

    private function parseReportJson(string $content): ?array
    {
        $trimmed = trim($content);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/\{.*\}/su', $trimmed, $m)) {
            $trimmed = $m[0];
        }

        $decoded = json_decode($trimmed, true);

        if (is_array($decoded) && ! empty($decoded['summary']) && ! empty($decoded['tips'])) {
            return $decoded;
        }

        return null;
    }

    public function buildFallbackReport(array $data): array
    {
        $totals = $data['totals'] ?? ['all' => 0, 'completed' => 0, 'overdue' => 0, 'rate' => 0, 'active_days_7' => 0];
        $subjects = collect($data['subjects'] ?? []);
        $bestDay = $data['best_day'] ?? null;

        $all = (int) ($totals['all'] ?? 0);
        $done = (int) ($totals['completed'] ?? 0);
        $overdue = (int) ($totals['overdue'] ?? 0);
        $rate = (int) ($totals['rate'] ?? 0);

        $weakest = $subjects->sortBy('rate')->first();
        $strongest = $subjects->sortByDesc('rate')->first();

        if ($all === 0) {
            $headline = 'დაიწყე შენი შედეგების აწყობა პირველი ნაბიჯებით';
            $summary = 'შენს მონაცემებში ჯერ დავალებები არ ჩანს. ჩაწერე შენი დღევანდელი საქმეები და საგნები, რომ ნათლად დაინახო რა სრულდება და უკეთ გადაანაწილო დრო.';
        } elseif ($rate >= 70) {
            $headline = 'კარგი შედეგი გაქვს — გააძლიერე ტემპი და ორგანიზებულობა';
            $summary = "შენი შესრულების მაჩვენებელი {$rate}%-ია ({$done}/{$all})" . ($strongest ? ", ყველაზე კარგად კი „{$strongest['title']}“ მიდის ({$strongest['rate']}%)" : '') . ". ეს შედეგი აჩვენებს, რომ სწორ გზაზე ხარ — ახლა მთავარია ეს ტემპი შეინარჩუნო და ის საქმეებიც ბოლომდე მიიყვანო, რომლებიც ჯერ დასრულებული არ არის.";
        } else {
            $headline = 'შედეგი გასაზრდელია — გაამარტივე დღის გეგმა და რიტმი';
            $summary = "შენი მიმდინარე შესრულება {$rate}%-ია ({$done}/{$all})" . ($weakest ? ", ყველაზე მეტად კი „{$weakest['title']}“ ჩანს შეუსრულებელი ({$weakest['done']}/{$weakest['total']})" : '') . ". ეს მონაცემები მიუთითებს, რომ საქმეების დაგროვება ან ბევრი რამის ერთდროულად აღება გაფერხებს — უკეთესია დღეში 1-2 მთავარ მიზანზე ფოკუსირდე.";
        }

        $tips = [
            [
                'badge' => 'პრიორიტეტი',
                'title' => $weakest ? "პირველ რიგში მიხედე „{$weakest['title']}“-ს" : 'გამოყავი 1-2 მთავარი საქმე დღეში',
                'text' => $weakest
                    ? "„{$weakest['title']}“-ში ჯერ {$weakest['done']}/{$weakest['total']} შესრულდა. სჯობს ეს საქმე დღის იმ ნაწილში ჩასვა, როცა ყველაზე კარგად კონცენტრირდები, და არ გადადო."
                    : 'ყოველდღე შეარჩიე 1-2 მთავარი საქმე და ჯერ ისინი დაასრულე, სანამ სხვა დავალებებზე გადახვალ.',
            ],
            [
                'badge' => 'რიტმი',
                'title' => $bestDay ? "გამოიყენე {$bestDay['day']} ყველაზე შედეგიანად" : 'შეინარჩუნე სტაბილური ყოველდღიური რიტმი',
                'text' => $bestDay
                    ? "შენს მონაცემებში {$bestDay['day']} ყველაზე მაღალი შესრულებით გამოირჩევა ({$bestDay['rate']}%). უფრო რთული ან მოცულობითი საქმეები ამ რიტმზე გადაანაწილე და ყოველდღე მცირე ნაბიჯები გადადგი."
                    : 'სჯობს ყოველდღე მცირე ნაბიჯებით მიიწევდე წინ, ვიდრე რამდენიმე დღე ჩამორჩე და მერე ერთ დღეში სცადო ყველაფრის მოსწრება.',
            ],
            [
                'badge' => 'ორგანიზება',
                'title' => $overdue > 0 ? "მოაგვარე {$overdue} ვადაგადაცილებული დავალება" : 'დაყავი დიდი საქმეები მცირე ნაბიჯებად',
                'text' => $overdue > 0
                    ? "ამჟამად {$overdue} ვადაგადაცილებული საქმე გაქვს. გადახედე მათ: რაც აღარ გჭირდება წაშალე, დანარჩენს კი ახალი რეალური დრო მიუჩინე, რომ აღარ დაგიგროვდეს."
                    : 'როცა დავალება დიდი ან რთული ჩანს, გაყავი პატარა ნაბიჯებად — ასე უფრო მარტივად დაიწყებ და დროსაც უკეთ მართავ.',
            ],
        ];

        return [
            'source' => 'local',
            'headline' => $headline,
            'summary' => $summary,
            'tips' => $tips,
        ];
    }
}
