<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Novatra CRM - Reset Password</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-gray-950 flex items-center justify-center p-6">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-xl p-8">
        <div class="mb-8">
            <h1 class="text-2xl font-bold text-gray-900">Choose a New Password</h1>
            <p class="text-gray-500 mt-2 text-sm">
                Enter the one-time code from your recovery email and choose a new password.
            </p>
        </div>

        @if ($errors->any())
            <div class="bg-red-50 text-red-600 p-4 rounded-lg mb-5 text-sm">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('password.update') }}">
            @csrf

            <input type="hidden" name="token" value="{{ $token }}" />
            <input type="hidden" name="email" value="{{ $email }}" />

            <div class="mb-5">
                <label for="otp" class="block text-sm font-medium text-gray-700 mb-2">
                    One-Time Recovery Code
                </label>
                <input
                    id="otp"
                    type="text"
                    name="otp"
                    inputmode="numeric"
                    pattern="[0-9]{6}"
                    maxlength="6"
                    required
                    autocomplete="one-time-code"
                    class="w-full px-4 py-3 rounded-xl border border-gray-300 focus:ring-2 focus:ring-gray-900 focus:outline-none tracking-[0.4em]"
                />
                <p class="text-xs text-gray-500 mt-2">The 6-digit code expires after 10 minutes.</p>
            </div>

            <div class="mb-5">
                <label for="password" class="block text-sm font-medium text-gray-700 mb-2">
                    New Password
                </label>
                <input
                    id="password"
                    type="password"
                    name="password"
                    required
                    autocomplete="new-password"
                    class="w-full px-4 py-3 rounded-xl border border-gray-300 focus:ring-2 focus:ring-gray-900 focus:outline-none"
                />
            </div>

            <div class="mb-6">
                <label for="password_confirmation" class="block text-sm font-medium text-gray-700 mb-2">
                    Confirm New Password
                </label>
                <input
                    id="password_confirmation"
                    type="password"
                    name="password_confirmation"
                    required
                    autocomplete="new-password"
                    class="w-full px-4 py-3 rounded-xl border border-gray-300 focus:ring-2 focus:ring-gray-900 focus:outline-none"
                />
            </div>

            <p class="text-xs text-gray-500 mb-6">
                Use at least 12 characters with uppercase and lowercase letters, a number, and a symbol. Avoid names, dates, and passwords used elsewhere. New passwords are checked against Have I Been Pwned.
            </p>

            <button
                type="submit"
                class="w-full bg-gray-950 text-white py-3 rounded-xl font-semibold hover:bg-gray-800 transition"
            >
                Reset Password
            </button>
        </form>

        <a href="{{ route('login') }}" class="block mt-5 text-center text-sm text-gray-600 hover:text-gray-900 hover:underline">
            Back to sign in
        </a>
    </div>
</body>
</html>
