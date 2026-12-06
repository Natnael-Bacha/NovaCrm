<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Spatie\LaravelPasskeys\Actions\GeneratePasskeyRegisterOptionsAction;
use Spatie\LaravelPasskeys\Actions\StorePasskeyAction;
use Spatie\LaravelPasskeys\Models\Passkey;
use Throwable;

class PasskeyController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $this->ensureAdmin($request);

        return view('admin.passkeys.index', [
            'passkeys' => $request->user()->passkeys()->latest()->get(),
        ]);
    }

    public function options(
        Request $request,
        GeneratePasskeyRegisterOptionsAction $action,
    ): JsonResponse|Response {
        $this->ensureAdmin($request);

        $options = $action->execute($request->user());

        if (is_string($options)) {
            return response($options, 200, [
                'Content-Type' => 'application/json',
            ]);
        }

        return response()->json($options);
    }

    public function store(Request $request, StorePasskeyAction $action): RedirectResponse
    {
        $this->ensureAdmin($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'current_password'],
            'passkey' => ['required', 'json'],
            'options' => ['required', 'json'],
        ]);

        try {
            $action->execute(
                $request->user(),
                $validated['passkey'],
                $validated['options'],
                $request->getHost(),
                ['name' => $validated['name']],
            );
        } catch (Throwable) {
            Log::warning('Passkey creation failed.');

            throw ValidationException::withMessages([
                'passkey' => 'Unable to create passkey. Please try again.',
            ]);
        }

        $this->audit->record('administration.passkey.created', [
            'name' => $validated['name'],
        ]);

        return back()->with('success', 'Passkey added successfully.');
    }

    public function destroy(Request $request, string $passkeyId): RedirectResponse
    {
        $this->ensureAdmin($request);

        $request->validate([
            'password' => ['required', 'string', 'current_password'],
        ]);

        $passkey = Passkey::findOrFail($passkeyId);

        abort_unless((int) $passkey->authenticatable_id === (int) $request->user()->id, 403);

        $passkey->delete();
        $this->audit->record(
            'administration.passkey.deleted',
            ['passkey_id' => $passkeyId],
            $passkey,
        );

        return back()->with('success', 'Passkey removed successfully.');
    }

    private function ensureAdmin(Request $request): void
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);
        abort_unless($user->role === 'admin', 403);
        abort_unless($user->hasVerifiedEmail(), 403);
    }
}
