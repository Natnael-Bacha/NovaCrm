<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <title>Novatra CRM - Login</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Font Awesome for eye icon (optional, but clean) -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" />
    <style>
        /* subtle transition for eye button */
        .password-toggle {
            cursor: pointer;
            transition: color 0.2s;
        }
        .password-toggle:hover {
            color: #1f2937; /* gray-800 */
        }
    </style>
</head>
<body class="min-h-screen bg-gray-950 flex items-center justify-center">

    <div class="w-full min-h-screen flex">

        <!-- Left Branding Section -->
        <div class="hidden lg:flex w-1/2 bg-gray-950 text-white p-12 flex-col justify-between">
            <div>
                <h1 class="text-4xl font-bold tracking-wide">NOVATRA</h1>
                <p class="text-gray-400 mt-2">CRM & Business Management Platform</p>
            </div>
            <div>
                <h2 class="text-5xl font-bold leading-tight">
                    Manage Leads.<br />
                    Close Deals.<br />
                    Scale Faster.
                </h2>
                <p class="text-gray-400 mt-6 text-lg max-w-lg">
                    Empower your real estate team with smart lead tracking,
                    sales pipelines, and performance insights.
                </p>
                <div class="mt-10 grid grid-cols-3 gap-5">
                    <div class="bg-white/10 rounded-xl p-4">
                        <p class="text-2xl font-bold">10K+</p>
                        <p class="text-gray-400 text-sm">Leads Managed</p>
                    </div>
                    <div class="bg-white/10 rounded-xl p-4">
                        <p class="text-2xl font-bold">50+</p>
                        <p class="text-gray-400 text-sm">Agents</p>
                    </div>
                    <div class="bg-white/10 rounded-xl p-4">
                        <p class="text-2xl font-bold">24/7</p>
                        <p class="text-gray-400 text-sm">Tracking</p>
                    </div>
                </div>
            </div>
            <p class="text-gray-500 text-sm">© 2026 Novatra Solution</p>
        </div>

        <!-- Login Section -->
        <div class="w-full lg:w-1/2 bg-white flex items-center justify-center p-8">
            <div class="w-full max-w-md">

                <div class="mb-10">
                    <h2 class="text-3xl font-bold text-gray-900">Welcome Back</h2>
                    <p class="text-gray-500 mt-2">Login to your CRM account</p>
                </div>

                @if (session('status'))
                    <div class="bg-green-50 text-green-700 p-4 rounded-lg mb-5">
                        {{ session('status') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="bg-red-50 text-red-600 p-4 rounded-lg mb-5">
                        @foreach ($errors->all() as $error)
                            <p>{{ $error }}</p>
                        @endforeach
                    </div>
                @endif

                <form method="POST" action="{{ route('login') }}">
                    @csrf

                    <!-- Email -->
                    <div class="mb-5">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Email Address</label>
                        <input
                            type="email"
                            name="email"
                            value="{{ old('email') }}"
                            placeholder="name@company.com"
                            required
                            class="w-full px-4 py-3 rounded-xl border border-gray-300 focus:ring-2 focus:ring-gray-900 focus:outline-none"
                        />
                    </div>

                    <!-- Password with Show/Hide toggle -->
                    <div class="mb-5">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Password</label>
                        <div class="relative">
                            <input
                                id="password-field"
                                type="password"
                                name="password"
                                placeholder="••••••••"
                                required
                                class="w-full px-4 py-3 rounded-xl border border-gray-300 focus:ring-2 focus:ring-gray-900 focus:outline-none pr-12"
                            />
                            <span
                                id="toggle-password"
                                class="password-toggle absolute inset-y-0 right-0 flex items-center pr-4 text-gray-500 hover:text-gray-800"
                            >
                                <i id="eye-icon" class="fas fa-eye"></i>
                            </span>
                        </div>
                    </div>

                    <!-- Remember & Forgot -->
                    <div class="flex justify-between items-center mb-6">
                        <label class="flex items-center gap-2 text-sm text-gray-600">
                            <input type="checkbox" name="remember" class="rounded" />
                            Remember me
                        </label>
                        <a href="{{ route('password.request') }}" class="text-sm font-medium text-gray-900 hover:underline">
                            Forgot password?
                        </a>
                    </div>

                    <button
                        id="signin-btn"
                        type="submit"
                        class="w-full bg-gray-950 text-white py-3 rounded-xl font-semibold hover:bg-gray-800 transition"
                    >
                        Sign In
                    </button>
                </form>

                <div class="relative my-6">
                    <div class="absolute inset-0 flex items-center">
                        <div class="w-full border-t border-gray-200"></div>
                    </div>
                    <div class="relative flex justify-center text-xs uppercase">
                        <span class="bg-white px-3 text-gray-400">or</span>
                    </div>
                </div>

                <button
                    type="button"
                    id="passkey-signin"
                    class="w-full border border-gray-300 bg-white py-3 rounded-xl font-semibold text-gray-900 hover:bg-gray-50 transition disabled:cursor-not-allowed disabled:opacity-60"
                >
                    Sign in with a passkey
                </button>

                <p id="passkey-login-error" class="mt-3 hidden text-sm text-red-600"></p>

                <form id="passkey-login-form" method="POST" action="{{ route('passkeys.login') }}" class="hidden">
                    @csrf
                </form>

                <p class="text-center text-gray-400 text-sm mt-8">
                    Secure access for authorized team members
                </p>
            </div>
        </div>
    </div>

    <!-- Toggle password visibility script -->
    <script>
        (function() {
            var toggleBtn = document.getElementById('toggle-password');
            var passwordField = document.getElementById('password-field');
            var eyeIcon = document.getElementById('eye-icon');

            if (toggleBtn && passwordField && eyeIcon) {
                toggleBtn.addEventListener('click', function() {
                    var type = passwordField.getAttribute('type') === 'password' ? 'text' : 'password';
                    passwordField.setAttribute('type', type);
                    if (type === 'password') {
                        eyeIcon.classList.remove('fa-eye-slash');
                        eyeIcon.classList.add('fa-eye');
                    } else {
                        eyeIcon.classList.remove('fa-eye');
                        eyeIcon.classList.add('fa-eye-slash');
                    }
                });
            }

            var signinBtn = document.getElementById('signin-btn');
            if (signinBtn) {
                signinBtn.closest('form').addEventListener('submit', function() {
                    if (signinBtn.disabled) return;
                    signinBtn.dataset.originalHtml = signinBtn.innerHTML;
                    signinBtn.innerHTML = '<svg class="animate-spin h-4 w-4 mr-2 inline-block" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg> Signing in...';
                    signinBtn.disabled = true;
                    signinBtn.style.opacity = '0.7';
                    signinBtn.style.pointerEvents = 'none';
                });
            }
        })();
    </script>

    <script type="module">
        import { browserSupportsWebAuthn, startAuthentication } from 'https://esm.sh/@simplewebauthn/browser@13';

        const passkeyButton = document.getElementById('passkey-signin');
        const passkeyError = document.getElementById('passkey-login-error');
        const hostnameIsIpAddress = /^\d{1,3}(?:\.\d{1,3}){3}$/.test(window.location.hostname) || window.location.hostname.startsWith('[');

        if (hostnameIsIpAddress) {
            const localhostUrl = `${window.location.protocol}//localhost${window.location.port ? `:${window.location.port}` : ''}`;
            passkeyButton.disabled = true;
            passkeyButton.textContent = `Open ${localhostUrl} to use a passkey`;
        } else if (!browserSupportsWebAuthn()) {
            passkeyButton.disabled = true;
            passkeyButton.textContent = 'Passkeys are not supported in this browser';
        }

        passkeyButton.addEventListener('click', async () => {
            passkeyError.classList.add('hidden');
            passkeyButton.disabled = true;
            passkeyButton.textContent = 'Waiting for biometrics...';

            try {
                const response = await fetch("{{ route('passkeys.authentication_options') }}", {
                    headers: { Accept: 'application/json' },
                });

                if (!response.ok) {
                    throw new Error('Unable to start passkey sign in.');
                }

                const options = await response.json();
                const authentication = await startAuthentication({ optionsJSON: options });

                const form = document.getElementById('passkey-login-form');
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'start_authentication_response';
                input.value = JSON.stringify(authentication);
                form.appendChild(input);
                form.submit();
            } catch (error) {
                passkeyError.textContent = error.message || 'Passkey sign in failed. Please try again.';
                passkeyError.classList.remove('hidden');
                passkeyButton.disabled = false;
                passkeyButton.textContent = 'Sign in with a passkey';
            }
        });
    </script>

</body>
</html>