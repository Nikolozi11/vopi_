<?php

namespace App\Livewire\Dashboard;

use App\Models\AiAnalyticsReport;
use App\Services\AiAnalyticsService;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;

class AnalyticsPage extends Component
{
    public array $stats = [];
    public array $report = [];
    public ?string $reportDate = null;
    public bool $refreshedToday = false;
    public string $limitMessage = '';

    public function mount(AiAnalyticsService $analytics): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        $today = now()->toDateString();
        $this->stats = $analytics->gatherSystemWideAnalytics();

        if (! Schema::hasTable('ai_analytics_reports')) {
            $this->report = $analytics->buildFallbackReport($this->stats);
            return;
        }

        $latest = AiAnalyticsReport::where('user_id', $user->id)
            ->orderByDesc('report_date')
            ->first();

        if ($latest) {
            $this->report = $this->normalizeReport($latest->report, $this->stats, $analytics);
            $this->reportDate = $latest->report_date ? (string) $latest->report_date : null;

            if ($this->reportDate === $today && (bool) ($latest->refreshed_today ?? false)) {
                $this->refreshedToday = true;
            }
        } else {
            $this->report = $analytics->buildFallbackReport($this->stats);
        }
    }

    public function refreshReport(AiAnalyticsService $analytics): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        $today = now()->toDateString();
        $this->stats = $analytics->gatherSystemWideAnalytics();

        if (! Schema::hasTable('ai_analytics_reports')) {
            $this->limitMessage = 'ანალიტიკის ცხრილი ჯერ არ არის შექმნილი.';
            return;
        }

        $existingToday = AiAnalyticsReport::where('user_id', $user->id)
            ->where('report_date', $today)
            ->first();

        if ($existingToday && (bool) ($existingToday->refreshed_today ?? false)) {
            $this->refreshedToday = true;
            $this->limitMessage = 'დღეს უკვე განაახლე AI შეფასება (1/1). ხვალ კვლავ შეძლებ განახლებას.';
            return;
        }

        $raw = $analytics->generateAiReport($this->stats);
        $generated = $this->normalizeReport($raw, $this->stats, $analytics);

        AiAnalyticsReport::updateOrCreate(
            ['user_id' => $user->id, 'report_date' => $today],
            [
                'report' => json_encode($generated, JSON_UNESCAPED_UNICODE),
                'refreshed_today' => true,
            ]
        );

        $this->report = $generated;
        $this->reportDate = $today;
        $this->refreshedToday = true;
        $this->limitMessage = 'AI შეფასება და რჩევები განახლდა ყველა მომხმარებლის მონაცემებზე დაყრდნობით.';
    }

    private function isBrokenOrLegacy(string $text): bool
    {
        $trimmed = trim($text);
        if ($trimmed === '' || mb_strlen($trimmed) < 20) {
            return true;
        }

        if (str_contains($trimmed, '·') || preg_match('/\b\d+\s*(წთ|სთ)\b/u', $trimmed)) {
            return true;
        }

        if (str_contains($trimmed, 'Vopi-ის სასწავლო სტატისტიკა')) {
            return true;
        }

        return false;
    }

    private function normalizeReport(mixed $raw, array $stats, AiAnalyticsService $analytics): array
    {
        $data = $raw;
        for ($i = 0; $i < 3; $i++) {
            if (is_string($data)) {
                $decoded = json_decode($data, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $data = $decoded;
                } else {
                    break;
                }
            }
        }

        $fallback = $analytics->buildFallbackReport($stats);

        if (! is_array($data)) {
            return $fallback;
        }

        $summary = is_string($data['summary'] ?? null) ? trim($data['summary']) : '';
        if ($this->isBrokenOrLegacy($summary)) {
            return $fallback;
        }

        $headline = is_string($data['headline'] ?? null) && ! $this->isBrokenOrLegacy($data['headline'])
            ? trim($data['headline'])
            : $fallback['headline'];

        $defaultBadges = ['პრიორიტეტი', 'რიტმი', 'ფოკუსი'];
        $tips = [];
        if (isset($data['tips']) && is_array($data['tips'])) {
            foreach ($data['tips'] as $idx => $item) {
                if (is_array($item) && ! empty($item['text']) && ! $this->isBrokenOrLegacy((string) $item['text'])) {
                    $tips[] = [
                        'badge' => (string) ($item['badge'] ?? ($defaultBadges[$idx] ?? 'რჩევა')),
                        'title' => (string) ($item['title'] ?? 'რჩევა #' . ($idx + 1)),
                        'text' => trim((string) $item['text']),
                    ];
                } elseif (is_string($item) && ! $this->isBrokenOrLegacy($item)) {
                    $tips[] = [
                        'badge' => $defaultBadges[$idx] ?? 'რჩევა',
                        'title' => 'რჩევა #' . ($idx + 1),
                        'text' => trim($item),
                    ];
                }
            }
        }

        if (empty($tips)) {
            $tips = $fallback['tips'];
        }

        $sourceRaw = is_string($data['source'] ?? null) ? $data['source'] : 'local';

        return [
            'source' => in_array($sourceRaw, ['ai', 'local'], true) ? $sourceRaw : 'local',
            'headline' => $headline,
            'summary' => $summary,
            'tips' => array_slice($tips, 0, 3),
        ];
    }

    public function render()
    {
        return view('livewire.dashboard.analytics-page')->layout('layouts.app');
    }
}
