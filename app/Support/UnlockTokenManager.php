<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

class UnlockTokenManager
{
    public const SESSION_KEY = 'guest_unlock_token';

    public static function getOrCreateToken(Request $request): string
    {
        $token = $request->session()->get(self::SESSION_KEY);
        if (!is_string($token) || strlen($token) < 32) {
            $token = Str::random(48);
            $request->session()->put(self::SESSION_KEY, $token);
        }
        return $token;
    }

    public static function currentToken(Request $request): ?string
    {
        $token = $request->session()->get(self::SESSION_KEY);
        return is_string($token) && strlen($token) >= 32 ? $token : null;
    }

    public static function hashToken(?string $token): ?string
    {
        if (!$token) {
            return null;
        }
        return hash_hmac('sha256', $token, (string) config('app.key'));
    }
}
