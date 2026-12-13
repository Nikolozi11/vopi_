<?php

namespace App\Services;

use App\Models\StudentProfile;
use App\Models\Task;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiAnalyticsService
{
    public function gatherStats(int $userId, ?StudentProfile $profile): array
    {
        $now = Carbon::now();
        $todayStart = $now->copy()->startOfDay();
        $todayEnd = $now->copy()->endOfDay();

        $dayTasks = Task::where('user_id', $userId)
            ->whereBetween('start_time', [$todayStart, $todayEnd])
            ->get();

        $dayTotal = $dayTasks->count();
        $dayDone = $dayTasks->where('is_completed', true)->count();
        $dayPlannedMin = $dayTasks->sum(fn ($t) => max(0, $t->start_time->diffInMinutes($t->end_time, false)));
        $dayDoneMin = $dayTasks->where('is_completed', true)
            ->sum(fn ($t) => max(0, $t->start_time->diffInMinutes($t->end_time, false)));

        $weekStart = $now->copy()->subDays(6)->startOfDay();
        $weekEnd = $now->copy()->endOfDay();
        $prevWeekStart = $now->copy()->subDays(13)->startOfDay();
        $prevWeekEnd = $now->copy()->subDays(7)->endOfDay();

        $weekTasks = Task::where('user_id', $userId)
            ->whereBetween('start_time', [$weekStart, $weekEnd])
            ->get();

        $prevWeekTasks = Task::where('user_id', $userId)
            ->whereBetween('start_time', [$prevWeekStart, $prevWeekEnd])
            ->get();

        $weekTotal = $weekTasks->count();
        $weekDone = $weekTasks->where('is_completed', true)->count();
        $weekRate = $weekTotal > 0 ? (int) round($weekDone / $weekTotal * 100) : 0;
        $weekFocusMin = $weekTasks->where('is_completed', true)
            ->sum(fn ($t) => max(0, $t->start_time->diffInMinutes($t->end_time, false)));

        $prevWeekTotal = $prevWeekTasks->count();
        $prevWeekDone = $prevWeekTasks->where('is_completed', true)->count();
        $prevWeekRate = $prevWeekTotal > 0 ? (int) round($prevWeekDone / $prevWeekTotal * 100) : 0;

        $prevMonthDate = $now->copy()->subMonthNoOverflow();
        $prevMonthStart = $prevMonthDate->copy()->startOfMonth();
        $prevMonthEnd = $prevMonthDate->copy()->endOfMonth();

        $monthTasks = Task::where('user_id', $userId)
            ->whereBetween('start_time', [$prevMonthStart, $prevMonthEnd])
            ->get();

        $monthTotal = $monthTasks->count();
        $monthDone = $monthTasks->where('is_completed', true)->count();
        $monthStudyMin = $monthTasks->where('is_completed', true)
            ->sum(fn ($t) => max(0, $t->start_time->diffInMinutes($t->end_time, false)));

        $subjects = $monthTasks->groupBy(fn ($t) => trim((string) $t->title) ?: 'უსათაურო')
            ->map(function ($group, $title) {
                $total = $group->count();
                $done = $group->where('is_completed', true)->count();
                $missed = $group->where('is_completed', false)
                    ->filter(fn ($t) => $t->end_time->lt(now()))
                    ->count();
                $plannedMin = $group->sum(fn ($t) => max(0, $t->start_time->diffInMinutes($t->end_time, false)));
                $doneMin = $group->where('is_completed', true)
                    ->sum(fn ($t) => max(0, $t->start_time->diffInMinutes($t->end_time, false)));

                return [
                    'title' => $title,
                    'total' => $total,
                    'done' => $done,
                    'missed' => $missed,
                    'rate' => $total > 0 ? (int) round($done / $total * 100) : 0,
                    'planned_min' => $plannedMin,
                    'done_min' => $doneMin,
                ];
            })
            ->sortByDesc('missed')
            ->values()
            ->all();

        $monthsKa = [
            1 => 'იანვარი', 2 => 'თებერვალი', 3 => 'მარტი', 4 => 'აპრილი',
            5 => 'მაისი', 6 => 'ივნისი', 7 => 'ივლისი', 8 => 'აგვისტო',
            9 => 'სექტემბერი', 10 => 'ოქტომბერი', 11 => 'ნოემბერი', 12 => 'დეკემბერი',
        ];

        return [
            'profile' => [
                'daily_target_min' => (int) (($profile->avg_study_hours_per_day ?? 2) * 60),
                'subject_minutes' => (int) ($profile->avg_minutes_per_subject ?? 45),
            ],
            'day' => [
                'rate' => $dayTotal > 0 ? (int) round($dayDone / $dayTotal * 100) : 0,
                'done' => $dayDone,
                'total' => $dayTotal,
                'done_min' => $dayDoneMin,
                'planned_min' => $dayPlannedMin,
                'doneTime' => $this->formatMinutes($dayDoneMin),
                'plannedTime' => $this->formatMinutes($dayPlannedMin),
            ],
            'week' => [
                'rate' => $weekRate,
                'delta' => $weekRate - $prevWeekRate,
                'done' => $weekDone,
                'total' => $weekTotal,
                'focus_min' => $weekFocusMin,
                'focusTime' => $this->formatMinutes($weekFocusMin),
            ],
            'prevMonth' => [
                'label' => ($monthsKa[$prevMonthDate->month] ?? '') . ' ' . $prevMonthDate->year,
                'rate' => $monthTotal > 0 ? (int) round($monthDone / $monthTotal * 100) : 0,
                'done' => $monthDone,
                'total' => $monthTotal,
                'study_min' => $monthStudyMin,
                'studyTime' => $this->formatMinutes($monthStudyMin),
            ],
            'subjects' => $subjects,
        ];
    }

    public function generateAiReport(string $firstName, array $stats): array
    {
        $apiKey = config('services.openrouter.key') ?? env('OPENROUTER_API_KEY');
        $model = config('services.openrouter.model') ?? env('OPENROUTER_MODEL', 'openai/gpt-4o-mini');

        if (! empty($apiKey)) {
            try {
                $systemPrompt = <<<'PROMPT'
შენ ხარ მოსწავლის სასწავლო დროისა და პროდუქტიულობის ანალიტიკოსი.
არ გამოიყენო მოტივაციური ფრაზები, ზოგადი ქება ან ზედმეტი ემოციური ტექსტი.
დაეყრდენი მხოლოდ მოწოდებულ სტატისტიკას და დაწერე ზუსტი, ციფრებზე დაფუძნებული ანალიზი და ღრმა, პრაქტიკული რჩევები ქართულად.
რჩევებში მიუთითე კონკრეტული ცვლილებები (დრო, ხანგრძლივობა, საგნების პრიორიტეტი, გამოტოვებების მიზეზები).

უპასუხე მხოლოდ ვალიდური JSON-ით შემდეგი სტრუქტურით:
{
  "overview": "მოკლე ფაქტობრივი შეჯამება დღის, კვირის და თვის მაჩვენებლების მიხედვით",
  "day_analysis": "დღევანდელი შესრულებული/დაგეგმილი დავალებების და დროის დეტალური გარჩევა",
  "week_analysis": "ბოლო 7 დღის პროცენტის, ცვლილების (delta) და ფოკუს-დროის ანალიზი",
  "month_analysis": "წინა თვის საერთო შესრულების, სასწავლო დროის და ყველაზე პრობლემური საგნების გარჩევა",
  "tips": [
    "კონკრეტული რჩევა 1 ციფრებით და მოქმედებით",
    "კონკრეტული რჩევა 2 ციფრებით და მოქმედებით",
    "კონკრეტული რჩევა 3 ციფრებით და მოქმედებით"
  ]
}
PROMPT;

                $response = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'HTTP-Referer' => config('app.url', 'http://localhost'),
                    'X-Title' => 'Vopi Analytics',
                ])->timeout(25)->post('https://openrouter.ai/api/v1/chat/completions', [
                    'model' => $model,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => json_encode(['student' => $firstName, 'stats' => $stats], JSON_UNESCAPED_UNICODE)],
                    ],
                ]);

                if ($response->successful()) {
                    $content = data_get($response->json(), 'choices.0.message.content', '');
                    $decoded = json_decode((string) $content, true);

                    if (is_array($decoded) && ! empty($decoded['overview'])) {
                        return [
                            'source' => 'ai',
                            'overview' => (string) $decoded['overview'],
                            'day_analysis' => (string) ($decoded['day_analysis'] ?? ''),
                            'week_analysis' => (string) ($decoded['week_analysis'] ?? ''),
                            'month_analysis' => (string) ($decoded['month_analysis'] ?? ''),
                            'tips' => array_values(array_filter(array_map('strval', (array) ($decoded['tips'] ?? [])))),
                        ];
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('AI analytics generation failed: ' . $e->getMessage());
            }
        }

        return $this->buildAnalyticalFallback($stats);
    }

    private function buildAnalyticalFallback(array $stats): array
    {
        $day = $stats['day'] ?? [];
        $week = $stats['week'] ?? [];
        $month = $stats['prevMonth'] ?? [];
        $profile = $stats['profile'] ?? [];
        $subjects = $stats['subjects'] ?? [];

        $targetMin = (int) ($profile['daily_target_min'] ?? 120);
        $subjMin = (int) ($profile['subject_minutes'] ?? 45);

        $worstSubject = $subjects[0] ?? null;

        $overview = sprintf(
            'დღეს შესრულებულია %d/%d დავალება (%d%%, %s დაგეგმილი %s-დან); ბოლო 7 დღის მაჩვენებელია %d%% (%s წინა 7 დღესთან), ხოლო წინა თვეს (%s) შესრულდა %d/%d (%d%%).',
            $day['done'] ?? 0,
            $day['total'] ?? 0,
            $day['rate'] ?? 0,
            $day['doneTime'] ?? '0 წთ',
            $day['plannedTime'] ?? '0 წთ',
            $week['rate'] ?? 0,
            (($week['delta'] ?? 0) > 0 ? '+' : '') . ($week['delta'] ?? 0) . '%',
            $month['label'] ?? 'წინა თვე',
            $month['done'] ?? 0,
            $month['total'] ?? 0,
            $month['rate'] ?? 0
        );

        $dayGapMin = (int) ($day['planned_min'] ?? 0) - (int) ($day['done_min'] ?? 0);
        $dayAnalysis = ($day['total'] ?? 0) === 0
            ? 'დღევანდელ განრიგში დავალებები არ არის ჩანიშნული, რაც ნიშნავს, რომ დღის სასწავლო დრო ფიქსირებული სლოტების გარეშე მიდის ან გადავადებულია.'
            : sprintf(
                'დღეს დაგეგმილია %s (%d დავალება) და შესრულებულად ფიქსირდება %s (%d დავალება). შეუსრულებელი/დაუფიქსირებელი დაგეგმილი სხვაობა შეადგენს %s.',
                $day['plannedTime'] ?? '0 წთ',
                $day['total'] ?? 0,
                $day['doneTime'] ?? '0 წთ',
                $day['done'] ?? 0,
                $this->formatMinutes(max(0, $dayGapMin))
            );

        $weekAnalysis = sprintf(
            'ბოლო 7 დღეში დასრულდა %d დავალება %d-დან (%d%%), ჯამური შესრულებული ფოკუს-დროა %s. წინა 7-დღიან პერიოდთან შედარებით ცვლილებაა %s%.',
            $week['done'] ?? 0,
            $week['total'] ?? 0,
            $week['rate'] ?? 0,
            $week['focusTime'] ?? '0 წთ',
            (($week['delta'] ?? 0) > 0 ? '+' : '') . ($week['delta'] ?? 0)
        );

        $monthAnalysis = $worstSubject
            ? sprintf(
                'წინა თვის ჯამური სასწავლო დროა %s (%d/%d შესრულებული). ყველაზე მეტი გამოტოვება ფიქსირდება მიმართულებაზე „%s“: %d გამოტოვებული, %d/%d შესრულებული (%d%%), დაგეგმილი %d წთ vs შესრულებული %d წთ.',
                $month['studyTime'] ?? '0 წთ',
                $month['done'] ?? 0,
                $month['total'] ?? 0,
                $worstSubject['title'],
                $worstSubject['missed'],
                $worstSubject['done'],
                $worstSubject['total'],
                $worstSubject['rate'],
                $worstSubject['planned_min'],
                $worstSubject['done_min']
            )
            : sprintf(
                'წინა თვის ჯამური სასწავლო დროა %s (%d/%d შესრულებული დავალება). საგნების დეტალური სტატისტიკისთვის საჭიროა დავალებების სათაურების მიხედვით რეგულარული აღრიცხვა.',
                $month['studyTime'] ?? '0 წთ',
                $month['done'] ?? 0,
                $month['total'] ?? 0
            );

        $tips = [];

        if (($day['planned_min'] ?? 0) > $targetMin) {
            $tips[] = sprintf(
                'დღეს დაგეგმილი დრო (%s) აღემატება შენს დღიურ ნორმას (%s). გადაიტანე ნაკლებად გადაუდებელი დავალება სხვა დღეში ისე, რომ დღიური დატვირთვა %s-ს არ გადასცდეს.',
                $day['plannedTime'] ?? '0 წთ',
                $this->formatMinutes($targetMin),
                $this->formatMinutes($targetMin)
            );
        } else {
            $tips[] = sprintf(
                'საგნის საშუალო ხანგრძლივობად გაქვს %d წთ. რთული დავალებები დაყავი %d–%d-წუთიან კონკრეტულ ბლოკებად და აღწერაში წინასწარ ჩაწერე ზუსტი გვერდი ან ამოცანის ნომერი.',
                $subjMin,
                max(20, (int) round($subjMin * 0.5)),
                $subjMin
            );
        }

        if ($worstSubject && $worstSubject['missed'] > 0) {
            $tips[] = sprintf(
                '„%s“ ყველაზე ხშირად რჩება შეუსრულებელი (%d გამოტოვება). ჩასვი ეს საგანი დღის იმ მონაკვეთში, როცა დაღლილობა ყველაზე დაბალია, და დავალების დასრულებისთანავე მონიშნე სტატუსი, რომ სტატისტიკა ზუსტი იყოს.',
                $worstSubject['title'],
                $worstSubject['missed']
            );
        } else {
            $tips[] = 'დასრულებული დავალებების სტატუსი მონიშნე უშუალოდ სესიის დასრულებისთანავე და არა დღის ბოლოს — ეს აჩვენებს, რომელ საათებში გაქვს რეალურად ყველაზე მაღალი შესრულების ტემპი.';
        }

        if (($week['delta'] ?? 0) < 0) {
            $tips[] = sprintf(
                'ბოლო 7 დღეში შესრულების პროცენტი %d%%-ით შემცირდა. შეამცირე ერთ დღეში ჩანიშნული პარალელური დავალებების რაოდენობა და ჯერ დაასრულე მიმდინარე ბლოკი, სანამ ახალს დაამატებ.',
                abs((int) $week['delta'])
            );
        } else {
            $tips[] = 'შეინარჩუნე სტაბილური ინტერვალები დავალებებს შორის და წინასწარ განსაზღვრე შემდეგი სლოტის დაწყების დრო, რათა შესვენება არ გაიწელოს და დაგეგმილი საათები არ შეიკუმშოს.';
        }

        return [
            'source' => 'local',
            'overview' => $overview,
            'day_analysis' => $dayAnalysis,
            'week_analysis' => $weekAnalysis,
            'month_analysis' => $monthAnalysis,
            'tips' => $tips,
        ];
    }

    private function formatMinutes(int $minutes): string
    {
        $minutes = max(0, $minutes);
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        if ($h > 0 && $m > 0) {
            return "{$h} სთ {$m} წთ";
        }
        if ($h > 0) {
            return "{$h} სთ";
        }

        return "{$m} წთ";
    }
}
