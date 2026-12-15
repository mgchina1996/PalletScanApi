<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

class AdminSession
{
    private const COOKIE = 'admin_remember';

    private const MINUTES = 30 * 24 * 60;

    public function login(Request $request): void
    {
        $this->forget($request);
        $this->start($request);

        if ($request->boolean('remember')) {
            $token = Str::random(64);
            Cache::put($this->key($token), true, now()->addMinutes(self::MINUTES));
            Cookie::queue(Cookie::make(self::COOKIE, $token, self::MINUTES, '/admin', httpOnly: true, sameSite: 'lax'));
        }
    }

    public function restore(Request $request): bool
    {
        $token = $request->cookie(self::COOKIE);
        if (! is_string($token) || ! Cache::has($this->key($token))) {
            return false;
        }

        $this->start($request);

        return true;
    }

    public function forget(Request $request): void
    {
        $token = $request->cookie(self::COOKIE);
        if (is_string($token)) {
            Cache::forget($this->key($token));
            Cookie::queue(Cookie::forget(self::COOKIE, '/admin'));
        }
    }

    private function start(Request $request): void
    {
        $request->session()->regenerate();
        $request->session()->put([
            'admin_authenticated' => true,
            'admin_username' => config('services.admin.username'),
        ]);
    }

    private function key(string $token): string
    {
        return 'admin:remember:'.hash('sha256', $token.'|'.config('services.admin.username').'|'.config('services.admin.password_hash'));
    }
}
