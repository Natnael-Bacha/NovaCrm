<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\PasswordChangeCode;
use App\Rules\NotBreachedPassword;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class PasswordChangeController extends Controller
{
    private const CODE_TTL_MINUTES = 10;

    private const MAX_CODE_ATTEMPTS = 5;

    private const PENDING_SESSION_KEY = 'password_change_token';

    public function edit(): View
    {
        return view('auth.change-password');
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => [
                'required',
                'string',
                Password::min(12)->mixedCase()->numbers()->symbols(),
                'confirmed',
                new NotBreachedPassword,
            ],
        ]);

        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        Auth::logoutOtherDevices($validated['current_password']);

        $token = Str::random(40);
        $code = (string) random_int(100000, 999999);
        $expiresAt = now()->addMinutes(self::CODE_TTL_MINUTES);

        Cache::put($this->pendingKey($token), [
            'user_id' => $user->id,
            'password_hash' => Hash::make($validated['password']),
            'code_hash' => hash('sha256', $code),
            'attempts' => 0,
            'expires_at' => $expiresAt->timestamp,
        ], $expiresAt);

        $request->session()->put(self::PENDING_SESSION_KEY, $token);

        $user->notify(new PasswordChangeCode($code, self::CODE_TTL_MINUTES));

        return redirect()->route('password.change.verify')
            ->with('status', 'We sent a one-time verification code to your email address.');
    }

    public function verify(Request $request): View|RedirectResponse
    {
        $pending = $this->pendingChange($request);

        if (! is_array($pending)) {
            return redirect()->route('password.change')->withErrors([
                'code' => 'Your verification request has expired. Please try again.',
            ]);
        }

        return view('auth.password-change-verify');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $pending = $this->pendingChange($request);

        if (! is_array($pending)) {
            return redirect()->route('password.change')->withErrors([
                'code' => 'Your verification request has expired. Please try again.',
            ]);
        }

        $validated = $request->validate([
            'code' => ['required', 'digits:6'],
        ]);

        $token = (string) $request->session()->get(self::PENDING_SESSION_KEY);
        $attempts = (int) ($pending['attempts'] ?? 0);

        if ($attempts >= self::MAX_CODE_ATTEMPTS) {
            Cache::forget($this->pendingKey($token));
            $request->session()->forget(self::PENDING_SESSION_KEY);

            return redirect()->route('password.change')->withErrors([
                'code' => 'Too many incorrect attempts. Please request a new code.',
            ]);
        }

        $codeHash = (string) ($pending['code_hash'] ?? '');

        if ($codeHash === '' || ! hash_equals($codeHash, hash('sha256', $validated['code']))) {
            $pending['attempts'] = $attempts + 1;

            Cache::put($this->pendingKey($token), $pending, now()->addMinutes(self::CODE_TTL_MINUTES));

            return back()->withErrors([
                'code' => 'The verification code is incorrect.',
            ]);
        }

        $passwordHash = (string) ($pending['password_hash'] ?? '');

        if ($passwordHash === '') {
            Cache::forget($this->pendingKey($token));
            $request->session()->forget(self::PENDING_SESSION_KEY);

            return redirect()->route('password.change')->withErrors([
                'code' => 'Your verification request has expired. Please try again.',
            ]);
        }

        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        User::query()->whereKey($user->id)->update([
            'password' => $passwordHash,
            'must_change_password' => false,
        ]);
        app(AuditLogger::class)->record(
            'security.password.changed',
            subject: $user,
            actor: $user,
        );

        Cache::forget($this->pendingKey($token));
        $request->session()->forget(self::PENDING_SESSION_KEY);
        $request->session()->regenerate();

        return redirect()->intended('/')->with('status', 'Password changed successfully.');
    }

    private function pendingChange(Request $request): mixed
    {
        $token = $request->session()->get(self::PENDING_SESSION_KEY);

        if (! is_string($token) || $token === '') {
            return null;
        }

        $pending = Cache::get($this->pendingKey($token));

        if (! is_array($pending)) {
            return null;
        }

        $user = $request->user();

        if (! $user instanceof User || (int) ($pending['user_id'] ?? 0) !== (int) $user->id) {
            return null;
        }

        if ((int) ($pending['expires_at'] ?? 0) <= now()->timestamp) {
            Cache::forget($this->pendingKey($token));
            $request->session()->forget(self::PENDING_SESSION_KEY);

            return null;
        }

        return $pending;
    }

    private function pendingKey(string $token): string
    {
        return 'password-change:'.$token;
    }
}
