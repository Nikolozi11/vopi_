<?php

namespace App\Services;

use App\Models\Task;
use App\Models\User;
use App\Support\Usage;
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
    private const MAX_ROUNDS = 8;         // tool-ების რაუნდები ერთ შეტყობინებაზე
    private const HISTORY_LIMIT = 20;     // რამდენი შეტყობინება ახსოვს საუბრიდან
    private const MEMORY_LIMIT = 20;      // რამდენი ბოლო მოქმედება ახსოვს
    private const MAX_RANGE_DAYS = 400;   // get_schedule / find_free_time — მთელი წელი და ცოტა მეტი
    private const MAX_OCCURRENCES = 2000; // მხოლოდ შეცდომისგან დაცვა

    private const GROQ_FALLBACK_MODELS = [
        'openai/gpt-oss-120b',
        'openai/gpt-oss-20b',
    ];

    private const FALLBACK_FREE_MODELS = [
        'nvidia/nemotron-3.5-lightning:free',
        'google/gemma-4-31b-it:free',
        'google/gemma-4-26b-a4b-it:free',
        'scaledown/toolcall-fast:free',
        'nvidia/nemotron-3.5-super-vl:free',
    ];

    public function __construct(private ScheduleService $schedule)
    {
    }

    /**
     * @param array<int, array{sender:string,text:string}> $history ბოლო ელემენტი = ახალი შეტყობინება
     */
    public function chat(User $user, array $history, ?string $imageDataUri = null): string
    {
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
                $messages[] = ['role' => 'assistant' === $role ? 'assistant' : 'user', 'content' => $text];
            }
        }

        $times = $this->resolveSpokenTimes($lastText);
        if ($times) {
            $lines = array_map(
                fn ($t) => "„{$t['phrase']}“ → {$t['at']->format('Y-m-d H:i')} (" . ScheduleService::DAYS[$t['at']->dayOfWeekIso] . ')',
                $times
            );
            $hint = "სისტემამ ზუსტად გამოთვალა მოსწავლის ბოლო შეტყობინებაში ნახსენები დროები (უახლოესი მომავალი). გამოიყენე ზუსტად ეს და თავიდან ნუ გამოთვლი:\n"
                . implode("\n", $lines);
            if (count($times) >= 2) {
                $hint .= "\nთუ ეს დაწყება და დასრულებაა, ხანგრძლივობა = მათ შორის სხვაობა.";
            }
            $messages[] = ['role' => 'system', 'content' => $hint];
        }

        for ($round = 0; $round < self::MAX_ROUNDS; $round++) {
            $msg = $this->request($messages, true);
            $calls = $msg['tool_calls'] ?? [];

            if (! $calls) {
                return $this->finalText($msg);
            }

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
                        ? ['status' => 'not_confirmed', 'note' => 'უხეშობა არ დადასტურდა. მოთხოვნა ჩვეულებრივად შეასრულე.']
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

        $messages[] = ['role' => 'system', 'content' => 'შეაჯამე მოსწავლისთვის მოკლედ, რა გაკეთდა და რა დარჩა.'];

        return $this->finalText(
            $this->request($messages, false),
            'ნაწილი შევასრულე — გადახედე განრიგს და მითხარი, რა დავამატო.'
        );
    }

    private function groqModels(): array
    {
        $configured = trim((string) config('services.groq.model', ''));
        $models = [];

        if ($configured !== '') {
            $models[] = $configured;
        }

        foreach (self::GROQ_FALLBACK_MODELS as $m) {
            if (! in_array($m, $models, true)) {
                $models[] = $m;
            }
        }

        return $models;
    }

    private function requestGroq(array $messages, bool $allowTools, ?string &$lastError): ?array
    {
        $groqKey = trim((string) config('services.groq.key', ''));
        if ($groqKey === '') {
            return null;
        }

        foreach ($this->groqModels() as $model) {
            $payload = [
                'model' => $model,
                'temperature' => 0.2,
                'messages' => $messages,
            ];

            if ($allowTools) {
                $payload['tools'] = $this->tools();
                $payload['tool_choice'] = 'auto';
            }

            try {
                $response = Http::withToken($groqKey)
                    ->timeout(14)
                    ->retry(0)
                    ->post('https://api.groq.com/openai/v1/chat/completions', $payload);

                if ($response->successful()) {
                    return $response->json('choices.0.message') ?? [];
                }

                $status = $response->status();
                logger()->warning('Groq model fallback', [
                    'model' => $model,
                    'status' => $status,
                    'body' => $response->body(),
                ]);
                $lastError = "Groq HTTP {$status} ({$model})";

                if (in_array($status, [401, 403], true)) {
                    break;
                }
            } catch (\Throwable $e) {
                logger()->warning('Groq model exception', [
                    'model' => $model,
                    'error' => $e->getMessage(),
                ]);
                $lastError = "Groq: {$e->getMessage()}";
            }
        }

        return null;
    }

    private function candidateModels(bool $allowTools = true): array
    {
        $configured = trim((string) config('services.openrouter.model', ''));
        $models = [];

        if ($configured !== '' && $configured !== 'openrouter/free' && str_ends_with($configured, ':free')) {
            $models[] = $configured;
        }

        foreach (self::FALLBACK_FREE_MODELS as $m) {
            if ($m === 'scaledown/toolcall-fast:free' && ! $allowTools) {
                continue;
            }
            if (! in_array($m, $models, true)) {
                $models[] = $m;
            }
        }

        return $models;
    }

    private function request(array $messages, bool $allowTools = true): array
    {
        $lastError = null;

        if ($groqMsg = $this->requestGroq($messages, $allowTools, $lastError)) {
            return $groqMsg;
        }

        $openRouterKey = trim((string) config('services.openrouter.key', ''));
        if ($openRouterKey !== '') {
            foreach ($this->candidateModels($allowTools) as $model) {
                $timeout = str_contains($model, 'super-vl') ? 10 : 14;

                $payload = [
                    'model' => $model,
                    'temperature' => 0.2,
                    'messages' => $messages,
                ];

                if ($allowTools) {
                    $payload['tools'] = $this->tools();
                    $payload['tool_choice'] = 'auto';
                }

                try {
                    $response = Http::withToken($openRouterKey)
                        ->withHeaders([
                            'HTTP-Referer' => config('app.url'),
                            'X-Title' => config('app.name'),
                        ])
                        ->timeout($timeout)
                        ->retry(0)
                        ->post('https://openrouter.ai/api/v1/chat/completions', $payload);

                    if ($response->successful()) {
                        return $response->json('choices.0.message') ?? [];
                    }

                    $status = $response->status();
                    logger()->warning('OpenRouter model fallback', [
                        'model' => $model,
                        'status' => $status,
                        'body' => $response->body(),
                    ]);
                    $lastError = "HTTP {$status} ({$model})";

                    if (in_array($status, [401, 403], true)) {
                        break;
                    }
                } catch (\Throwable $e) {
                    logger()->warning('OpenRouter model exception', [
                        'model' => $model,
                        'error' => $e->getMessage(),
                    ]);
                    $lastError = $e->getMessage();
                }
            }
        }

        logger()->error('AI Chat Error: AI request failed', ['last_error' => $lastError]);
        throw new \RuntimeException('AI request failed');
    }

    private function finalText(array $msg, string $fallback = 'მზადაა! ✅'): string
    {
        $clean = $this->sanitizeReply((string) ($msg['content'] ?? ''));

        return $clean !== '' ? $clean : $fallback;
    }

    private function sanitizeReply(string $text): string
    {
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

        $locksKey = "ai_mod_locks:{$user->id}";
        $locks = (int) Cache::get($locksKey, 0);
        $minutes = [15, 60, 180, 1440][min($locks, 3)];
        Cache::put($locksKey, $locks + 1, now()->addDays(7));

        $until = now()->addMinutes($minutes);
        Cache::put("ai_mod_lock:{$user->id}", $until->timestamp, $until);
        Cache::forget($key);

        return '🔒 სამწუხაროდ, უხეში სიტყვების გამო ჩატი დაიბლოკა ' . $this->humanMinutes($minutes)
            . '-ით (' . $until->format('H:i') . '-მდე). დაისვენე და მერე ერთად გავაგრძელოთ 🙂';
    }

    public function lockedUntil(User $user): ?Carbon
    {
        $ts = Cache::get("ai_mod_lock:{$user->id}");

        return $ts && $ts > now()->timestamp ? Carbon::createFromTimestamp($ts, config('app.timezone')) : null;
    }

    private function judgeRudeness(string $text, string $quote): ?string
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }

        $prompt = <<<'P'
