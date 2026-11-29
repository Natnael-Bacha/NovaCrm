<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function showLoginPage()
    {
        if (Auth::check()) {

            $user = Auth::user();

            if ($user->must_change_password) {
                return redirect()->route('password.change');
            }

            if (! $user->hasVerifiedEmail()) {
                return redirect()->route('verification.notice');
            }

            return redirect($this->redirectPathFor($user));
        }

        return view('auth.login');
    }

    public function handleLogin(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt([
            'email' => $validated['email'],
            'password' => $validated['password'],
        ])) {

            return back()->withErrors([
                'email' => 'Invalid credentials.',
            ]);
        }

        $request->session()->regenerate();

        $user = Auth::user();
        $user->forceFill(['last_login_at' => now()])->save();

        if ($user->must_change_password) {
            return redirect()->route('password.change');
        }

        $fallback = ! $user->hasVerifiedEmail()
            ? route('verification.notice')
            : $this->redirectPathFor($user);

        return redirect()->intended($fallback);
    }

    private function redirectPathFor($user): string
    {
        return match ($user->role) {

            'admin' => route('adminDashboard'),

            'supervisor' => route('supervisor.leads'),

            'agent' => route('agent.leads'),

            'collector' => route('collector.deals'),

            default => abort(403)

        };
    }

    public function logout()
    {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect('/login');
    }
}
