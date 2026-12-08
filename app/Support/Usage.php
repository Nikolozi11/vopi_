<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** მარტივი მოვლენების ჩანაწერი ანალიტიკისთვის. არასდროს ტეხავს აპს. */
class Usage
{
    public static function log(string $type, ?int $userId = null, array $meta = []): void
    {
        try {
            DB::table('usage_events')->insert([
                'user_id' => $userId ?? Auth::id(),
                'type' => $type,
                'meta' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // ცხრილი ჯერ არ არსებობს ან სხვა შეცდომა: ანალიტიკამ აპი არ უნდა გააფუჭოს
        }
    }

    /** ადმინობა ბაზიდან: users.role = 'admin' */
    public static function isAdmin($user): bool
    {
        return $user && (($user->role ?? null) === 'admin');
    }
}