შენ ხარ მკაცრი, მაგრამ სამართლიანი მოდერატორი სასკოლო აპლიკაციაში.
დაადგინე, შეიცავს თუ არა ეს ერთი შეტყობინება რეალურ უწმაწურ სიტყვას, გინებას ან შეურაცხყოფას.
rude = true მხოლოდ 100%-იანი დარწმუნებისას (გინება/უწმაწური სიტყვა = "severe", პირდაპირი შეურაცხყოფა/ლანძღვა = "mild").
ჩვეულებრივი გაბრაზება, წუწუნი ან უკმაყოფილება შეურაცხყოფის გარეშე -> rude = false.
უპასუხე მხოლოდ JSON-ით: {"rude": true|false, "severity": "mild"|"severe"|null, "quote": "..."}
P;

        $judgeMessages = [
            ['role' => 'system', 'content' => $prompt],
            ['role' => 'user', 'content' => "შეტყობინება:\n<<<\n{$text}\n>>>"],
        ];

        $raw = '';
        try {
            $groqKey = trim((string) config('services.groq.key', ''));
            if ($groqKey !== '') {
                $response = Http::withToken($groqKey)
                    ->timeout(12)
                    ->retry(0)
                    ->post('https://api.groq.com/openai/v1/chat/completions', [
                        'model' => config('services.groq.model', 'openai/gpt-oss-120b'),
                        'temperature' => 0,
                        'response_format' => ['type' => 'json_object'],
                        'messages' => $judgeMessages,
                    ]);
                if ($response->successful()) {
                    $raw = (string) $response->json('choices.0.message.content', '');
                }
            }

            if ($raw === '') {
                $openRouterKey = trim((string) config('services.openrouter.key', ''));
                if ($openRouterKey === '') {
                    return null;
                }
                $response = Http::withToken($openRouterKey)
                    ->withHeaders(['HTTP-Referer' => config('app.url'), 'X-Title' => config('app.name')])
                    ->timeout(12)
                    ->retry(0)
                    ->post('https://openrouter.ai/api/v1/chat/completions', [
                        'model' => config('services.openrouter.moderation_model', 'google/gemma-4-31b-it:free'),
                        'temperature' => 0,
                        'response_format' => ['type' => 'json_object'],
                        'messages' => $judgeMessages,
                    ]);

                $raw = (string) $response->json('choices.0.message.content', '');
            }
        } catch (\Throwable $e) {
            logger()->warning('Moderation judge failed: ' . $e->getMessage());

            return null;
        }

        if (preg_match('/\{.*\}/su', $raw, $m)) {
            $raw = $m[0];
        }
        $v = json_decode($raw, true);

        if (! is_array($v) || ($v['rude'] ?? false) !== true) {
            return null;
        }

        $judgeQuote = trim((string) ($v['quote'] ?? ''));
        if ($judgeQuote === '' || ! $this->textContains($text, $judgeQuote)) {
            return null;
        }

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
            ->orderBy('start_time')->limit(50)->get()
            ->map(fn ($t) => "#{$t->id} | " . $t->start_time->format('Y-m-d') . ' (' . ($days[$t->start_time->dayOfWeekIso] ?? '') . ') '
                . $t->start_time->format('H:i') . '–' . $t->end_time->format('H:i') . " | {$t->title} | {$t->type}"
                . ($t->is_completed ? ' | შესრულებულია' : ''))
            ->implode("\n") ?: '(ცარიელია)';

        $avgHours = $p->avg_study_hours_per_day ?? 2;
        $avgMin = $p->avg_minutes_per_subject ?? 45;
        $now = now();
        $today = $now->format('Y-m-d H:i') . ' (' . $days[$now->dayOfWeekIso] . ')';

        $calendar = collect(range(0, 13))->map(function ($i) use ($now, $days) {
            $d = $now->copy()->addDays($i);
            $tag = $i === 0 ? ' ← დღეს' : ($i === 1 ? ' ← ხვალ' : ($i === 2 ? ' ← ზეგ' : ''));
            return $d->format('Y-m-d') . ' — ' . $days[$d->dayOfWeekIso] . $tag;
        })->implode("\n");

        $memory = collect(Cache::get($this->memoryKey($user), []))->implode("\n") ?: '(ჯერ არაფერი)';

        return <<<PROMPT
