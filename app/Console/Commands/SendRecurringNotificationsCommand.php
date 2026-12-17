<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Services\RecurringScheduleService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendRecurringNotificationsCommand extends Command
{
    protected $signature = 'schedule:send-notifications';

    protected $description = 'Sends push notifications for due real tasks and virtual recurring slots without pre-materializing future dates.';

    public function handle(RecurringScheduleService $slotService): int
    {
        $now = now();
        $windowStart = $now->copy()->subMinute();
        $windowEnd = $now->copy()->addMinute();

        // 1. რეალური Task-ები (მათ შორის დარედაქტირებული ან მატერიალიზებული განმეორებადი სესიები)
        $dueTasks = Task::query()
            ->where('is_completed', false)
            ->where('is_cancelled', false)
            ->whereNull('start_notified_at')
            ->whereBetween('start_time', [$windowStart, $windowEnd])
            ->with('user')
            ->get();

        foreach ($dueTasks as $task) {
            if (!$task->user) {
                continue;
            }

            $this->dispatchPushToUser(
                $task->user,
                $task->title,
                'იწყება ' . Carbon::parse($task->start_time)->format('H:i') . '-ზე'
            );

            $task->forceFill([
                'start_notified_at' => $now,
                'notified_at' => $now,
                'notify_count' => (int) $task->notify_count + 1,
            ])->save();
        }

        // 2. ვირტუალური სლოტები (რომლებსაც ჯერ არ აქვთ Task ჩანაწერი ამ დღეზე)
        $dueVirtualSlots = $slotService->dueVirtualSlotsBetween($windowStart, $windowEnd);

        foreach ($dueVirtualSlots as $slot) {
            $user = \App\Models\User::query()->find($slot['user_id']);
            if (!$user) {
                continue;
            }

            $this->dispatchPushToUser(
                $user,
                $slot['title'],
                'იწყება ' . $slot['start_time']->format('H:i') . '-ზე'
            );

            // ვქმნით მხოლოდ ამ კონკრეტული დღის ჩანაწერს start_notified_at მონიშვნით,
            // რათა იმავე სლოტზე მეორედ აღარ გაიგზავნოს Push.
            $slotService->materializeOccurrence(
                $slot['user_id'],
                $slot['recurring_schedule_id'],
                $slot['occurrence_date'],
                [
                    'start_notified_at' => $now,
                    'notified_at' => $now,
                    'notify_count' => 1,
                ]
            );
        }

        return self::SUCCESS;
    }

    private function dispatchPushToUser($user, string $title, string $body): void
    {
        // აქ ჩასვი შენი არსებული WebPush / Notification გამოძახება, მაგ.:
        // $user->notify(new \App\Notifications\ScheduleReminderNotification($title, $body));
    }
}
