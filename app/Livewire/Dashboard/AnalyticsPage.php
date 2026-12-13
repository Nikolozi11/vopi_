<?php

namespace App\Livewire\Dashboard;

use App\Models\AiAnalyticsReport;
use App\Models\StudentProfile;
use App\Services\AiAnalyticsService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class AnalyticsPage extends Component
{
    public array $stats = [];
    public array $report = [];
    public bool $generating = false;
    public bool $refreshedToday = false;
    public string $limitMessage = '';

    public function mount(AiAnalyticsService $aiAnalytics): void
    {
        $user = Auth::user();
        $profile = StudentProfile::where('user_id', $user->id)->first();
        $firstName = explode(' ', trim($user->name))[0] ?? 'მოსწავლე';
        $today = now()->toDateString();

        $this->stats = $aiAnalytics->gatherStats($user->id, $profile);

        $record = AiAnalyticsReport::where('user_id', $user->id)
            ->whereDate('report_date', $today)
            ->first();

        if ($record && is_array($record->report) && ! empty($record->report['overview'])) {
            $this->report = $record->report;
            $this->refreshedToday = (bool) $record->refreshed_today;

            if ($this->refreshedToday) {
                $this->limitMessage = 'დღევანდელი AI ანალიზის განახლების ლიმიტი უკვე გამოყენებულია (დღეში 1-ხელ).';
            }

            return;
        }

        $generated = $aiAnalytics->generateAiReport($firstName, $this->stats);
        $this->report = $generated;
        $this->refreshedToday = false;

        AiAnalyticsReport::updateOrCreate(
            ['user_id' => $user->id, 'report_date' => $today],
            [
                'report' => $generated,
                'refreshed_today' => false,
            ]
        );
    }

    public function refreshReport(AiAnalyticsService $aiAnalytics): void
    {
        $user = Auth::user();
        $today = now()->toDateString();

        $record = AiAnalyticsReport::where('user_id', $user->id)
            ->whereDate('report_date', $today)
            ->first();

        if ($record && $record->refreshed_today) {
            $this->refreshedToday = true;
            $this->limitMessage = 'დღევანდელი AI ანალიზის განახლების ლიმიტი უკვე გამოყენებულია (დღეში 1-ხელ).';

            return;
        }

        $this->generating = true;
        $this->limitMessage = '';

        $profile = StudentProfile::where('user_id', $user->id)->first();
        $firstName = explode(' ', trim($user->name))[0] ?? 'მოსწავლე';

        $this->stats = $aiAnalytics->gatherStats($user->id, $profile);
        $newReport = $aiAnalytics->generateAiReport($firstName, $this->stats);
        $this->report = $newReport;

        $isAi = ($newReport['source'] ?? 'local') === 'ai';

        AiAnalyticsReport::updateOrCreate(
            ['user_id' => $user->id, 'report_date' => $today],
            [
                'report' => $newReport,
                'refreshed_today' => $isAi ? true : (bool) ($record?->refreshed_today ?? false),
            ]
        );

        if ($isAi) {
            $this->refreshedToday = true;
            $this->limitMessage = 'დღევანდელი AI განახლება გამოყენებულია — ხელახლა ხვალ შეძლებ.';
        } else {
            $this->refreshedToday = (bool) ($record?->refreshed_today ?? false);
            $this->limitMessage = 'AI ანალიზი დროებით ვერ განახლდა, ამიტომ დღევანდელი ლიმიტი არ დაიხარჯა — სცადე მოგვიანებით.';
        }

        $this->generating = false;
    }

    public function render()
    {
        return view('livewire.dashboard.analytics-page')->layout('layouts.app');
    }
}
