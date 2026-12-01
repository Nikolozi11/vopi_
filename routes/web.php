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

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', StudentDashboard::class)->name('dashboard');
    Route::get('/profile', EditProfile::class)->name('profile');
});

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
    Artisan::call('tasks:send-alarms');

    return response(trim(Artisan::output()) ?: 'ok');
});
