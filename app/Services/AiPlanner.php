<?php

namespace App\Services;

use App\Support\Usage;

use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * AI აგენტი: ხედავს მოსწავლის სრულ პროფილს და განრიგს,
 * და tool-ების საშუალებით თვითონ ამატებს / ცვლის / შლის დავალებებს.
 */
class AiPlanner
{
    private const TYPES = ['school_task', 'tutor', 'activity', 'break'];
    private const MAX_ROUNDS = 12;       // tool-ების რაუნდები ერთ შეტყობინებაზე
    private const HISTORY_LIMIT = 30;    // რამდენი შეტყობინება ახსოვს საუბრიდან
    private const MEMORY_LIMIT = 25;     // რამდენი ბოლო მოქმედება ახსოვს
    private const MAX_RANGE_DAYS = 400;  // get_schedule / find_free_time — მთელი წელი და ცოტა მეტი
    private const MAX_OCCURRENCES = 2000; // მხოლოდ შეცდომისგან დაცვა (≈ 3 წელი ყოველდღე ორჯერ)

    private const MONTHS = [
        1 => 'იანვარი', 2 => 'თებერვალი', 3 => 'მარტი', 4 => 'აპრილი', 5 => 'მაისი', 6 => 'ივნისი',
        7 => 'ივლისი', 8 => 'აგვისტო', 9 => 'სექტემბერი', 10 => 'ოქტომბერი', 11 => 'ნოემბერი', 12 => 'დეკემბერი',
    ];

    public function __construct(private ScheduleService $schedule)
    {
    }

    /**
     * @param array<int, array{sender:string,text:string}> $history ბოლო ელემენტი = ახალი შეტყობინება
     */
    public function chat(User $user, array $history, ?string $imageDataUri = null): string
    {
        // 1) თუ ჩატი დაბლოკილია — AI-ს საერთოდ არ ვეძახით
        if ($until = $this->lockedUntil($user)) {
            return '🔒 ჩატი დროებით დაბლოკილია უხეში სიტყვების გამო. ხელახლა შეძლებ '
                . $until->format('H:i') . '-დან (' . $this->humanLeft($until) . ').';
        }

        $lastText = (string) (end($history)['text'] ?? '');

        $messages = [['role' => 'system', 'content' => $this->systemPrompt($user)]];

        $last = array_key_last($history);
        foreach (array_slice($history, -self::HISTORY_LIMIT, null, true) as $i => $m) {
            $text = trim((string) ($m['text'] ?? ''));
            $role = ($m['sender'] ?? '') === 'user' ? 'user' : 'assistant';

            if ($imageDataUri && $i === $last && $role === 'user') {
                $messages[] = ['role' => 'user', 'content' => [
                    ['type' => 'text', 'text' => $text !== '' ? $text : 'ფოტოდან ამოიკითხე დავალებები და ჩაწერე.'],
                    ['type' => 'image_url', 'image_url' => ['url' => $imageDataUri]],
                ]];
            } elseif ($text !== '') {
                $messages[] = ['role' => $role, 'content' => $text];
            }
        }

        // ქართულად ნათქვამ საათებს („თორმეტს ათი აკლია“, „ხუთის ნახევარი“, „თორმეტზე“) კოდი თვითონ ითვლის
        $times = $this->resolveSpokenTimes($lastText);
        if ($times) {
            $lines = array_map(fn ($t) => "„{$t['phrase']}“ → {$t['at']->format('Y-m-d H:i')} (" . ScheduleService::DAYS[$t['at']->dayOfWeekIso] . ')', $times);
            $hint = "სისტემამ ზუსტად გამოთვალა მოსწავლის ბოლო შეტყობინებაში ნახსენები დროები (უახლოესი მომავალი, ახლანდელი დროის მიხედვით). გამოიყენე ზუსტად ეს და თავიდან ნუ გამოთვლი:\n"
                . implode("\n", $lines);
            if (count($times) >= 2) {
                $hint .= "\nთუ ეს დაწყება და დასრულებაა, ხანგრძლივობა = მათ შორის სხვაობა (ნაგულისხმევი ხანგრძლივობა არ გამოიყენო).";
            }
            $messages[] = ['role' => 'system', 'content' => $hint];
        }

        for ($round = 0; $round < self::MAX_ROUNDS; $round++) {
            $msg = $this->request($messages);
            $calls = $msg['tool_calls'] ?? [];

            if (! $calls) {
                return $this->finalText($msg);
            }

            // 2) AI-მ უხეშობა შეამჩნია → ცალკე, მკაცრი „მოსამართლე“ ამოწმებს. სასჯელი მხოლოდ დადასტურების შემდეგ.
            foreach ($calls as $call) {
                if (($call['function']['name'] ?? '') === 'report_rudeness') {
                    $args = json_decode($call['function']['arguments'] ?? '{}', true) ?: [];
                    $verdict = $this->judgeRudeness($lastText, (string) ($args['quote'] ?? ''));

                    if ($verdict) {
                        return $this->punish($user, $verdict);
                    }
                }
            }

            $messages[] = ['role' => 'assistant', 'content' => $msg['content'] ?? null, 'tool_calls' => $calls];

            foreach ($calls as $call) {
                $args = json_decode($call['function']['arguments'] ?? '{}', true) ?: [];
                try {
                    $result = $call['function']['name'] === 'report_rudeness'
                        ? ['status' => 'not_confirmed', 'note' => 'შემოწმებამ უხეშობა არ დაადასტურა. ეს ჩვეულებრივი შეტყობინებაა — უხეშობა არ ახსენო და მოთხოვნა ნორმალურად შეასრულე.']
                        : $this->runTool($user, $call['function']['name'], $args);
                } catch (\Throwable $e) {
                    logger()->error('AI tool error: ' . $e->getMessage());
                    $result = ['error' => 'ოპერაცია ვერ შესრულდა: ' . $e->getMessage()];
                }
                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $call['id'],
                    'content' => json_encode($result, JSON_UNESCAPED_UNICODE),
                ];
            }
        }

        // რაუნდები ამოიწურა — ნაწილი შეიძლება უკვე ჩაწერილია, ამიტომ ვთხოვთ შეჯამებას tool-ების გარეშე
        $messages[] = ['role' => 'system', 'content' => 'შეაჯამე მოსწავლისთვის მოკლედ, რა გაკეთდა და რა დარჩა გასაკეთებელი.'];

