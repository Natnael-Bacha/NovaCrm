<?php

namespace App\Http\Controllers;

use App\Rules\NotBreachedPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class PasswordChangeController extends Controller
{
    /**
     * Show the forced password change form.
     */
    public function edit(): View
    {
        return view('auth.change-password');
    }

    /**
     * Update the user's password and clear the forced-change flag.
     */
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

        $user->update([
            'password' => $validated['password'],
            'must_change_password' => false,
        ]);

        if (! $user->hasVerifiedEmail()) {
            return redirect()->intended(route('verification.notice'))
                ->with('status', 'Password changed successfully. Please verify your email address.');
        }

        return redirect()->intended('/')->with('status', 'Password changed successfully.');
    }
}
