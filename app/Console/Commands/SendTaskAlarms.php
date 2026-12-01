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

    private const MAX_REPEATS = 5;   // რამდენჯერ დარეკოს დასრულებაზე
    private const WINDOW_MIN = 10;   // რამდენ წუთში უკან ვუშვებთ ძველ დავალებებს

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
        $now = now();

        // 1) დაწყება: ერთხელ
        $starting = Task::where('is_completed', false)
            ->whereNull('start_notified_at')
            ->where('start_time', '<=', $now)
            ->where('start_time', '>=', $now->copy()->subMinutes(self::WINDOW_MIN))
            ->get();

        // 2) დასრულება: გამეორებით, სანამ არ გაჩერდება / არ მოინიშნება შესრულებულად
        $ending = Task::where('is_completed', false)
            ->where('notify_count', '<', self::MAX_REPEATS)
            ->where('end_time', '<=', $now)
            ->where('end_time', '>=', $now->copy()->subMinutes(self::WINDOW_MIN))
            ->where(function ($q) use ($now) {
                $q->whereNull('notified_at')->orWhere('notified_at', '<=', $now->copy()->subSeconds(55));
            })
            ->get();

        if ($starting->isEmpty() && $ending->isEmpty()) {
            return self::SUCCESS;
        }

        $public = config('services.vapid.public');
        $private = config('services.vapid.private');
        if (! $public || ! $private) {
            $this->error('VAPID გასაღებები არ არის კონფიგურირებული (services.vapid.public / private).');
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
            $task->forceFill(['notified_at' => $now, 'notify_count' => $task->notify_count + 1])->save();
        }

        foreach ($webPush->flush() as $report) {
            if ($report->isSubscriptionExpired()) {
                DB::table('push_subscriptions')->where('endpoint', $report->getEndpoint())->delete();
            } elseif (! $report->isSuccess()) {
                logger()->warning('Push failed: ' . $report->getReason());
            }
        }

        $this->info('დაწყება: ' . $starting->count() . ', დასრულება: ' . $ending->count());

        return self::SUCCESS;
    }

    private function queueTask(WebPush $webPush, Task $task, string $kind): void
    {
        $time = $task->start_time->format('H:i') . '–' . $task->end_time->format('H:i');
        $head = $kind === 'start' ? 'დაიწყო' : 'დრო ამოიწურა';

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
