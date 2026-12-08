<?php

use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Dashboard\StudentDashboard;
use App\Livewire\Profile\EditProfile;
use App\Console\Commands\SendTaskAlarms;
use App\Http\Controllers\PushSubscriptionController;
use App\Models\Task;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use App\Http\Middleware\CheckRole;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\TrackActivity;
use App\Livewire\Admin\Analytics;

Route::middleware('guest')->group(function () {
    Route::get('/', Login::class)->name('login');
    Route::get('/register', Register::class)->name('register');
});

Route::post('/logout', function () {
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();
    return redirect('/');
})->name('logout');

Route::middleware(['auth', TrackActivity::class])->group(function () {
    Route::get('/dashboard', StudentDashboard::class)->name('dashboard');
    Route::get('/profile', EditProfile::class)->name('profile');
});

// ადმინის ანალიტიკა: მხოლოდ ADMIN_EMAILS-ში მითითებულ ელფოსტებს (ან role = admin)
Route::get('/admin', Analytics::class)->middleware(['auth', EnsureAdmin::class])->name('admin');

Route::post('/api/save-subscription', [PushSubscriptionController::class, 'store'])->middleware('auth');

// მაღვიძარის გაჩერება შეტყობინებიდან (service worker-ი მოუხმობს; ტოკენით დაცულია)
Route::get('/alarm/stop/{task}/{token}', function (int $task, string $token) {
    abort_unless(hash_equals(SendTaskAlarms::stopToken($task), $token), 403);
    Task::whereKey($task)->update(['notify_count' => 99]);

    return response()->noContent();
})->name('alarm.stop');

// შეტყობინებიდან "შევასრულე": ნიშნავს დავალებას შესრულებულად და აჩერებს მაღვიძარას
Route::get('/alarm/done/{task}/{token}', function (int $task, string $token) {
    abort_unless(hash_equals(SendTaskAlarms::doneToken($task), $token), 403);
    Task::whereKey($task)->update(['is_completed' => true, 'notify_count' => 99]);

    return response()->noContent();
})->name('alarm.done');

// გარე სერვისი (cron-job.org / UptimeRobot) ყოველ წუთს ამ ბმულს ხსნის: ერთდროულად აღვიძებს სერვერს და ამოწმებს მაღვიძარებს
Route::get('/cron/tick', function () {
    $token = (string) env('CRON_TOKEN');
    abort_unless($token !== '' && hash_equals($token, (string) request('token')), 403);
    if (request()->boolean('debug')) {
        $now = now();
        $due = Task::where('is_completed', false)->where('end_time', '<=', $now)->where('end_time', '>=', $now->copy()->subMinutes(10))->count();
        $starting = Task::where('is_completed', false)->whereNull('start_notified_at')->where('start_time', '<=', $now)->where('start_time', '>=', $now->copy()->subMinutes(10))->count();
        $subs = \Illuminate\Support\Facades\DB::table('push_subscriptions')->count();
        $last = Task::orderByDesc('id')->first(['id', 'title', 'start_time', 'end_time', 'start_notified_at', 'notified_at', 'notify_count', 'is_completed']);

        return response()->json([
            'server_now' => $now->toDateTimeString(),
            'timezone' => config('app.timezone'),
            'subscriptions_in_db' => $subs,
            'vapid_public_len' => strlen((string) config('services.vapid.public')),
            'vapid_private_len' => strlen((string) config('services.vapid.private')),
            'tasks_starting_now' => $starting,
            'tasks_ending_now' => $due,
            'last_task' => $last,
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    Artisan::call('tasks:send-alarms');

    return response(trim(Artisan::output()) ?: 'ok');
});
