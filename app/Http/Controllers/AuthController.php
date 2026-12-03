<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\AccountLocked;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use Laravel\Fortify\Features;

class AuthController extends Controller
{
    private const MAX_FAILED_ATTEMPTS = 5;

    private const LOCK_MINUTES = 15;

    private const UNLOCK_LINK_MINUTES = 30;

    public function showLoginPage(): RedirectResponse|View
    {
        if (Auth::check()) {

            $user = Auth::user();

            if (! $user instanceof User) {
                abort(403);
            }

            if (! $user->hasVerifiedEmail()) {
                return redirect()->route('verification.notice');
            }

            if ($user->must_change_password) {
                return redirect()->route('password.change');
            }

            return redirect($this->redirectPathFor($user));
        }

        return view('auth.login');
    }

    public function handleLogin(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $validated['email'])->first();

        if ($user && $this->isLocked($user)) {
            $remaining = $this->remainingLockMinutes($user);
            app(AuditLogger::class)->record(
                'authentication.login.blocked',
                ['reason' => 'account_locked'],
                actorUsername: $user->email,
            );

            return back()->withErrors([
                'email' => "Your account is temporarily locked. Try again in {$remaining} minute(s) or use the unlock link sent to your email.",
            ]);
        }

        if (! Auth::attempt([
            'email' => $validated['email'],
            'password' => $validated['password'],
        ])) {
            $locked = $user ? $this->recordFailedAttempt($user) : false;

            return back()->withErrors([
                'email' => $locked
                    ? 'Your account is now locked. Check your email for the unlock link or try again in '.self::LOCK_MINUTES.' minutes.'
                    : 'Invalid credentials.',
            ]);
        }

        $request->session()->regenerate();

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $this->clearLockout($user);
        $user->forceFill(['last_login_at' => now()])->save();

        if (Features::enabled(Features::twoFactorAuthentication()) && $user->hasEnabledTwoFactorAuthentication()) {
            Auth::logout();
            $request->session()->put('login.id', $user->id);
            $request->session()->put('login.remember', $request->boolean('remember'));

            return redirect()->route('two-factor.login');
        }

        if (! $user->hasVerifiedEmail()) {
            return redirect()->intended(route('verification.notice'));
        }

        if ($user->must_change_password) {
            return redirect()->route('password.change');
        }

        return redirect()->intended($this->redirectPathFor($user));
    }

    public function unlock(User $user): RedirectResponse
    {
        if (Cache::get($this->unlockKey($user)) !== true) {
            return redirect()->route('login')->withErrors([
                'email' => 'This unlock link is invalid or has expired.',
            ]);
        }

        $this->clearLockout($user);
        app(AuditLogger::class)->record(
            'security.account.unlocked',
            subject: $user,
            actorUsername: $user->email,
        );

        return redirect()->route('login')->with('status', 'Your account has been unlocked. You can now sign in.');
    }

    private function isLocked(User $user): bool
    {
        $lockedUntil = Cache::get($this->lockKey($user));

        if (! is_int($lockedUntil)) {
            return false;
        }

        if ($lockedUntil <= (int) now()->timestamp) {
            $this->clearLockout($user);

            return false;
        }

        return true;
    }

    private function remainingLockMinutes(User $user): int
    {
        $lockedUntil = (int) Cache::get($this->lockKey($user));

        return max(1, (int) ceil(($lockedUntil - (int) now()->timestamp) / 60));
    }

    private function recordFailedAttempt(User $user): bool
    {
        $attempts = (int) Cache::get($this->failedAttemptsKey($user), 0) + 1;

        if ($attempts >= self::MAX_FAILED_ATTEMPTS) {
            $this->lockAccount($user);

            return true;
        }

        Cache::put($this->failedAttemptsKey($user), $attempts, now()->addMinutes(self::LOCK_MINUTES));

        return false;
    }

    private function lockAccount(User $user): void
    {
        Cache::put(
            $this->lockKey($user),
            ((int) now()->timestamp) + (self::LOCK_MINUTES * 60),
            now()->addMinutes(self::LOCK_MINUTES),
        );

        Cache::forget($this->failedAttemptsKey($user));

        Cache::put($this->unlockKey($user), true, now()->addMinutes(self::UNLOCK_LINK_MINUTES));

        $url = URL::temporarySignedRoute('account.unlock', now()->addMinutes(self::UNLOCK_LINK_MINUTES), [
            'user' => $user->id,
        ]);

        $user->notify(new AccountLocked($url, self::UNLOCK_LINK_MINUTES));
    }

    private function clearLockout(User $user): void
    {
        Cache::forget($this->lockKey($user));
        Cache::forget($this->failedAttemptsKey($user));
        Cache::forget($this->unlockKey($user));
    }

    private function lockKey(User $user): string
    {
        return 'account-lock:'.$user->id;
    }

    private function failedAttemptsKey(User $user): string
    {
        return 'login-failures:'.hash('sha256', strtolower($user->email));
    }

    private function unlockKey(User $user): string
    {
        return 'account-unlock:'.$user->id;
    }

    public function dashboard(): RedirectResponse
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        return redirect($this->redirectPathFor($user));
    }

    private function redirectPathFor(User $user): string
    {
        return match ($user->getAttribute('role')) {

            'admin' => route('adminDashboard'),

            'supervisor' => route('supervisor.leads'),

            'agent' => route('agent.leads'),

            'collector' => route('collector.deals'),

            default => abort(403)

        };
    }

    public function logout(): RedirectResponse
    {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect('/login');
    }
}