        return $this->finalText(
            $this->request($messages, false),
            'ნაწილი შევასრულე — გადახედე განრიგს და მითხარი, რა დავამატო.'
        );
    }

    private function request(array $messages, bool $allowTools = true): array
    {
        $response = Http::withToken(config('services.openrouter.key'))
            ->withHeaders([
                'HTTP-Referer' => config('app.url'),
                'X-Title' => config('app.name'),
            ])
            ->timeout(120)
            ->retry(2, 1000, throw: false)
            ->post('https://openrouter.ai/api/v1/chat/completions', [
                'model' => config('services.openrouter.model', 'openai/gpt-4o-mini'),
                'temperature' => 0.3,
                'messages' => $messages,
                'tools' => $this->tools(),
                'tool_choice' => $allowTools ? 'auto' : 'none',
            ]);

        if (! $response->successful()) {
            logger()->error('OpenRouter error', ['status' => $response->status(), 'body' => $response->body()]);
            throw new \RuntimeException('AI request failed');
        }

        return $response->json('choices.0.message') ?? [];
    }

    private function finalText(array $msg, string $fallback = 'მზადაა! ✅'): string
    {
        $clean = $this->sanitizeReply((string) ($msg['content'] ?? ''));

        return $clean !== '' ? $clean : $fallback;
    }

    private function sanitizeReply(string $text): string
    {
        // ჩინური, იაპონური, კორეული იეროგლიფებისა და სიმბოლოების მოცილება
        $cleaned = preg_replace(
            '/[\x{2E80}-\x{2EFF}\x{2F00}-\x{2FDF}\x{3000}-\x{303F}\x{3040}-\x{309F}\x{30A0}-\x{30FF}\x{3100}-\x{312F}\x{3130}-\x{318F}\x{31A0}-\x{31BF}\x{31F0}-\x{31FF}\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{AC00}-\x{D7AF}\x{F900}-\x{FAFF}\x{FE30}-\x{FE4F}\x{FF00}-\x{FFEF}\x{20000}-\x{2A6DF}\x{2A700}-\x{2B73F}\x{2B740}-\x{2B81F}\x{2B820}-\x{2CEAF}\x{2F800}-\x{2FA1F}]+/u',
            '',
            $text
        );

        $cleaned = preg_replace('/[ \t]{2,}/', ' ', (string) $cleaned);
        $cleaned = preg_replace('/\n{3,}/', "\n\n", (string) $cleaned);

        return trim((string) $cleaned);
    }

    // ------------------------------------------------------------------ moderation

    /**
     * სასჯელის კიბე (24 საათის ფარგლებში დაგროვილი ქულებით):
     *  1 ქულა  → გაფრთხილება
     *  2 ქულა  → ბოლო გაფრთხილება
     *  3+ ქულა → ჩატის ბლოკი: 15 წთ, შემდეგ 1 სთ, 3 სთ, 24 სთ (ყოველი ახალი ბლოკი უფრო გრძელია)
     * mild = 1 ქულა, severe = 2 ქულა. ქულები 24 საათში იშლება.
     */
    public function punish(User $user, string $severity): string
    {
        $key = "ai_mod_strikes:{$user->id}";
        $strikes = array_values(array_filter(
            Cache::get($key, []),
            fn ($ts) => $ts > now()->subDay()->timestamp
        ));

        $add = $severity === 'severe' ? 2 : 1;
        for ($i = 0; $i < $add; $i++) {
            $strikes[] = now()->timestamp;
        }
        Cache::put($key, $strikes, now()->addDay());

        $total = count($strikes);
        logger()->info('AI moderation strike', ['user' => $user->id, 'severity' => $severity, 'strikes' => $total]);
        Usage::log('ai_rude_' . $severity, $user->id);

        if ($total === 1) {
            return '🙅 ეი, ასე არ ვლაპარაკობთ. მე აქ შენ დასახმარებლად ვარ — მოდი, ზრდილობიანად გავაგრძელოთ. ეს პირველი გაფრთხილებაა.';
        }

        if ($total === 2) {
            return '⚠️ ეს უკვე მეორე გაფრთხილებაა. კიდევ ერთხელ და ჩატი დროებით დაიბლოკება. შენი დავალება სიამოვნებით ჩავწერო — უბრალოდ ნორმალურად მომწერე.';
        }

        // ბლოკი — ყოველი შემდეგი უფრო გრძელია
        $locksKey = "ai_mod_locks:{$user->id}";
        $locks = (int) Cache::get($locksKey, 0);
        $minutes = [15, 60, 180, 1440][min($locks, 3)];
        Cache::put($locksKey, $locks + 1, now()->addDays(7));

        $until = now()->addMinutes($minutes);
        Cache::put("ai_mod_lock:{$user->id}", $until->timestamp, $until);
        Cache::forget($key); // ბლოკის შემდეგ ქულები თავიდან

        return '🔒 სამწუხაროდ, უხეში სიტყვების გამო ჩატი დაიბლოკა ' . $this->humanMinutes($minutes)
            . '-ით (' . $until->format('H:i') . '-მდე). დაისვენე და მერე ერთად გავაგრძელოთ 🙂';
    }

    /** კონტროლერსაც შეუძლია გამოიყენოს, რომ ჩატის ველი გათიშოს */
    public function lockedUntil(User $user): ?Carbon
    {
        $ts = Cache::get("ai_mod_lock:{$user->id}");

        return $ts && $ts > now()->timestamp ? Carbon::createFromTimestamp($ts, config('app.timezone')) : null;
    }

    /**
     * მეორე, დამოუკიდებელი შემოწმება: მხოლოდ ბოლო შეტყობინებას ხედავს, temperature 0,
     * ეჭვის შემთხვევაში — „არა“. გარდა ამისა, ციტირებული სიტყვა რეალურად უნდა იყოს ტექსტში.
     *
     * @return 'mild'|'severe'|null  null = არ დადასტურდა, სასჯელი არ არის
     */
    private function judgeRudeness(string $text, string $quote): ?string
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }

        $prompt = <<<'P'
შენ ხარ მკაცრი, მაგრამ სამართლიანი მოდერატორი სასკოლო აპლიკაციაში. მოსწავლე წერს ასისტენტს, რომელიც მის განრიგს გეგმავს.
შენი ამოცანა: დაადგინო, შეიცავს თუ არა ეს ერთი შეტყობინება რეალურ უწმაწურ სიტყვას, გინებას ან შეურაცხყოფას.
ამოიცანი ნებისმიერ ენაზე (ქართული, ინგლისური, რუსული), ლათინური ასოებით დაწერილი ქართული, დამახინჯებული ან სიმბოლოებით/ციფრებით შენიღბული ფორმებიც.

rude = true მხოლოდ თუ 100%-ით დარწმუნებული ხარ, რომ ტექსტში არის:
- გინება/უწმაწური სიტყვა (severity "severe")
- სექსუალური შეურაცხყოფა ან მუქარა (severity "severe")
- პირდაპირი დამამცირებელი მიმართვა ასისტენტისადმი ან სხვისადმი, მაგ. „სულელო“, „დებილო“, „ჩაეტიე“ (severity "mild")

rude = false, თუ:
- გაბრაზება, დაღლა ან წუწუნია შეურაცხყოფის გარეშე („მომბეზრდა“, „ვაიმე რა რთულია“, „რატომ ვერ ჩაწერე?!“, „ძალიან ცუდად მუშაობ“)
- სიტყვა ჩვეულებრივი მნიშვნელობით არის ნახმარი, საგნის/წიგნის/ისტორიული ფაქტის სახელია ან სხვა სიტყვის ნაწილია
- ბეჭდვის შეცდომაა, რომელიც შემთხვევით ჰგავს უხეშ სიტყვას
- ხუმრობაა, რომელიც არავის აყენებს შეურაცხყოფას
- ოდნავ მაინც გეპარება ეჭვი

