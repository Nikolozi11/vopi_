<?php

namespace App\Services;

use App\Models\StudentProfile;
use App\Models\Task;
use Illuminate\Support\Facades\Http;

class AiAnalyticsService
{
    public function gatherStats(int $userId, ?StudentProfile $profile): array
    {
        $now = now();
        $monthsKa = [
            'იანვარი', 'თებერვალი', 'მარტი', 'აპრილი', 'მაისი', 'ივნისი',
            'ივლისი', 'აგვისტო', 'სექტემბერი', 'ოქტომბერი', 'ნოემბერი', 'დეკემბერი',
        ];

        $minsOf = fn (Task $t): int => max(0, (int) round(abs($t->start_time->diffInMinutes($t->end_time))));
        $fmtDur = function (int $mins): string {
            if ($mins <= 0) {
                return '0 წთ';
            }
            $h = intdiv($mins, 60);
            $m = $mins % 60;
            if ($h > 0 && $m > 0) {
                return "{$h} სთ {$m} წთ";
            }
            if ($h > 0) {
                return "{$h} სთ";
            }

            return "{$m} წთ";
        };

        // 1. დღე
        $dayTasks = Task::where('user_id', $userId)
            ->whereBetween('start_time', [$now->copy()->startOfDay(), $now->copy()->endOfDay()])
            ->orderBy('start_time')
            ->get();

        $dayTotal = $dayTasks->count();
        $dayDone = $dayTasks->where('is_completed', true)->count();
        $dayRate = $dayTotal > 0 ? (int) round($dayDone / $dayTotal * 100) : 0;
        $dayPlannedMins = (int) $dayTasks->sum(fn (Task $t) => $minsOf($t));
        $dayDoneMins = (int) $dayTasks->where('is_completed', true)->sum(fn (Task $t) => $minsOf($t));

        // 2. კვირა (ბოლო 7 დღე vs წინა 7 დღე)
        $weekTasks = Task::where('user_id', $userId)
            ->whereBetween('start_time', [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()])
            ->orderBy('start_time')
            ->get();
        $prevWeekTasks = Task::where('user_id', $userId)
            ->whereBetween('start_time', [$now->copy()->subDays(13)->startOfDay(), $now->copy()->subDays(7)->endOfDay()])
            ->get();

        $weekTotal = $weekTasks->count();
        $weekDone = $weekTasks->where('is_completed', true)->count();
        $weekRate = $weekTotal > 0 ? (int) round($weekDone / $weekTotal * 100) : 0;
        $weekFocusMins = (int) $weekTasks->where('is_completed', true)->sum(fn (Task $t) => $minsOf($t));

        $prevWeekTotal = $prevWeekTasks->count();
        $prevWeekDone = $prevWeekTasks->where('is_completed', true)->count();
        $prevWeekRate = $prevWeekTotal > 0 ? (int) round($prevWeekDone / $prevWeekTotal * 100) : 0;
        $weekDelta = $weekRate - $prevWeekRate;

        // 3. წინა თვე
        $pmStart = $now->copy()->subMonthNoOverflow()->startOfMonth();
        $pmEnd = $now->copy()->subMonthNoOverflow()->endOfMonth();
        $pmLabel = $monthsKa[$pmStart->month - 1].' '.$pmStart->year;

        $pmTasks = Task::where('user_id', $userId)
            ->whereBetween('start_time', [$pmStart, $pmEnd])
            ->get();

        $pmTotal = $pmTasks->count();
        $pmDone = $pmTasks->where('is_completed', true)->count();
        $pmRate = $pmTotal > 0 ? (int) round($pmDone / $pmTotal * 100) : 0;
        $pmStudyMins = (int) $pmTasks->where('type', 'school_task')->where('is_completed', true)->sum(fn (Task $t) => $minsOf($t));

        $bySubject = $pmTasks->groupBy(fn (Task $t) => mb_strtolower(trim((string) $t->title)))
            ->map(function ($grp) {
                $total = $grp->count();
                $done = $grp->where('is_completed', true)->count();

                return [
                    'title' => $grp->first()->title,
                    'total' => $total,
                    'done' => $done,
                    'missed' => $total - $done,
                    'rate' => $total > 0 ? (int) round($done / $total * 100) : 0,
                ];
            })
            ->sortByDesc('total')
            ->values()
            ->take(6)
            ->all();

        $recentTaskSamples = $weekTasks->take(15)->map(fn (Task $t) => [
            'title' => $t->title,
            'type' => $t->type,
            'date' => $t->start_time->format('Y-m-d H:i'),
            'minutes' => $minsOf($t),
            'done' => (bool) $t->is_completed,
        ])->all();

        return [
            'current_time' => $now->format('Y-m-d H:i'),
            'day' => [
                'done' => $dayDone,
                'total' => $dayTotal,
                'rate' => $dayRate,
                'doneTime' => $fmtDur($dayDoneMins),
                'plannedTime' => $fmtDur($dayPlannedMins),
                'items' => $dayTasks->map(fn (Task $t) => [
                    'title' => $t->title,
                    'type' => $t->type,
                    'time' => $t->start_time->format('H:i').'–'.$t->end_time->format('H:i'),
                    'minutes' => $minsOf($t),
                    'done' => (bool) $t->is_completed,
                ])->all(),
            ],
            'week' => [
                'done' => $weekDone,
                'total' => $weekTotal,
                'rate' => $weekRate,
                'delta' => $weekDelta,
                'prevRate' => $prevWeekRate,
                'focusTime' => $fmtDur($weekFocusMins),
                'breaksCount' => $weekTasks->where('type', 'break')->count(),
                'studyCount' => $weekTasks->where('type', 'school_task')->count(),
                'sample_tasks' => $recentTaskSamples,
            ],
            'prevMonth' => [
                'label' => $pmLabel,
                'done' => $pmDone,
                'total' => $pmTotal,
                'rate' => $pmRate,
                'studyTime' => $fmtDur($pmStudyMins),
            ],
            'subjects' => $bySubject,
            'profile' => [
                'dailyLimitHours' => $profile->avg_study_hours_per_day ?? 2,
                'avgMinutesPerSubject' => $profile->avg_minutes_per_subject ?? 45,
            ],
        ];
    }

