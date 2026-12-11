<?php

namespace App\Console\Commands;

use App\Models\Task;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class SendTaskAlarms extends Command
{
    protected $signature = 'tasks:send-alarms';

    protected $description = 'აგზავნის "მაღვიძარა" push შეტყობინებებს დავალების დაწყებასა და დასრულებაზე';

    private const MAX_REPEATS = 5;
    private const WINDOW_HOURS = 12;

    public static function stopToken(int $taskId): string
    {
        return hash_hmac('sha256', 'alarm-' . $taskId, (string) config('app.key'));
    }

    public static function doneToken(int $taskId): string
    {
        return hash_hmac('sha256', 'done-' . $taskId, (string) config('app.key'));
    }

    public function handle(): int
    {
        $now = now('Asia/Tbilisi');
        $windowStart = $now->copy()->subHours(self::WINDOW_HOURS);

        // 1) დაწყება: ერთხელ (თუ დავალება ჯერ არ დასრულებულა)
        $starting = Task::where('is_completed', false)
            ->whereNull('start_notified_at')
            ->where('start_time', '<=', $now)
            ->where('start_time', '>=', $windowStart)
            ->where('end_time', '>', $now)
            ->get();

        // 2) დასრულება: გამეორებით (NULL-ის ჩათვლით)
        $ending = Task::where('is_completed', false)
            ->where(function ($q) {
                $q->whereNull('notify_count')
                  ->orWhere('notify_count', '<', self::MAX_REPEATS);
            })
            ->where('end_time', '<=', $now)
            ->where('end_time', '>=', $windowStart)
            ->where(function ($q) use ($now) {
                $q->whereNull('notified_at')
                  ->orWhere('notified_at', '<=', $now->copy()->subSeconds(50));
            })
            ->get();

        if ($starting->isEmpty() && $ending->isEmpty()) {
            return self::SUCCESS;
        }

        $public = config('services.vapid.public');
        $private = config('services.vapid.private');
        if (! $public || ! $private) {
            $this->error('VAPID გასაღებები არ არის კონფიგურირებული.');
            return self::FAILURE;
        }

        $webPush = new WebPush(['VAPID' => [
            'subject' => config('services.vapid.subject') ?: config('app.url'),
            'publicKey' => $public,
            'privateKey' => $private,
        ]], ['TTL' => 600, 'urgency' => 'high']);

        foreach ($starting as $task) {
            $this->queueTask($webPush, $task, 'start');
            $task->forceFill(['start_notified_at' => $now])->save();
        }

        foreach ($ending as $task) {
            $this->queueTask($webPush, $task, 'end');
            $task->forceFill([
                'notified_at' => $now,
                'notify_count' => (int) ($task->notify_count ?? 0) + 1,
            ])->save();
        }

        foreach ($webPush->flush() as $report) {
            if ($report->isSubscriptionExpired()) {
                DB::table('push_subscriptions')->where('endpoint', $report->getEndpoint())->delete();
            } elseif (! $report->isSuccess()) {
                logger()->warning('Push failed: ' . $report->getReason());
            }
        }

        $this->info('დაწყება: ' . $starting->count() . ', დასრულება: ' . $ending->count() . ' (' . $now->format('H:i:s') . ')');

        return self::SUCCESS;
    }

    private function queueTask(WebPush $webPush, Task $task, string $kind): void
    {
        $time = $task->start_time->format('H:i') . '–' . $task->end_time->format('H:i');
        $head = $kind === 'start' ? '▶ დაიწყო' : '⏰ დრო ამოიწურა';

        $lines = [$head . ' · ' . $time];
        if ($task->description) {
            $lines[] = $task->description;
        }

        $payload = json_encode([
            'title' => $task->title,
            'body' => implode("\n", $lines),
            'url' => '/dashboard',
            'tag' => 'task-' . $task->id . '-' . $kind,
            'stop_url' => url('/alarm/stop/' . $task->id . '/' . self::stopToken($task->id)),
            'repeat' => $kind === 'end',
            'done_url' => $kind === 'end' ? url('/alarm/done/' . $task->id . '/' . self::doneToken($task->id)) : null,
        ], JSON_UNESCAPED_UNICODE);

        foreach (DB::table('push_subscriptions')->where('user_id', $task->user_id)->get() as $s) {
            $webPush->queueNotification(Subscription::create([
                'endpoint' => $s->endpoint,
                'publicKey' => $s->public_key,
                'authToken' => $s->auth_token,
                'contentEncoding' => $s->content_encoding ?: 'aes128gcm',
            ]), $payload);
        }
    }
}