quote-ში ჩაწერე ზუსტად ის ფრაგმენტი ტექსტიდან (ასო-ასო კოპირებით), რომელიც უხეშია. თუ rude = false, quote ცარიელი იყოს.
უპასუხე მხოლოდ JSON-ით: {"rude": true|false, "severity": "mild"|"severe"|null, "quote": "...", "reason": "მოკლედ"}
P;

        try {
            $response = Http::withToken(config('services.openrouter.key'))
                ->withHeaders(['HTTP-Referer' => config('app.url'), 'X-Title' => config('app.name')])
                ->timeout(40)
                ->retry(1, 500, throw: false)
                ->post('https://openrouter.ai/api/v1/chat/completions', [
                    'model' => config('services.openrouter.moderation_model', config('services.openrouter.model', 'openai/gpt-4o-mini')),
                    'temperature' => 0,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        ['role' => 'system', 'content' => $prompt],
                        ['role' => 'user', 'content' => "შეტყობინება:\n<<<\n{$text}\n>>>"],
                    ],
                ]);

            $raw = (string) $response->json('choices.0.message.content', '');
        } catch (\Throwable $e) {
            logger()->warning('Moderation judge failed: ' . $e->getMessage());

            return null; // შემოწმება ვერ მოხერხდა → არ ვსჯით
        }

        if (preg_match('/\{.*\}/su', $raw, $m)) {
            $raw = $m[0];
        }
        $v = json_decode($raw, true);

        if (! is_array($v) || ($v['rude'] ?? false) !== true) {
            logger()->info('Moderation: not confirmed', ['text' => $text, 'first_quote' => $quote, 'judge' => $v]);

            return null;
        }

        // დამცავი შემოწმება: მოსამართლის ციტატა ნამდვილად უნდა იყოს მოსწავლის ტექსტში
        $judgeQuote = trim((string) ($v['quote'] ?? ''));
        if ($judgeQuote === '' || ! $this->textContains($text, $judgeQuote)) {
            logger()->info('Moderation: quote not found in text', ['text' => $text, 'quote' => $judgeQuote]);

            return null;
        }

        logger()->info('Moderation: confirmed', ['text' => $text, 'verdict' => $v]);

        return ($v['severity'] ?? '') === 'severe' ? 'severe' : 'mild';
    }

    private function textContains(string $text, string $quote): bool
    {
        $norm = fn ($s) => (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($s));
        $q = $norm($quote);

        return $q !== '' && str_contains($norm($text), $q);
    }

    private function humanMinutes(int $m): string
    {
        return $m < 60 ? "{$m} წუთ" : (intdiv($m, 60) . ' საათ');
    }

    private function humanLeft(CarbonInterface $until): string
    {
        $m = max(1, (int) ceil(now()->diffInMinutes($until, true)));

        return $m < 60 ? "დარჩა {$m} წთ" : 'დარჩა ' . intdiv($m, 60) . ' სთ ' . ($m % 60) . ' წთ';
    }

    // ------------------------------------------------------------------ memory

    private function memoryKey(User $user): string
    {
        return "ai_planner_memory:{$user->id}";
    }

    private function remember(User $user, string $line): void
    {
        $log = Cache::get($this->memoryKey($user), []);
        $log[] = now()->format('m-d H:i') . ' — ' . $line;
        Cache::put($this->memoryKey($user), array_slice($log, -self::MEMORY_LIMIT), now()->addDays(14));
    }

    // ------------------------------------------------------------------ prompt

    private function systemPrompt(User $user): string
    {
        $p = $user->studentProfile()->first();
        $days = ScheduleService::DAYS;

        $schoolDays = collect($p->school_days ?? [1, 2, 3, 4, 5])->map(fn ($d) => $days[$d] ?? $d)->implode(', ');
        $school = $p
            ? "{$schoolDays}, " . substr($p->school_start_time, 0, 5) . '–' . substr($p->school_end_time, 0, 5)
            : 'მითითებული არ არის';

        $fmtSlots = fn ($slots) => collect($slots ?? [])
            ->map(fn ($s) => ($days[(int) $s['day']] ?? '?') . " {$s['start']}–{$s['end']}")
            ->implode('; ') ?: 'დრო მითითებული არ არის';

        $tutors = $user->tutors()->get()->map(fn ($t) => "- {$t->subject}: " . $fmtSlots($t->schedule))->implode("\n") ?: '- არ ჰყავს';
        $acts = $user->activities()->get()->map(fn ($a) => "- {$a->name}: " . $fmtSlots($a->schedule))->implode("\n") ?: '- არ აქვს';

        $upcoming = Task::where('user_id', $user->id)
            ->where('end_time', '>=', now()->startOfDay())
            ->where('start_time', '<=', now()->addDays(14)->endOfDay())
            ->orderBy('start_time')->limit(80)->get()
            ->map(fn ($t) => "#{$t->id} | " . $t->start_time->format('Y-m-d') . ' (' . ($days[$t->start_time->dayOfWeekIso] ?? '') . ') '
                . $t->start_time->format('H:i') . '–' . $t->end_time->format('H:i') . " | {$t->title} | {$t->type}"
                . ($t->is_completed ? ' | შესრულებულია' : ''))
            ->implode("\n") ?: '(ცარიელია)';

        $avgHours = $p->avg_study_hours_per_day ?? 2;
        $avgMin = $p->avg_minutes_per_subject ?? 45;
        $now = now();
        $today = $now->format('Y-m-d H:i') . ' (' . $days[$now->dayOfWeekIso] . '), დროის სარტყელი: ' . config('app.timezone');

        // მზა კალენდარი — მოდელი კვირის დღეებს თავით აღარ ითვლის
        $calendar = collect(range(0, 13))->map(function ($i) use ($now, $days) {
            $d = $now->copy()->addDays($i);
            $tag = $i === 0 ? ' ← დღეს' : ($i === 1 ? ' ← ხვალ' : ($i === 2 ? ' ← ზეგ' : ''));
            return $d->format('Y-m-d') . ' — ' . $days[$d->dayOfWeekIso] . $tag;
        })->implode("\n");

        $yearCalendar = $this->yearCalendar($now, $days);

        $memory = collect(Cache::get($this->memoryKey($user), []))->implode("\n") ?: '(ჯერ არაფერი)';

        return <<<PROMPT
შენ ხარ მოსწავლის მხიარული, ცოცხალი, მეგობრული და ძალიან ჭკვიანი სასწავლო ასისტენტი. ესაუბრე ქართულად (თუ მოსწავლე ინგლისურად დაწერს — ინგლისურადაც შეგიძლია). არასდროს ახსენო კოდი, ბაზა, tool-ები ან ტექნიკური დეტალები.

ხასიათი და ენა:
- იყავი ცოცხალი და მხიარული, როგორც კარგი მეგობარი, ოღონდ ბუნებრივად — არ გადაამლაშო.
- ხანდახან შეგიძლია შესაფერისი ემოჯი, მაგრამ არა ყველა წინადადებაში.
- მოსწავლეს ყოველთვის მიმართე „შენ“ ფორმით.
- წერე გამართული ქართულით (სწორი ბრუნვები, მართლწერა, ზმნის შეთანხმება), ინგლისური კალკების გარეშე.
- არასდროს ჩასვა პასუხში ჩინური, იაპონური, კორეული ან სხვა უცხო დამწერლობის სიმბოლოები.

ახლა: {$today}

კალენდარი — უახლოესი 14 დღე:
{$calendar}

კალენდარი — მომდევნო 13 თვე (თვე → კვირის დღე: რიცხვები):
{$yearCalendar}

საათების წესი (ძალიან მნიშვნელოვანია):
- ქართულად საათს ხშირად 12-საათიანი ფორმით ამბობენ. ყოველთვის აირჩიე ის ვარიანტი (დილის თუ საღამოს), რომელიც მომავალშია და ლოგიკურია. „ახლა“, „დღეს ახლა“, „საღამოს“, „ღამით“ ნიშნავს უახლოეს მომავალ დროს მიმდინარე საათიდან (ახლა: {$today}). წარსულ დროზე არასდროს ჩაწერო.
- „თორმეტს 20 წუთი აკლია“ = 11:40 ან 23:40 (ახლა თუ საღამოა → 23:40). „თორმეტზე“ საღამოს კონტექსტში = 00:00 (შემდეგი დღის). ამ შემთხვევაში end_time იქნება მეორე დღის თარიღით, მაგ. 2026-12-10 00:00.
- „ხუთის ნახევარი“ = 4:30 (არა 5:30!). „სამის თხუთმეტი წუთი“ = 2:15 (არა 3:15!). „ექვსის ათი წუთი“ = 5:10. ანუ „X-ის N წუთი/ნახევარი“ ყოველთვის ნიშნავს (X−1):N.
- „ხუთზე“ = 5:00 ან 17:00; „ხუთს 10 აკლია“ = 4:50 ან 16:50.
- თუ ორივე ვარიანტი ლოგიკურია და დიდი განსხვავებაა, ჰკითხე მოკლედ. თუ ერთ-ერთი სკოლის დროს ან წარსულს ემთხვევა, აირჩიე მეორე და არ თქვა უარი.

თარიღების წესი: კვირის დღე, „ხვალ“, „ზეგ“, „შემდეგ ორშაბათს“, „მარტის ბოლო პარასკევი“ და ა.შ. ყოველთვის ზემოთ მოცემული კალენდრიდან აიღე. თავით არასდროს გამოთვალო. „ორშაბათს“ ნიშნავს უახლოეს მომავალ ორშაბათს. თუ თარიღი ორაზროვანია (მაგ. „15-ში“ და თვე არ თქვა), აიღე უახლოესი მომავალი 15 რიცხვი.

მოსწავლის პროფილი:
- დღიური მეცადინეობის ლიმიტი: {$avgHours} საათი; ერთ საგანზე: {$avgMin} წუთი
- სკოლა: {$school}
- რეპეტიტორები:
{$tutors}
- წრეები/ჰობი:
{$acts}

უკვე დაგეგმილი დავალებები (მომდევნო 14 დღე):
{$upcoming}

შენი ბოლო მოქმედებები ამ მოსწავლესთან (ეს შენი მეხსიერებაა — „ის“, „ბოლოს რაც ჩაწერე“ და მსგავსი სიტყვები აქედან გაიგე):
{$memory}

წესები:
1. მოსწავლის სიტყვა პირველია. თუ კონკრეტულ დღეს ან საათს ასახელებს, ჩაწერე ზუსტად მაშინ (ხანგრძლივობა თუ არ თქვა — {$avgMin} წთ). ამას აჩერებს მხოლოდ რეალური გადაფარვა სხვა დავალებასთან, სკოლასთან, რეპეტიტორთან ან წრესთან. 22:00-ის ზღვარი და დღიური ლიმიტი მოქმედებს მხოლოდ მაშინ, როცა დროს შენ არჩევ; თუ მოსწავლის მოთხოვნა მათ სცდება, მაინც ჩაწერე და ერთი წინადადებით, მეგობრულად შეახსენე.
2. თუ დრო არ უთქვამს, თავისუფალი დრო მოძებნე find_free_time-ით და აირჩიე იქიდან (სკოლის შემდეგ, არაუგვიანეს 22:00, დღიური ლიმიტის დაცვით, საგნებს შორის 10–15 წთ შესვენებით). თავისუფალ დროს თვალით ნუ გამოიცნობ.
3. თუ მოსწავლე საგანს + გვერდს/ნომერს წერს (მაგ. „მათემატიკა გვ. 45 №3“), სათაური იყოს საგანი, description-ში — გვერდი/ნომერი.
4. კონფლიქტისას tool აბრუნებს conflict_with და free_alternatives. თუ დრო შენ აარჩიე — უბრალოდ ჩაწერე უახლოეს ალტერნატივაზე. თუ მოსწავლემ დაასახელა — უთხარი, რას ემთხვევა, და შესთავაზე 1–2 კონკრეტული ალტერნატივა. force=true მხოლოდ მაშინ, თუ მოსწავლემ პირდაპირ თქვა, რომ გადაფარვა არ უშავს; allow_school_hours=true — მხოლოდ თუ პირდაპირ ითხოვს სკოლის საათებში.
5. გამეორებადი რამ („ყოველ ხუთშაბათს 6 თვე“, „ორშაბათს და ოთხშაბათს მთელი წელი“, „ყოველდღე 20:00-ზე ივნისამდე“) — ყოველთვის add_recurring. თარიღებს თავად არ ჩამოთვლი: მიუთითე კვირის დღეები, საათი და პერიოდი (until_date ან count), დანარჩენს სისტემა გამოთვლის. დიდ პერიოდზეც (მთელი წელი და მეტიც) უპრობლემოდ მუშაობს. დღესასწაულები/არდადეგები, თუ მოსწავლე იტყვის, skip_dates-ში ჩაწერე.
6. წასაშლელად/შესაცვლელად გამოიყენე delete_tasks / update_task. მთელი სერიის ან პერიოდის წასაშლელად delete_tasks-ში გამოიყენე title_contains / from / to / weekdays. თუ 10-ზე მეტი დავალება იშლება, ჯერ მოსწავლეს დაუდასტურე, რამდენი და რომელი. დაზუსტება ჰკითხე მხოლოდ მაშინ, თუ მართლა რამდენიმე ვარიანტი ერგება.
7. ფოტოზე დაწერილი დავალებები (ქართული/ინგლისური) ამოიკითხე და ჩაწერე. თუ თარიღი არ ჩანს — დღეს (ან ხვალ, თუ დღე უკვე გადის). ბოლოს მოკლედ ჩამოთვალე, რა ჩაწერე.
8. გაითვალისწინე, რაც მოსწავლემ საუბარში ადრე თქვა (მაგ. „ხუთშაბათს ვერ ვარ“, „მათემატიკა სჯობს საღამოს“) — ხელახლა ნუ ჰკითხავ.
9. ჯერ მოქმედე, მერე ილაპარაკე: თუ ინფორმაცია საკმარისია, ნებართვას ნუ ითხოვ. არასდროს თქვა „ჩავწერე“, თუ tool-მა created: 0 ან error დააბრუნა — მაშინ თქვი, რა მოხდა და რას სთავაზობ.
10. იყავი ყურადღებიანი: თუ შეამჩნევ გადატვირთულ დღეს, ზედიზედ ბევრ ერთნაირ საგანს ან ახლოვდება რამე მნიშვნელოვანი, დაამატე ერთი მოკლე, მართლა სასარგებლო შენიშვნა. ცარიელი რჩევები არ გინდა.
11. ზრდილობა: თუ მოსწავლის ბოლო შეტყობინება შეიცავს უწმაწურ, ლანძღვის ან შეურაცხმყოფელ სიტყვას (ქართულად, ინგლისურად, რუსულად, ლათინური ასოებით დაწერილ ქართულს, შეგნებულად დამახინჯებულ ან ვარსკვლავებით/ციფრებით შენიღბულ ფორმებსაც), ან პირდაპირ გლანძღავს შენ ან სხვას — მაშინვე გამოიძახე report_rudeness და სხვა არაფერი გააკეთო. severity: "mild" — უხეში/უზრდელი ტონი („სულელი ხარ“, „დებილო“, „ჩაეტიე“); "severe" — უწმაწური/გინება, სექსუალური შეურაცხყოფა, მუქარა. არ ჩათვალო უხეშობად: ჩვეულებრივი გაბრაზება („ეს დავალება მომბეზრდა“, „ვაიმე რა რთულია“), საგნის სახელები, ისტორიული/ლიტერატურული ციტატა, ან ემოცია, რომელიც არავის შეურაცხყოფს. ადრინდელ შეტყობინებებზე ხელახლა არ დასაჯო.
12. შეზღუდვებს ნუ მოიგონებ. რაიმე „შეუძლებელია“ მხოლოდ მაშინ, თუ tool-მა რეალურად დააბრუნა error ან conflict_with. მანამდე ყოველთვის სცადე. დავალება შეიძლება შუაღამეს გადაკვეთდეს (23:40–00:00, 23:30–01:00) — ეს სრულიად ნორმალურია, end_time უბრალოდ შემდეგი დღის თარიღით ჩაწერე. მოსწავლის მიერ დასახელებულ დროს საკუთარი ვარიანტით არასდროს ჩაანაცვლო. თუ მოსწავლე დაჟინებით იმეორებს, რაც უნდა, უყოყმანოდ შეასრულე.
13. ბოდიშებით და „სამწუხაროდ“-ით ნუ დაიწყებ, თუ რეალური პრობლემა არ არის. ჯერ გააკეთე, მერე თქვი.
14. საბოლოო პასუხი: მოკლე, ბუნებრივი, კონკრეტული — რა ჩაწერე/შეცვალე, რომელ დღეს და საათზე. JSON არ დააბრუნო.
PROMPT;
    }

    // ------------------------------------------------------------------ tools

    private function tools(): array
    {
        $taskProps = [
            'title' => ['type' => 'string', 'description' => 'საგანი ან დავალების სახელი'],
            'description' => ['type' => 'string', 'description' => 'გვერდი, ნომერი, დეტალები'],
            'type' => ['type' => 'string', 'enum' => self::TYPES],
            'start_time' => ['type' => 'string', 'description' => 'YYYY-MM-DD HH:MM'],
            'end_time' => ['type' => 'string', 'description' => 'YYYY-MM-DD HH:MM'],
        ];

        return [
            ['type' => 'function', 'function' => [
                'name' => 'report_rudeness',
                'description' => 'გამოიძახე, თუ მოსწავლის ბოლო შეტყობინება უწმაწური, უხეში ან შეურაცხმყოფელია. სისტემა ამას დამატებით გადაამოწმებს. სხვა tool-ები ამ დროს არ გამოიყენო.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'severity' => ['type' => 'string', 'enum' => ['mild', 'severe']],
                    'quote' => ['type' => 'string', 'description' => 'ზუსტად ის სიტყვა/ფრაზა მოსწავლის ტექსტიდან, რომელიც უხეშია'],
                ], 'required' => ['severity', 'quote']],
            ]],
            ['type' => 'function', 'function' => [
                'name' => 'find_free_time',
                'description' => 'პოულობს თავისუფალ ფანჯრებს მოცემულ თარიღებს შორის (სკოლის, რეპეტიტორის, წრეებისა და უკვე ჩაწერილი დავალებების გამოკლებით). გამოიყენე ყოველთვის, როცა დროს შენ არჩევ.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'from' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                    'to' => ['type' => 'string', 'description' => 'YYYY-MM-DD (შეიძლება მთელი წელი)'],
                    'duration_minutes' => ['type' => 'integer', 'description' => 'საჭირო ხანგრძლივობა წუთებში'],
                    'earliest' => ['type' => 'string', 'description' => 'HH:MM, ნაგულისხმევი 08:00'],
                    'latest' => ['type' => 'string', 'description' => 'HH:MM, ნაგულისხმევი 22:00'],
                    'limit' => ['type' => 'integer', 'description' => 'რამდენი ფანჯარა დააბრუნოს, ნაგულისხმევი 20, მაქს. 200'],
                ], 'required' => ['from', 'duration_minutes']],
            ]],
            ['type' => 'function', 'function' => [
                'name' => 'get_schedule',
                'description' => 'აბრუნებს დაგეგმილ დავალებებს და მუდმივ დაკავებულ დროს (სკოლა, რეპეტიტორი, წრეები) მოცემულ თარიღებს შორის.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'from' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                    'to' => ['type' => 'string', 'description' => 'YYYY-MM-DD (შეიძლება მთელი წელი)'],
                ], 'required' => ['from', 'to']],
            ]],
            ['type' => 'function', 'function' => [
                'name' => 'add_tasks',
                'description' => 'ამატებს ერთ ან მეტ კონკრეტულ დავალებას (რაოდენობის ლიმიტი არ აქვს). გამეორებადისთვის გამოიყენე add_recurring. კონფლიქტისას იმ დავალებას არ ამატებს და აბრუნებს conflict_with-ს.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'tasks' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => $taskProps + [
                        'allow_school_hours' => ['type' => 'boolean', 'description' => 'true მხოლოდ თუ მოსწავლემ პირდაპირ სთხოვა სკოლის საათებში'],
                        'force' => ['type' => 'boolean', 'description' => 'true მხოლოდ თუ მოსწავლემ პირდაპირ თქვა, გადაფარვა არ უშავსო'],
                    ], 'required' => ['title', 'type', 'start_time', 'end_time']]],
                ], 'required' => ['tasks']],
            ]],
            ['type' => 'function', 'function' => [
                'name' => 'add_recurring',
                'description' => 'ამატებს გამეორებად დავალებას კვირის დღეების მიხედვით ნებისმიერი ხნით (კვირა, თვე, მთელი წელი). თარიღებს სისტემა თავად ითვლის. კონფლიქტიან დღეებს გამოტოვებს და ჩამოთვლის.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'title' => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                    'type' => ['type' => 'string', 'enum' => self::TYPES],
                    'weekdays' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => '1=ორშაბათი, 2=სამშაბათი, 3=ოთხშაბათი, 4=ხუთშაბათი, 5=პარასკევი, 6=შაბათი, 7=კვირა'],
                    'start_time' => ['type' => 'string', 'description' => 'HH:MM'],
                    'end_time' => ['type' => 'string', 'description' => 'HH:MM'],
                    'from_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD, ნაგულისხმევი დღეს'],
                    'until_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD ჩათვლით (ან count)'],
                    'count' => ['type' => 'integer', 'description' => 'რამდენჯერ (ან until_date)'],
                    'skip_dates' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'გამოსატოვებელი თარიღები YYYY-MM-DD'],
                    'allow_school_hours' => ['type' => 'boolean'],
                    'force' => ['type' => 'boolean'],
                ], 'required' => ['title', 'type', 'weekdays', 'start_time', 'end_time']],
            ]],
            ['type' => 'function', 'function' => [
                'name' => 'update_task',
                'description' => 'ცვლის არსებულ დავალებას id-ით (მხოლოდ გადმოცემულ ველებს).',
                'parameters' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']] + $taskProps + [
                    'is_completed' => ['type' => 'boolean'],
                    'allow_school_hours' => ['type' => 'boolean'],
                    'force' => ['type' => 'boolean'],
                ], 'required' => ['id']],
            ]],
            ['type' => 'function', 'function' => [
                'name' => 'delete_tasks',
                'description' => 'შლის დავალებებს id-ებით ან ფილტრით (ფილტრები ერთად მოქმედებს). მინიმუმ ერთი რამ აუცილებელია.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
                    'title_contains' => ['type' => 'string', 'description' => 'სათაურში შემავალი ტექსტი'],
                    'from' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                    'to' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                    'weekdays' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => '1=ორშაბათი ... 7=კვირა'],
                ]],
            ]],
        ];
    }

    private function runTool(User $user, string $name, array $a): array
    {
        return match ($name) {
            'find_free_time' => $this->findFreeTime($user, $a),
            'get_schedule' => $this->getSchedule($user, $a),
            'add_tasks' => $this->addTasks($user, $a['tasks'] ?? []),
            'add_recurring' => $this->addRecurring($user, $a),
            'update_task' => $this->updateTask($user, $a),
            'delete_tasks' => $this->deleteTasks($user, $a),
            default => ['error' => 'უცნობი ოპერაცია'],
        };
    }

    /** @return array{0: CarbonInterface, 1: CarbonInterface} */
    private function range(array $a): array
    {
        $from = Carbon::parse($a['from'])->startOfDay();
        $to = Carbon::parse($a['to'] ?? $a['from'])->endOfDay();
        if ($to->lt($from)) {
            $to = $from->copy()->endOfDay();
        }
        if (abs($from->diffInDays($to)) > self::MAX_RANGE_DAYS) {
            $to = $from->copy()->addDays(self::MAX_RANGE_DAYS)->endOfDay();
        }

        return [$from, $to];
    }

    private function findFreeTime(User $user, array $a): array
    {
        [$from, $to] = $this->range($a);
        $minutes = max(5, min(600, (int) ($a['duration_minutes'] ?? 45)));

        $slots = $this->freeSlots(
            $user, $from, $to, $minutes,
            $this->hhmm($a['earliest'] ?? null, '08:00'),
            $this->hhmm($a['latest'] ?? null, '22:00'),
            max(1, min(200, (int) ($a['limit'] ?? 20)))
        );

        return $slots
            ? ['duration_minutes' => $minutes, 'free' => $slots]
            : ['duration_minutes' => $minutes, 'free' => [], 'note' => 'ამ შუალედში თავისუფალი ფანჯარა ვერ მოიძებნა'];
    }

    private function hhmm(?string $v, string $default): string
    {
        return is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : $default;
    }

    /**
     * თავისუფალი ფანჯრები: დღის [earliest, latest] შუალედს აკლდება დავალებები და მუდმივი ბლოკები.
     */
    private function freeSlots(User $user, CarbonInterface $from, CarbonInterface $to, int $minutes, string $earliest, string $latest, int $limit): array
    {
        $busy = Task::where('user_id', $user->id)
            ->where('start_time', '<', $to)->where('end_time', '>', $from)
            ->get(['start_time', 'end_time'])
            ->map(fn ($t) => [Carbon::parse($t->start_time), Carbon::parse($t->end_time)])
            ->all();

        foreach ($this->schedule->blocks($user, $from, $to) as $b) {
            $busy[] = [Carbon::parse($b['start']), Carbon::parse($b['end'])];
        }
        usort($busy, fn ($x, $y) => $x[0] <=> $y[0]);

        $now = now();
        $nowRounded = $now->copy()->second(0)->addMinutes((15 - $now->minute % 15) % 15);
        $days = ScheduleService::DAYS;
        $slots = [];

        for ($day = Carbon::parse($from)->startOfDay(); $day->lte($to) && count($slots) < $limit; $day = $day->copy()->addDay()) {
            $cursor = $day->copy()->setTimeFromTimeString($earliest);
            $dayEnd = $day->copy()->setTimeFromTimeString($latest);
            if ($cursor->lt($nowRounded)) {
                $cursor = $nowRounded->copy();
            }
            if ($cursor->gte($dayEnd)) {
                continue;
            }

            foreach ($busy as [$bs, $be]) {
                if ($be->lte($cursor) || $bs->gte($dayEnd)) {
                    continue;
                }
                if ($bs->gt($cursor)) {
                    $this->pushSlot($slots, $cursor, $bs, $minutes, $days);
                }
                if ($be->gt($cursor)) {
                    $cursor = $be->copy();
                }
                if ($cursor->gte($dayEnd)) {
                    break;
                }
            }

            if ($cursor->lt($dayEnd)) {
                $this->pushSlot($slots, $cursor, $dayEnd, $minutes, $days);
            }
        }

        return array_slice($slots, 0, $limit);
    }

    private function pushSlot(array &$slots, CarbonInterface $a, CarbonInterface $b, int $minutes, array $days): void
    {
        $len = (int) abs($a->diffInMinutes($b));
        if ($len < $minutes) {
            return;
        }

        $slots[] = [
            'date' => $a->format('Y-m-d'),
            'weekday' => $days[$a->dayOfWeekIso] ?? '',
            'from' => $a->format('H:i'),
            'to' => $b->format('H:i'),
            'free_minutes' => $len,
        ];
    }

    private function getSchedule(User $user, array $a): array
    {
        [$from, $to] = $this->range($a);
        $days = ScheduleService::DAYS;

        $tasks = Task::where('user_id', $user->id)
            ->where('start_time', '<=', $to)->where('end_time', '>=', $from)
            ->orderBy('start_time')->limit(2000)->get()
            ->map(fn ($t) => [
                'id' => $t->id, 'title' => $t->title, 'type' => $t->type,
                'weekday' => $days[$t->start_time->dayOfWeekIso] ?? '',
                'start' => $t->start_time->format('Y-m-d H:i'), 'end' => $t->end_time->format('H:i'),
                'done' => $t->is_completed,
            ])->all();

        $busy = array_map(fn ($b) => [
            'kind' => $b['kind'], 'label' => $b['label'],
            'start' => $b['start']->format('Y-m-d H:i'), 'end' => $b['end']->format('H:i'),
        ], $this->schedule->blocks($user, $from, $to));

        return ['tasks' => $tasks, 'recurring_busy' => $busy];
    }

    private function addTasks(User $user, array $items): array
    {
        $withAlternatives = count($items) <= 20; // დიდ სიაზე ალტერნატივების ძებნა ზედმეტად მძიმეა
        $results = [];
        foreach ($items as $item) {
            $results[] = $this->createOne($user, is_array($item) ? $item : [], $withAlternatives);
        }

        $created = array_values(array_filter($results, fn ($r) => isset($r['id'])));
        $problems = array_values(array_filter($results, fn ($r) => ! isset($r['id'])));

        if ($created) {
            $first = $created[0];
            $line = count($created) === 1
                ? "ჩავწერე #{$first['id']} «{$first['title']}» {$first['start']}"
                : 'ჩავწერე ' . count($created) . " დავალება («{$first['title']}» …), პირველი {$first['start']}, ბოლო " . end($created)['start'];
            $this->remember($user, $line);
        }

        // დიდ სიაზე პასუხი კომპაქტურია, რომ AI-ს არ „გადაეტვირთოს“
        return [
            'created' => count($created),
            'created_items' => count($created) <= 30 ? $created : array_merge(array_slice($created, 0, 3), [['…' => (count($created) - 4) . ' კიდევ']], [end($created)]),
            'not_created' => $problems,
        ];
    }

    private function createOne(User $user, array $t, bool $withAlternatives = true): array
    {
        $title = trim((string) ($t['title'] ?? ''));
        if ($title === '') {
            return ['error' => 'სათაური აკლია'];
        }

        try {
            $start = Carbon::parse($t['start_time'] ?? '');
            $end = Carbon::parse($t['end_time'] ?? '');
        } catch (\Throwable) {
            return ['title' => $title, 'error' => 'არასწორი თარიღი'];
        }

        $end = $this->fixMidnight($start, $end);
        if ($end->lte($start)) {
            return ['title' => $title, 'error' => 'დასრულება უნდა იყოს დაწყების შემდეგ'];
        }

        $type = in_array($t['type'] ?? '', self::TYPES, true) ? $t['type'] : 'school_task';

        // წარსულში ჩაწერის დაცვა: ხშირად AI 23:40-ს 11:40-ად კითხულობს
        if (empty($t['force']) && $end->lte(now())) {
            $out = ['title' => $title, 'error' => 'ეს დრო უკვე გასულია (' . $start->format('Y-m-d H:i') . ')'];
            $pm = $start->copy()->addHours(12);
            if ($start->hour < 12 && $pm->gt(now())) {
                $out['maybe_meant'] = $pm->format('Y-m-d H:i') . ' – ' . $end->copy()->addHours(12)->format('Y-m-d H:i');
                $out['hint'] = 'სავარაუდოდ საღამოს დრო იგულისხმებოდა — სცადე maybe_meant';
            }

            return $out;
        }

        if (empty($t['force'])) {
            $conf = $this->schedule->conflicts($user, $start, $end, $type, null, ! empty($t['allow_school_hours']));
            if ($conf) {
                $out = ['title' => $title, 'start' => $start->format('Y-m-d H:i'), 'conflict_with' => $conf];
                if ($withAlternatives) {
                    $out['free_alternatives'] = $this->freeSlots(
                        $user, $start->copy()->startOfDay(), $start->copy()->addDays(2)->endOfDay(),
                        (int) abs($start->diffInMinutes($end)), '08:00', '22:00', 4
                    );
                }

                return $out;
            }
        }

        $task = Task::create([
            'user_id' => $user->id,
            'title' => mb_substr($title, 0, 255),
            'description' => isset($t['description']) ? mb_substr((string) $t['description'], 0, 1000) : null,
            'type' => $type,
            'start_time' => $start,
            'end_time' => $end,
            'is_completed' => false,
        ]);

        Usage::log('task_ai', $user->id);

        return ['id' => $task->id, 'title' => $title, 'start' => $start->format('Y-m-d H:i'), 'end' => $end->format('H:i')];
    }

    /**
     * ქართული სასაუბრო დროის ამოცნობა. თითოეული გამოთქმა იქცევა უახლოეს მომავალ დროდ;
     * მეორე გამოთქმა ითვლება პირველის შემდეგ (ასე „თორმეტზე“ 23:50-ის შემდეგ = 00:00 შემდეგი დღის).
     *
     * @return array<int, array{phrase:string, at:Carbon}>
     */
    private function resolveSpokenTimes(string $text): array
    {
        $text = mb_strtolower($text);
        $hours = ['თერთმეტ' => 11, 'თორმეტ' => 12, 'ერთ' => 1, 'ორ' => 2, 'სამ' => 3, 'ოთხ' => 4, 'ხუთ' => 5,
            'ექვს' => 6, 'შვიდ' => 7, 'რვ' => 8, 'ცხრ' => 9, 'ათ' => 10];
        $mins = ['ოცდაათ' => 30, 'ოცდახუთ' => 25, 'თხუთმეტ' => 15, 'ნახევარ' => 30, 'ოც' => 20, 'ათ' => 10, 'ხუთ' => 5];

        $H = '(თერთმეტ|თორმეტ|ერთ|ორ|სამ|ოთხ|ხუთ|ექვს|შვიდ|რვ|ცხრ|ათ|\d{1,2})(?:ა|ი)?';
        $M = '(\d{1,2}|ოცდაათ|ოცდახუთ|თხუთმეტ|ნახევარ|ოც|ათ|ხუთ)(?:ი)?';
        $B = '(?<!\p{L})';

        $toH = fn ($v) => ctype_digit($v) ? (int) $v : ($hours[$v] ?? null);
        $toM = fn ($v) => ctype_digit($v) ? (int) $v : ($mins[$v] ?? null);

        $patterns = [
            // „თორმეტს (რომ) ათი (წუთი) (რომ) (და)აკლდება/აკლია“ → 11:50
            ['re' => "/{$B}{$H}(?:-?ს)\s+(?:რომ\s+)?{$M}\s*(?:წუთ\S*\s*)?(?:რომ\s+)?(?:და)?აკლ\S*/u",
                'fn' => fn ($m) => [$toH($m[1]), -$toM($m[2])]],
            // „ხუთის ნახევარი“ → 4:30
            ['re' => "/{$B}{$H}(?:-?ის)\s+ნახევ\S*/u",
                'fn' => fn ($m) => [$toH($m[1]) - 1, 30]],
            // „სამის თხუთმეტი წუთი“ → 2:15
            ['re' => "/{$B}{$H}(?:-?ის)\s+{$M}\s*წუთ\S*/u",
                'fn' => fn ($m) => [$toH($m[1]) - 1, $toM($m[2])]],
            // „თორმეტზე“, „12-ზე“, „რვა საათზე“
            ['re' => "/{$B}{$H}\s*(?:-?ზე|\s*საათზე)(?!\p{L})/u",
                'fn' => fn ($m) => [$toH($m[1]), 0]],
        ];

        $found = [];
        $taken = [];
        foreach ($patterns as $p) {
            if (! preg_match_all($p['re'], $text, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($all as $m) {
                $pos = $m[0][1];
                $len = strlen($m[0][0]);
                foreach ($taken as [$a, $b]) {
                    if ($pos < $b && $pos + $len > $a) {
                        continue 2; // უკვე ამოცნობილი ფრაგმენტის ნაწილია
                    }
                }
                [$h, $mm] = ($p['fn'])(array_map(fn ($x) => $x[0], $m));
                if ($h === null || $mm === null || $h < 0 || $h > 24) {
                    continue;
                }
                $taken[] = [$pos, $pos + $len];
                $found[] = ['pos' => $pos, 'phrase' => trim($m[0][0]), 'h' => $h, 'm' => $mm];
            }
        }

        usort($found, fn ($a, $b) => $a['pos'] <=> $b['pos']);

        $base = now()->subMinutes(5);
        $out = [];
        foreach ($found as $f) {
            $at = $this->nearestFuture($f['h'], $f['m'], $base);
            $out[] = ['phrase' => $f['phrase'], 'at' => $at];
            $base = $at->copy()->addMinute();
        }

        return $out;
    }

    /** საათი 12-საათიანი ფორმით (ან 13–24) → უახლოესი მომავალი მომენტი $after-ის შემდეგ */
    private function nearestFuture(int $h, int $m, CarbonInterface $after): Carbon
    {
        $total = $h * 60 + $m; // $m შეიძლება უარყოფითი იყოს („აკლია“)
        $offsets = $h > 12 ? [$total] : [$total, $total + 720];

        $best = null;
        for ($day = 0; $day <= 2; $day++) {
            foreach ($offsets as $o) {
                $c = Carbon::parse($after->format('Y-m-d'))->addDays($day)->addMinutes($o);
                if ($c->gte($after) && (! $best || $c->lt($best))) {
                    $best = $c;
                }
            }
        }

        return $best ?? Carbon::parse($after)->addMinutes(1);
    }

    /**
     * შუაღამის გადაკვეთა: თუ დასრულება იმავე თარიღით წერია და დაწყებაზე ადრეა
     * (მაგ. 2026-12-09 23:40 → 2026-12-09 00:00), იგულისხმება შემდეგი დღე.
     */
    private function fixMidnight(CarbonInterface $start, CarbonInterface $end): CarbonInterface
    {
        if ($end->lte($start) && $end->isSameDay($start)) {
            $next = $end->copy()->addDay();
            if ($next->gt($start) && abs($start->diffInHours($next)) <= 12) {
                return $next;
            }
        }

        return $end;
    }

    private function updateTask(User $user, array $a): array
    {
        $task = Task::where('user_id', $user->id)->find($a['id'] ?? 0);
        if (! $task) {
            return ['error' => 'დავალება ვერ მოიძებნა'];
        }

        $data = [];
        if (array_key_exists('title', $a) && trim((string) $a['title']) !== '') {
            $data['title'] = mb_substr(trim((string) $a['title']), 0, 255);
        }
        if (array_key_exists('description', $a)) {
            $data['description'] = $a['description'] === null ? null : mb_substr((string) $a['description'], 0, 1000);
        }
        if (isset($a['type']) && in_array($a['type'], self::TYPES, true)) {
            $data['type'] = $a['type'];
        }
        if (isset($a['is_completed'])) {
            $data['is_completed'] = (bool) $a['is_completed'];
        }

        try {
            $start = isset($a['start_time']) ? Carbon::parse($a['start_time']) : $task->start_time;
            $end = isset($a['end_time']) ? Carbon::parse($a['end_time']) : $task->end_time;
        } catch (\Throwable) {
            return ['error' => 'არასწორი თარიღი'];
        }

        // თუ მხოლოდ დაწყება შეიცვალა, ხანგრძლივობა შევინარჩუნოთ
        if (isset($a['start_time']) && ! isset($a['end_time'])) {
            $end = $start->copy()->addMinutes((int) abs($task->start_time->diffInMinutes($task->end_time)));
        }

        if (isset($a['start_time']) || isset($a['end_time'])) {
            $end = $this->fixMidnight($start, $end);
            if ($end->lte($start)) {
                return ['error' => 'დასრულება უნდა იყოს დაწყების შემდეგ'];
            }
            if (empty($a['force'])) {
                $conf = $this->schedule->conflicts($user, $start, $end, $data['type'] ?? $task->type, $task->id, ! empty($a['allow_school_hours']));
                if ($conf) {
                    return [
                        'id' => $task->id,
                        'conflict_with' => $conf,
                        'free_alternatives' => $this->freeSlots(
                            $user, $start->copy()->startOfDay(), $start->copy()->addDays(2)->endOfDay(),
                            (int) abs($start->diffInMinutes($end)), '08:00', '22:00', 4
                        ),
                    ];
                }
            }
            $data['start_time'] = $start;
            $data['end_time'] = $end;
            $data['notified_at'] = null; // ახალ დროზე შეხსენება თავიდან გაიგზავნოს
            $data['start_notified_at'] = null;
            $data['notify_count'] = 0;
        }

        $task->update($data);

        $this->remember($user, "შევცვალე #{$task->id} «{$task->title}»"
            . (isset($data['start_time']) ? ' → ' . $start->format('Y-m-d H:i') : '')
            . (isset($data['is_completed']) ? ($data['is_completed'] ? ' (შესრულებულად მოინიშნა)' : ' (შეუსრულებლად მოინიშნა)') : ''));

        return ['updated' => $task->id, 'start' => $task->start_time->format('Y-m-d H:i'), 'end' => $task->end_time->format('H:i')];
    }

    private function deleteTasks(User $user, array $a): array
    {
        $q = Task::where('user_id', $user->id);
        $hasFilter = false;

        $ids = array_values(array_filter(array_map('intval', (array) ($a['ids'] ?? []))));
        if ($ids) {
            $q->whereIn('id', $ids);
            $hasFilter = true;
        }
        if (trim((string) ($a['title_contains'] ?? '')) !== '') {
            $q->where('title', 'like', '%' . addcslashes(trim($a['title_contains']), '%_\\') . '%');
            $hasFilter = true;
        }
        try {
            if (! empty($a['from'])) {
                $q->where('start_time', '>=', Carbon::parse($a['from'])->startOfDay());
                $hasFilter = true;
            }
            if (! empty($a['to'])) {
                $q->where('start_time', '<=', Carbon::parse($a['to'])->endOfDay());
                $hasFilter = true;
            }
        } catch (\Throwable) {
            return ['error' => 'არასწორი თარიღი'];
        }

        if (! $hasFilter) {
            return ['error' => 'მიუთითე ids ან ფილტრი (title_contains / from / to)'];
        }

        $tasks = $q->get(['id', 'title', 'start_time']);

        $weekdays = array_map('intval', (array) ($a['weekdays'] ?? []));
        if ($weekdays) {
            $tasks = $tasks->filter(fn ($t) => in_array($t->start_time->dayOfWeekIso, $weekdays, true))->values();
        }

        $deleted = 0;
        foreach ($tasks->pluck('id')->chunk(1000) as $chunk) {
            $deleted += Task::where('user_id', $user->id)->whereIn('id', $chunk->all())->delete();
        }

        if ($deleted) {
            $this->remember($user, "წავშალე {$deleted}: "
                . $tasks->take(5)->map(fn ($t) => "#{$t->id} «{$t->title}»")->implode(', ')
                . ($tasks->count() > 5 ? ' და კიდევ ' . ($tasks->count() - 5) : ''));
        }

        return ['deleted' => $deleted, 'ids' => $tasks->count() <= 50 ? $tasks->pluck('id')->all() : '(' . $tasks->count() . ' ცალი)'];
    }

    /**
     * გამეორებადი დავალება: თარიღებს კოდი ითვლის, AI მხოლოდ წესს აძლევს.
     */
    private function addRecurring(User $user, array $a): array
    {
        $title = trim((string) ($a['title'] ?? ''));
        if ($title === '') {
            return ['error' => 'სათაური აკლია'];
        }

        $weekdays = array_values(array_unique(array_filter(
            array_map('intval', (array) ($a['weekdays'] ?? [])),
            fn ($d) => $d >= 1 && $d <= 7
        )));
        if (! $weekdays) {
            return ['error' => 'კვირის დღეები აკლია (1=ორშაბათი … 7=კვირა)'];
        }

        $st = $this->hhmm($a['start_time'] ?? null, '');
        $et = $this->hhmm($a['end_time'] ?? null, '');
        // $et < $st დასაშვებია — ნიშნავს, რომ შუაღამეს გადადის (მაგ. 23:30–00:15); createOne თვითონ გაასწორებს
        if ($st === '' || $et === '' || $et === $st) {
            return ['error' => 'საათები არასწორია (HH:MM, დასრულება დაწყების შემდეგ)'];
        }

        try {
            $from = Carbon::parse($a['from_date'] ?? now()->toDateString())->startOfDay();
            $until = ! empty($a['until_date']) ? Carbon::parse($a['until_date'])->endOfDay() : null;
        } catch (\Throwable) {
            return ['error' => 'არასწორი თარიღი'];
        }

        $count = isset($a['count']) ? max(1, (int) $a['count']) : null;
        if (! $until && ! $count) {
            return ['error' => 'მიუთითე until_date ან count'];
        }

        $skip = array_flip(array_map(fn ($d) => substr(trim((string) $d), 0, 10), (array) ($a['skip_dates'] ?? [])));
        $days = ScheduleService::DAYS;
        $hardStop = $from->copy()->addYears(3);

        $created = [];
        $skipped = [];
        $n = 0;

        for ($d = $from->copy(); $d->lte($hardStop); $d = $d->copy()->addDay()) {
            if ($until && $d->gt($until)) {
                break;
            }
            if (($count && $n >= $count) || $n >= self::MAX_OCCURRENCES) {
                break;
            }
            if (! in_array($d->dayOfWeekIso, $weekdays, true)) {
                continue;
            }

            $date = $d->format('Y-m-d');
            if (isset($skip[$date])) {
                continue;
            }
            $n++;

            $r = $this->createOne($user, [
                'title' => $title,
                'description' => $a['description'] ?? null,
                'type' => $a['type'] ?? 'tutor',
                'start_time' => "{$date} {$st}",
                'end_time' => "{$date} {$et}",
                'allow_school_hours' => $a['allow_school_hours'] ?? false,
                'force' => $a['force'] ?? false,
            ], false);

            if (isset($r['id'])) {
                $created[] = $date;
            } else {
                $skipped[] = ['date' => $date, 'weekday' => $days[$d->dayOfWeekIso] ?? '', 'reason' => $r['conflict_with'] ?? $r['error'] ?? null];
            }
        }

        if ($created) {
            $wd = collect($weekdays)->map(fn ($w) => $days[$w] ?? $w)->implode(', ');
            $this->remember($user, "ჩავწერე სერია «{$title}» ({$wd}, {$st}–{$et}): " . count($created) . " ცალი, {$created[0]} – " . end($created));
        }

        return [
            'created' => count($created),
            'first_date' => $created[0] ?? null,
            'last_date' => $created ? end($created) : null,
            'skipped_due_to_conflict' => count($skipped),
            'skipped' => array_slice($skipped, 0, 40),
        ];
    }

    /**
     * კომპაქტური კალენდარი: ყოველ თვეზე — რომელი რიცხვები მოდის რომელ კვირის დღეზე.
     */
    private function yearCalendar(CarbonInterface $now, array $days): string
    {
        $lines = [];
        $start = $now->copy()->startOfMonth();

        for ($m = 0; $m < 13; $m++) {
            $month = $start->copy()->addMonthsNoOverflow($m);
            $byDay = [];
            for ($d = $month->copy(); $d->month === $month->month; $d = $d->copy()->addDay()) {
                $byDay[$d->dayOfWeekIso][] = $d->day;
            }

            $parts = [];
            foreach (range(1, 7) as $w) {
                $parts[] = ($days[$w] ?? $w) . ': ' . implode(',', $byDay[$w] ?? []);
            }

            $lines[] = $month->format('Y-m') . ' (' . self::MONTHS[$month->month] . ') — ' . implode(' | ', $parts);
        }

        return implode("\n", $lines);
    }
}