<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

final class TwoFactorSetupController extends Controller
{
    private const PASSWORD_CONFIRMATION_SESSION_KEY = 'two_factor.setup_password_confirmed_until';

    private const PASSWORD_CONFIRMATION_TTL_MINUTES = 5;

    public function show(Request $request, EnableTwoFactorAuthentication $enable): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            return redirect()->route('dashboard');
        }

        if (! $this->hasRecentPasswordConfirmation($request)) {
            return Inertia::render('auth/two-factor-password');
        }

        $enable($user);

        return Inertia::render('auth/two-factor-setup', [
            'qrCode' => $user->twoFactorQrCodeSvg(),
            'secretKey' => Fortify::currentEncrypter()->decrypt($user->two_factor_secret),
            'recoveryCodes' => $user->recoveryCodes(),
        ]);
    }

    public function confirmPassword(Request $request): SymfonyResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
        ]);

        $request->session()->put(
            self::PASSWORD_CONFIRMATION_SESSION_KEY,
            now()->addMinutes(self::PASSWORD_CONFIRMATION_TTL_MINUTES)->timestamp,
        );

        return Inertia::location(route('two-factor.setup'));
    }

    public function store(Request $request, ConfirmTwoFactorAuthentication $confirm): SymfonyResponse
    {
        if (! $this->hasRecentPasswordConfirmation($request)) {
            return redirect()->route('two-factor.setup');
        }

        $validated = $request->validate([
            'code' => ['required', 'string'],
        ]);

        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            return redirect()->route('dashboard');
        }

        try {
            $confirm($user, $validated['code']);
        } catch (ValidationException) {
            throw ValidationException::withMessages([
                'code' => __('The provided two factor authentication code was invalid.'),
            ]);
        }

        $request->session()->forget(self::PASSWORD_CONFIRMATION_SESSION_KEY);
        $request->session()->regenerate();

        return Inertia::location(route('dashboard'));
    }

    private function hasRecentPasswordConfirmation(Request $request): bool
    {
        $confirmedUntil = $request->session()->get(self::PASSWORD_CONFIRMATION_SESSION_KEY);

        if (! is_numeric($confirmedUntil) || (int) $confirmedUntil < now()->timestamp) {
            $request->session()->forget(self::PASSWORD_CONFIRMATION_SESSION_KEY);

            return false;
        }

        return true;
    }
}
