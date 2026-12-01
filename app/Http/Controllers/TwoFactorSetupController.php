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

final class TwoFactorSetupController extends Controller
{
    public function show(Request $request, EnableTwoFactorAuthentication $enable): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            return redirect()->route('dashboard');
        }

        $enable($user);

        return Inertia::render('auth/two-factor-setup', [
            'qrCode' => $user->twoFactorQrCodeSvg(),
            'secretKey' => Fortify::currentEncrypter()->decrypt($user->two_factor_secret),
            'recoveryCodes' => $user->recoveryCodes(),
        ]);
    }

    public function store(Request $request, ConfirmTwoFactorAuthentication $confirm)
    {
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

        $request->session()->regenerate();

        return Inertia::location(route('dashboard'));
    }
}
