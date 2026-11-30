@extends('layouts.app')

@section('title', 'Passkeys · NovaTra')

@section('content')
<div class="mx-auto max-w-4xl px-4 py-8 sm:px-6 lg:px-8">
    <div class="mb-8">
        <h1 class="text-2xl font-bold text-slate-900">Passkeys</h1>
        <p class="mt-1 text-sm text-slate-500">
            Sign in to the admin account with Windows Hello, Touch ID, Face ID, or a security key.
        </p>
    </div>

    @if (session('success'))
        <div class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <div class="mb-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-semibold text-slate-900">Add a passkey</h2>
        <p class="mt-1 text-sm text-slate-500">
            Only verified admin accounts can add passkeys. Your browser will ask for biometric confirmation.
        </p>

        <div class="mt-5 flex flex-col gap-3 sm:flex-row">
            <input
                type="text"
                id="passkey-name"
                maxlength="255"
                autocomplete="off"
                placeholder="e.g. Windows Hello or MacBook Touch ID"
                class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20"
            >
            <button
                type="button"
                id="add-passkey"
                class="shrink-0 rounded-xl bg-[#0F286F] px-5 py-3 text-sm font-semibold text-white transition hover:bg-[#0A163E] disabled:cursor-not-allowed disabled:opacity-60"
            >
                Add passkey
            </button>
        </div>

        <p id="passkey-error" class="mt-3 hidden text-sm text-red-600"></p>
        <p id="passkey-unsupported" class="mt-3 hidden text-sm text-amber-700">
            This browser or device does not support passkeys.
        </p>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-6 py-4">
            <h2 class="text-lg font-semibold text-slate-900">Your passkeys</h2>
        </div>

        <div class="divide-y divide-slate-100">
            @forelse ($passkeys as $passkey)
                <div class="flex flex-col gap-3 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="font-medium text-slate-900">{{ $passkey->name }}</p>
                        <p class="mt-1 text-xs text-slate-500">
                            Added {{ $passkey->created_at->diffForHumans() }}
                            · Last used {{ $passkey->last_used_at?->diffForHumans() ?? 'never' }}
                        </p>
                    </div>

                    <form method="POST" action="{{ route('admin.passkeys.destroy', $passkey) }}" class="passkey-delete-form">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="password" class="passkey-delete-password">
                        <button
                            type="submit"
                            class="rounded-lg border border-red-200 px-3 py-2 text-xs font-semibold text-red-600 transition hover:bg-red-50"
                        >
                            Remove
                        </button>
                    </form>
                </div>
            @empty
                <p class="px-6 py-8 text-sm text-slate-500">No passkeys have been added yet.</p>
            @endforelse
        </div>
    </div>

    <form id="passkey-store-form" method="POST" action="{{ route('admin.passkeys.store') }}" class="hidden">
        @csrf
        <input type="hidden" name="password" id="passkey-store-password">
        <input type="hidden" name="name" id="passkey-store-name">
        <input type="hidden" name="options" id="passkey-store-options">
        <input type="hidden" name="passkey" id="passkey-store-passkey">
    </form>

    <div id="passkey-password-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 px-4">
        <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
            <h2 class="text-lg font-semibold text-slate-900">Confirm your password</h2>
            <p class="mt-1 text-sm text-slate-500">Enter your account password to continue.</p>

            <form id="passkey-password-form">
                @csrf
                <label for="passkey-password" class="mt-5 block text-sm font-medium text-slate-700">
                    Password
                </label>
                <input
                    type="password"
                    id="passkey-password"
                    name="password"
                    autocomplete="off"
                    required
                    class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20"
                >
                <p id="passkey-password-error" class="mt-2 hidden text-sm text-red-600"></p>

                <div class="mt-6 flex justify-end gap-3">
                    <button
                        type="button"
                        id="passkey-password-cancel"
                        class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="rounded-xl bg-[#0F286F] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#0A163E]"
                    >
                        Confirm
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script type="module">
    import { browserSupportsWebAuthn, startRegistration } from 'https://esm.sh/@simplewebauthn/browser@13';

    const addButton = document.getElementById('add-passkey');
    const nameInput = document.getElementById('passkey-name');
    const errorMessage = document.getElementById('passkey-error');
    const unsupportedMessage = document.getElementById('passkey-unsupported');
    const passwordModal = document.getElementById('passkey-password-modal');
    const passwordForm = document.getElementById('passkey-password-form');
    const passwordInput = document.getElementById('passkey-password');
    const passwordError = document.getElementById('passkey-password-error');
    const passwordCancel = document.getElementById('passkey-password-cancel');

    let pendingPasskeyName = '';
    let pendingDeleteForm = null;

    function showError(message) {
        errorMessage.textContent = message;
        errorMessage.classList.remove('hidden');
    }

    function resetButton() {
        addButton.disabled = false;
        addButton.textContent = 'Add passkey';
    }

    function openPasswordConfirmation() {
        passwordInput.value = '';
        passwordError.classList.add('hidden');
        passwordModal.classList.remove('hidden');
        passwordModal.classList.add('flex');
        passwordInput.focus();
    }

    function closePasswordConfirmation() {
        passwordModal.classList.add('hidden');
        passwordModal.classList.remove('flex');
        passwordInput.value = '';
        passwordError.classList.add('hidden');
        pendingDeleteForm = null;
    }

    async function registerPasskey(name) {
        addButton.disabled = true;
        addButton.textContent = 'Waiting for biometrics...';

        try {
            const response = await fetch("{{ route('admin.passkeys.options') }}", {
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) {
                throw new Error('Unable to start passkey registration.');
            }

            const options = await response.json();
            const registration = await startRegistration({ optionsJSON: options });

            document.getElementById('passkey-store-name').value = name;
            document.getElementById('passkey-store-options').value = JSON.stringify(options);
            document.getElementById('passkey-store-passkey').value = JSON.stringify(registration);
            document.getElementById('passkey-store-form').submit();
        } catch (error) {
            document.getElementById('passkey-store-password').value = '';
            showError(error.message || 'Passkey registration failed. Please try again.');
            resetButton();
        }
    }

    const hostnameIsIpAddress = /^\d{1,3}(?:\.\d{1,3}){3}$/.test(window.location.hostname) || window.location.hostname.startsWith('[');

    if (hostnameIsIpAddress) {
        const localhostUrl = `${window.location.protocol}//localhost${window.location.port ? `:${window.location.port}` : ''}`;
        addButton.disabled = true;
        showError(`Open ${localhostUrl} to use a passkey.`);
    } else if (!browserSupportsWebAuthn()) {
        addButton.disabled = true;
        unsupportedMessage.classList.remove('hidden');
    }

    addButton.addEventListener('click', () => {
        const name = nameInput.value.trim();

        if (!name) {
            showError('Enter a name for this passkey.');
            return;
        }

        errorMessage.classList.add('hidden');
        pendingPasskeyName = name;
        openPasswordConfirmation();
    });

    document.querySelectorAll('.passkey-delete-form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            pendingDeleteForm = form;
            openPasswordConfirmation();
        });
    });

    passwordCancel.addEventListener('click', closePasswordConfirmation);

    passwordModal.addEventListener('click', (event) => {
        if (event.target === passwordModal) {
            closePasswordConfirmation();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !passwordModal.classList.contains('hidden')) {
            closePasswordConfirmation();
        }
    });

    passwordForm.addEventListener('submit', (event) => {
        event.preventDefault();

        const password = passwordInput.value;

        if (!password) {
            passwordError.textContent = 'Enter your password.';
            passwordError.classList.remove('hidden');
            return;
        }

        if (pendingDeleteForm) {
            const form = pendingDeleteForm;
            form.querySelector('.passkey-delete-password').value = password;
            closePasswordConfirmation();
            form.submit();
            return;
        }

        document.getElementById('passkey-store-password').value = password;
        const name = pendingPasskeyName;
        closePasswordConfirmation();
        registerPasskey(name);
    });
</script>
@endsection