    public function generateAiReport(string $studentName, array $stats): array
    {
        $apiKey = config('services.openrouter.key');
        if (! $apiKey) {
            logger()->warning('AI analytics skipped: missing openrouter key');

            return $this->fallbackReport($studentName, $stats);
        }

        $jsonStats = json_encode($stats, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $prompt = <<<PROMPT
შენ ხარ მოსწავლის ცოცხალი, გულისხმიერი და პრაქტიკული სასწავლო მენტორი (პლატფორმა Vopi).
მოსწავლე: {$studentName}
მისი სასწავლო მონაცემები:
{$jsonStats}

ამოცანა:
დაწერე ცოცხალი, ბუნებრივი და პერსონალური ანალიზი ქართულად.
- ნუ გადაწერ მშრალად რიცხვებს ან პროცენტებს — გამოიყენე კონკრეტული დავალებების სახელები, დროები და რეალური სიტუაცია (მაგ., თუ დღეს 0 შესრულებულია ან დავალებები ცოტაა/არ არის, შესთავაზე რეალური სტარტი ან გეგმა).
- მიმართე მოსწავლეს „შენ“ ფორმით, მეგობრულად და კონკრეტულად.
- tips მასივში ჩაწერე 4 პრაქტიკული, მოქმედებაზე ორიენტირებული რჩევა (რით დაიწყოს, როგორ დაგეგმოს დრო, რა შეცვალოს).

უპასუხე მხოლოდ ვალიდური JSON ობიექტით (ზედმეტი ტექსტის გარეშე):
{"overview":"...","day_analysis":"...","week_analysis":"...","month_analysis":"...","tips":["...","...","...","..."]}
PROMPT;

        try {
            $response = Http::withToken($apiKey)
                ->withHeaders([
                    'HTTP-Referer' => config('app.url'),
                    'X-Title' => config('app.name', 'Vopi'),
                ])
                ->timeout(35)
                ->post('https://openrouter.ai/api/v1/chat/completions', [
                    'model' => config('services.openrouter.model', 'openai/gpt-4o-mini'),
                    'temperature' => 0.7,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        ['role' => 'system', 'content' => 'პასუხობ მხოლოდ გამართული JSON ობიექტით გამართულ ქართულ ენაზე.'],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                ]);

            if (! $response->successful()) {
                logger()->error('AI analytics HTTP error', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return $this->fallbackReport($studentName, $stats);
            }

            $content = trim((string) data_get($response->json(), 'choices.0.message.content', ''));
            $content = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $content);
            if (preg_match('/\{.*\}/su', (string) $content, $match)) {
                $content = $match[0];
            }

            $decoded = json_decode((string) $content, true);

            if (! is_array($decoded) || empty($decoded['overview'])) {
                logger()->warning('AI analytics invalid JSON payload', ['raw' => $content]);

                return $this->fallbackReport($studentName, $stats);
            }

            return [
                'source' => 'ai',
                'overview' => (string) ($decoded['overview'] ?? ''),
                'day_analysis' => (string) ($decoded['day_analysis'] ?? ''),
                'week_analysis' => (string) ($decoded['week_analysis'] ?? ''),
                'month_analysis' => (string) ($decoded['month_analysis'] ?? ''),
                'tips' => array_values(array_filter(array_map('strval', (array) ($decoded['tips'] ?? [])))),
            ];
        } catch (\Throwable $e) {
            logger()->error('AI analytics exception: '.$e->getMessage());

            return $this->fallbackReport($studentName, $stats);
        }
    }

    private function fallbackReport(string $studentName, array $stats): array
    {
        $d = $stats['day'] ?? [];
        $w = $stats['week'] ?? [];
        $m = $stats['prevMonth'] ?? [];

        $dayItems = $d['items'] ?? [];
        $firstPending = collect($dayItems)->firstWhere('done', false);

        $dayText = $firstPending
            ? "დღეს გეგმაში გაქვს „{$firstPending['title']}“ ({$firstPending['time']}) — ყველაზე მარტივია ჯერ ამ ერთ ამოცანაზე გადართვა და 25–30 წუთით ფოკუსირება."
            : (($d['total'] ?? 0) === 0
                ? 'დღეს განრიგში დავალებები ჯერ არ გიწერია — შეგიძლია ჩატში მარტივად ჩანიშნო ერთი მოკლე სასწავლო ბლოკი ან ხვალინდელი გეგმა მოამზადო.'
                : 'დღევანდელი დავალებები უკვე დახურული გაქვს — კარგი დროა მშვიდი გადახედვისთვის ან დასვენებისთვის.');

        $tips = [
            $firstPending
                ? "დაიწყე „{$firstPending['title']}“-ით და პირველი 25 წუთი მხოლოდ ამ საქმეს დაუთმე, სანამ სხვა რამეზე გადახვალ."
                : 'შეარჩიე ერთი კონკრეტული საგანი ან თემა და ჩანიშნე მკაფიო დროის მონაკვეთი კალენდარში.',
            'ნუ ეცდები ყველაფრის ერთბაშად დახურვას — 40–45 წუთიანი სესიის შემდეგ 10 წუთიანი შესვენება ტვინს სწრაფად აღადგენს.',
            'თუ საღამოს დაღლილობა გეწყება, რთული ან მოცულობითი დავალებები დღის უფრო ადრეულ მონაკვეთში გადაიტანე.',
            'კვირის ბოლოს 5 წუთი დაუთმე იმის ნახვას, რა გამოგივიდა მარტივად და სად გაიჭედე — შემდეგი კვირის გეგმა ბევრად ზუსტი გამოვა.',
        ];

        return [
            'source' => 'local',
            'overview' => "{$studentName}, ახლა ყველაზე მნიშვნელოვანია მშვიდი და რეალური ტემპის დაჭერა — მცირე, მაგრამ რეგულარული ნაბიჯები ყოველთვის სჯობს დაგროვილ დავალებებს.",
            'day_analysis' => $dayText,
            'week_analysis' => 'ბოლო 7 დღის სურათი აჩვენებს, რამდენად სტაბილურად ახერხებ დაგეგმილის შესრულებას და სად სჭირდება გრაფიკს მეტი მოქნილობა.',
            'month_analysis' => ($m['label'] ?? 'წინა თვე') . ' გაძლევს კარგ საორიენტაციოს, რომელ საგნებს სჭირდება მეტი დრო და სად შეიძლება დაგეგმვის დახვეწა.',
            'tips' => $tips,
        ];
    }
}
