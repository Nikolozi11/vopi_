<?php

use App\Console\Commands\SendTaskAlarms;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\TrackActivity;
use App\Livewire\Admin\Analytics;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Dashboard\AnalyticsPage;
use App\Livewire\Dashboard\PricingPage;
use App\Livewire\Dashboard\StudentDashboard;
use App\Livewire\Profile\EditProfile;
use App\Models\Task;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// მხოლოდ არაავტორიზებული მომხმარებლებისთვის (შესვლისას გადაამისამართებს /dashboard-ზე)
Route::middleware('guest')->group(function () {
    Route::get('/', Login::class)->name('login');
    Route::get('/register', Register::class)->name('register');

    // პაროლის აღდგენა
    Route::get('/forgot-password', ForgotPassword::class)->name('password.request');
    Route::get('/reset-password/{token}', ResetPassword::class)->name('password.reset');
});

// ავტორიზაციის გარეშე აქ ვერავინ მოხვდება (გადაამისამართებს login-ზე)
Route::middleware(['auth', TrackActivity::class])->group(function () {
    Route::get('/dashboard', StudentDashboard::class)->name('dashboard');
    Route::get('/profile', EditProfile::class)->name('profile');
    Route::get('/analytics', AnalyticsPage::class)->name('analytics');
    Route::get('/pricing', PricingPage::class)->name('pricing');
    Route::post('/api/save-subscription', [PushSubscriptionController::class, 'store'])->name('push.subscribe');
});

Route::post('/logout', function () {
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect('/');
})->middleware('auth')->name('logout');

// ადმინის ანალიტიკა: მხოლოდ ავტორიზებული ადმინისტრატორებისთვის
Route::get('/admin', Analytics::class)
    ->middleware(['auth', EnsureAdmin::class])
    ->name('admin');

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
        $subs = DB::table('push_subscriptions')->count();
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

// iPhone-ზე (iOS) პირდაპირი აპლიკაციის (Web Clip) პროფილის გადმოწერა
Route::get('/ios-app.mobileconfig', function () {
    $appUrl = url('/');
    $iconPath = public_path('images/logo.png');
    $iconBase64 = file_exists($iconPath) ? base64_encode(file_get_contents($iconPath)) : '';

    $xml = '<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
    <key>PayloadContent</key>
    <array>
        <dict>
            <key>FullScreen</key>
            <true/>
            <key>Icon</key>
            <data>' . $iconBase64 . '</data>
            <key>IsRemovable</key>
            <true/>
            <key>Label</key>
            <string>Vopi</string>
            <key>PayloadDescription</key>
            <string>Vopi Platform Web Application</string>
            <key>PayloadDisplayName</key>
            <string>Vopi</string>
            <key>PayloadIdentifier</key>
            <string>ge.vopi.webclip</string>
            <key>PayloadType</key>
            <string>com.apple.webClip.managed</string>
            <key>PayloadUUID</key>
            <string>550e8400-e29b-41d4-a716-446655440001</string>
            <key>PayloadVersion</key>
            <integer>1</integer>
            <key>Precomposed</key>
            <true/>
            <key>URL</key>
            <string>' . htmlspecialchars($appUrl, ENT_XML1) . '</string>
        </dict>
    </array>
    <key>PayloadDescription</key>
    <string>დააინსტალირეთ Vopi Platform თქვენს iPhone-ზე</string>
    <key>PayloadDisplayName</key>
    <string>Vopi Platform</string>
    <key>PayloadIdentifier</key>
    <string>ge.vopi.profile</string>
    <key>PayloadRemovalDisallowed</key>
    <false/>
    <key>PayloadType</key>
    <string>Configuration</string>
    <key>PayloadUUID</key>
    <string>550e8400-e29b-41d4-a716-446655440000</string>
    <key>PayloadVersion</key>
    <integer>1</integer>
</dict>
</plist>';

    return response($xml, 200, [
        'Content-Type' => 'application/x-apple-aspen-config; charset=utf-8',
        'Content-Disposition' => 'attachment; filename="Vopi.mobileconfig"',
    ]);
})->name('ios.profile');
