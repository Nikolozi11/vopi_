<?php

namespace App\Http\Middleware;

use App\Support\Usage;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** ყოველ მომხმარებელზე დღეში ერთ "visit" მოვლენას წერს. */
class TrackActivity
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user && $request->isMethod('GET') && ! $request->expectsJson()) {
            try {
                if (Cache::add('visit:' . $user->id . ':' . now()->toDateString(), 1, now()->endOfDay())) {
                    Usage::log('visit', $user->id);
                }
            } catch (\Throwable $e) {
            }
        }

        return $next($request);
    }
}
