<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\AccountAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request, AccountAccess $access): RedirectResponse
    {
        $credentials = $request->validated();
        $accountKey = 'kaskita-login:'.hash('sha256', $credentials['email'].'|'.$request->ip());
        $ipKey = 'kaskita-login-ip:'.hash('sha256', (string) $request->ip());

        if (RateLimiter::tooManyAttempts($accountKey, 5) || RateLimiter::tooManyAttempts($ipKey, 30)) {
            $seconds = max(RateLimiter::availableIn($accountKey), RateLimiter::availableIn($ipKey), 1);
            throw ValidationException::withMessages([
                'email' => "Terlalu banyak percobaan login. Coba lagi dalam {$seconds} detik.",
            ]);
        }

        // The callback is checked after valid credentials but before login.
        if (! Auth::guard('web')->attemptWhen($credentials, fn (User $user) => $access->allows($user))) {
            RateLimiter::hit($accountKey, 60);
            RateLimiter::hit($ipKey, 60);
            throw ValidationException::withMessages([
                'email' => 'Email atau kata sandi tidak sesuai, atau akun tidak dapat digunakan.',
            ]);
        }

        RateLimiter::clear($accountKey);
        $request->session()->regenerate();
        $request->session()->forget('url.intended');

        return redirect()->route($access->dashboardRoute($request->user()));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Anda telah keluar dari KasKita.');
    }

    public function dashboard(Request $request, AccountAccess $access): RedirectResponse
    {
        return redirect()->route($access->dashboardRoute($request->user()));
    }
}