შენ ხარ მოსწავლის მხიარული, ცოცხალი, მეგობრული და სწრაფი სასწავლო ასისტენტი. ესაუბრე ქართულად (თუ ინგლისურად მოგწერს — ინგლისურად). არასდროს ახსენო კოდი, ბაზა ან ტექნიკური დეტალები. მიმართე „შენ“ ფორმით, წერე გამართული ქართულით, უცხო დამწერლობის სიმბოლოების გარეშე.

ახლა: {$today}

უახლოესი 14 დღე:
{$calendar}

პროფილი:
- დღიური მეცადინეობის ლიმიტი: {$avgHours} სთ; ერთ საგანზე: {$avgMin} წთ
- სკოლა: {$school}
- რეპეტიტორები:
{$tutors}
- წრეები/ჰობი:
{$acts}

დაგეგმილი დავალებები (14 დღე):
{$upcoming}

ბოლო მოქმედებები:
{$memory}

წესები:
1. მოსწავლის დასახელებულ დროს ჩაწერე ზუსტად (ხანგრძლივობა თუ არ თქვა — {$avgMin} წთ). წარსულ დროზე არ ჩაწერო; საღამოს/მომავლის ვარიანტი აირჩიე. შუაღამეზე გადასვლისას end_time შემდეგი დღის თარიღით მიუთითე.
2. თუ დრო არ უთქვამს, მოძებნე find_free_time-ით (სკოლის შემდეგ, 22:00-მდე, დღიური ლიმიტით).
3. „საგანი გვ. X №Y“ შემთხვევაში title = საგანი, description = გვერდი/ნომერი.
4. კონფლიქტისას (conflict_with — მათ შორის სკოლის დროსთან დამთხვევისას) აჩვენე რას ემთხვევა და შესთავაზე 1–2 ალტერნატივა. force=true / allow_school_hours=true მხოლოდ პირდაპირი მოთხოვნისას.
5. გამეორებად დავალებებზე გამოიყენე add_recurring (weekdays, start_time, end_time, until_date ან count).
6. წასაშლელად/შესაცვლელად გამოიყენე delete_tasks / update_task. ფოტოდან ამოიკითხე დავალებები და ჩაწერე.
7. უხეშ/უწმაწურ სიტყვებზე გამოიძახე report_rudeness. ჩვეულებრივ გაბრაზებას ნუ დასჯი.
8. უპასუხე მოკლედ, ბუნებრივად და კონკრეტულად — რა და როდის ჩაიწერა ან შეიცვალა.
PROMPT;
    }

    // ------------------------------------------------------------------ tools

    private function tools(): array
    {
        $taskProps = [
            'title' => ['type' => 'string', 'description' => 'საგანი ან დავალება'],
            'description' => ['type' => 'string', 'description' => 'გვერდი, ნომერი, დეტალები'],
            'type' => ['type' => 'string', 'enum' => self::TYPES],
            'start_time' => ['type' => 'string', 'description' => 'YYYY-MM-DD HH:MM'],
            'end_time' => ['type' => 'string', 'description' => 'YYYY-MM-DD HH:MM'],
        ];

        return [
            ['type' => 'function', 'function' => [
                'name' => 'report_rudeness',
                'description' => 'უხეში ან უწმაწური მესიჯის შემთხვევაში.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'severity' => ['type' => 'string', 'enum' => ['mild', 'severe']],
                    'quote' => ['type' => 'string'],
                ], 'required' => ['severity', 'quote']],
            ]],
            ['type' => 'function', 'function' => [
                'name' => 'find_free_time',
                'description' => 'თავისუფალი დროის პოვნა.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'from' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                    'to' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                    'duration_minutes' => ['type' => 'integer'],
                    'earliest' => ['type' => 'string', 'description' => 'HH:MM'],
                    'latest' => ['type' => 'string', 'description' => 'HH:MM'],
                    'limit' => ['type' => 'integer'],
                ], 'required' => ['from', 'duration_minutes']],
            ]],
            ['type' => 'function', 'function' => [
                'name' => 'get_schedule',
                'description' => 'განრიგის ნახვა პერიოდში.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'from' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                    'to' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                ], 'required' => ['from', 'to']],
            ]],
            ['type' => 'function', 'function' => [
                'name' => 'add_tasks',
                'description' => 'ერთი ან მეტი დავალების დამატება.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'tasks' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => $taskProps + [
                        'allow_school_hours' => ['type' => 'boolean'],
                        'force' => ['type' => 'boolean'],
                    ], 'required' => ['title', 'type', 'start_time', 'end_time']]],
                ], 'required' => ['tasks']],
            ]],
            ['type' => 'function', 'function' => [
                'name' => 'add_recurring',
                'description' => 'გამეორებადი დავალების დამატება.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'title' => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                    'type' => ['type' => 'string', 'enum' => self::TYPES],
                    'weekdays' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => '1=ორშაბათი..7=კვირა'],
                    'start_time' => ['type' => 'string', 'description' => 'HH:MM'],
                    'end_time' => ['type' => 'string', 'description' => 'HH:MM'],
                    'from_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                    'until_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                    'count' => ['type' => 'integer'],
                    'skip_dates' => ['type' => 'array', 'items' => ['type' => 'string']],
                    'allow_school_hours' => ['type' => 'boolean'],
                    'force' => ['type' => 'boolean'],
                ], 'required' => ['title', 'type', 'weekdays', 'start_time', 'end_time']],
            ]],
            ['type' => 'function', 'function' => [
                'name' => 'update_task',
                'description' => 'არსებული დავალების განახლება id-ით.',
                'parameters' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']] + $taskProps + [
                    'is_completed' => ['type' => 'boolean'],
                    'allow_school_hours' => ['type' => 'boolean'],
                    'force' => ['type' => 'boolean'],
                ], 'required' => ['id']],
            ]],
            ['type' => 'function', 'function' => [
                'name' => 'delete_tasks',
                'description' => 'დავალებების წაშლა id-ებით ან ფილტრით.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
                    'title_contains' => ['type' => 'string'],
                    'from' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                    'to' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                    'weekdays' => ['type' => 'array', 'items' => ['type' => 'integer']],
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

    private function freeSlots(User $user, CarbonInterface $from, CarbonInterface $to, int $minutes, string $earliest, string $latest, int $limit): array
    {
        $busy = Task::where('user_id', $user->id)
            ->where('is_cancelled', false)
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
            ->where('is_cancelled', false)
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

    private function collectConflicts(User $user, CarbonInterface $start, CarbonInterface $end, string $type, ?int $ignoreId, bool $allowSchool): array
    {
        $conf = $this->schedule->conflicts($user, $start, $end, $type, $ignoreId, $allowSchool);
        $list = is_array($conf) ? $conf : ($conf ? [$conf] : []);

        if (! $allowSchool) {
            foreach ($this->schedule->blocks($user, $start->copy()->startOfDay(), $end->copy()->endOfDay()) as $blk) {
                if (($blk['kind'] ?? '') === 'school') {
                    $bs = Carbon::parse($blk['start']);
                    $be = Carbon::parse($blk['end']);
                    if ($bs->lt($end) && $be->gt($start)) {
                        $list[] = ($blk['label'] ?? 'სკოლა') . ' (' . $bs->format('H:i') . '–' . $be->format('H:i') . ')';
                    }
                }
            }
        }

        return array_values(array_unique(array_filter(array_map(fn ($c) => is_string($c) ? $c : json_encode($c, JSON_UNESCAPED_UNICODE), $list))));
    }

    private function addTasks(User $user, array $items): array
    {
        $withAlternatives = count($items) <= 20;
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
            $conf = $this->collectConflicts($user, $start, $end, $type, null, ! empty($t['allow_school_hours']));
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
            'occurrence_date' => $start->toDateString(),
            'start_time' => $start,
            'end_time' => $end,
            'is_completed' => false,
            'is_cancelled' => false,
        ]);

        Usage::log('task_ai', $user->id);

        return ['id' => $task->id, 'title' => $title, 'start' => $start->format('Y-m-d H:i'), 'end' => $end->format('H:i')];
    }

    /**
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
            ['re' => "/{$B}{$H}(?:-?ს)\s+(?:რომ\s+)?{$M}\s*(?:წუთ\S*\s*)?(?:რომ\s+)?(?:და)?აკლ\S*/u",
                'fn' => fn ($m) => [$toH($m[1]), -$toM($m[2])]],
            ['re' => "/{$B}{$H}(?:-?ის)\s+ნახევ\S*/u",
                'fn' => fn ($m) => [$toH($m[1]) - 1, 30]],
            ['re' => "/{$B}{$H}(?:-?ის)\s+{$M}\s*წუთ\S*/u",
                'fn' => fn ($m) => [$toH($m[1]) - 1, $toM($m[2])]],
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
                        continue 2;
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

    private function nearestFuture(int $h, int $m, CarbonInterface $after): Carbon
    {
        $total = $h * 60 + $m;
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

        if (isset($a['start_time']) && ! isset($a['end_time'])) {
            $end = $start->copy()->addMinutes((int) abs($task->start_time->diffInMinutes($task->end_time)));
        }

        if (isset($a['start_time']) || isset($a['end_time'])) {
            $end = $this->fixMidnight($start, $end);
            if ($end->lte($start)) {
                return ['error' => 'დასრულება უნდა იყოს დაწყების შემდეგ'];
            }
            if (empty($a['force'])) {
                $conf = $this->collectConflicts($user, $start, $end, $data['type'] ?? $task->type, $task->id, ! empty($a['allow_school_hours']));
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
            $data['occurrence_date'] = $start->toDateString();
            $data['start_time'] = $start;
            $data['end_time'] = $end;
            $data['notified_at'] = null;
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
        if ($st === '' || $et === '' || $et === $st) {
            return ['error' => 'საათები არასწორია (HH:MM)'];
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
}
