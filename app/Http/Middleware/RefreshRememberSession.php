<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

class RefreshRememberSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! Auth::check() || ! Auth::viaRemember()) {
            return $response;
        }

        $guard = Auth::guard();
        if (! $guard instanceof SessionGuard) {
            return $response;
        }

        $lastTouch = (int) $request->session()->get('_remember_touched_at', 0);
        $now = time();

        // განვაახლოთ მაქსიმუმ 12 საათში ერთხელ (43200 წამი)
        if (($now - $lastTouch) < 43200) {
            return $response;
        }

        $user = Auth::user();
        if (! $user) {
            return $response;
        }

        $user->setRememberToken($user->getRememberToken() ?: \Illuminate\Support\Str::random(60));
        $user->save();

        $minutes = (int) config('session.lifetime', 43200);
        $config = config('session');

        Cookie::queue(
            $guard->getRecallerName(),
            $user->getAuthIdentifier() . '|' . $user->getRememberToken() . '|' . $user->getAuthPassword(),
            $minutes,
            $config['path'] ?? '/',
            $config['domain'] ?? null,
            (bool) ($config['secure'] ?? false),
            (bool) ($config['http_only'] ?? true),
            false,
            $config['same_site'] ?? 'lax'
        );

        $request->session()->put('_remember_touched_at', $now);

        return $response;
    }
}
