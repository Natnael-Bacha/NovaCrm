<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Novatra CRM - Change Password</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" />
    <style>
        .password-toggle {
            cursor: pointer;
            transition: color 0.2s;
        }
        .password-toggle:hover {
            color: #1f2937;
        }
    </style>
</head>
<body class="min-h-screen bg-gray-950 flex items-center justify-center p-6">

    <div class="w-full max-w-md bg-white rounded-2xl shadow-xl p-8">

        <div class="mb-8">
            <h1 class="text-2xl font-bold text-gray-900">Change Your Password</h1>
            <p class="text-gray-500 mt-2 text-sm">
                Choose a new password, then confirm the change with a one-time code sent to your email address.
            </p>
        </div>

        @if ($errors->any())
            <div class="bg-red-50 text-red-600 p-4 rounded-lg mb-5 text-sm">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        @if (session('status'))
            <div class="bg-green-50 text-green-700 p-4 rounded-lg mb-5 text-sm">
                {{ session('status') }}
            </div>
        @endif

        <form method="POST" action="{{ route('password.change.update') }}">
            @csrf
            @method('PUT')

            <div class="mb-5">
                <label for="current_password" class="block text-sm font-medium text-gray-700 mb-2">
                    Current Password
                </label>
                <div class="relative">
                    <input
                        id="current_password"
                        type="password"
                        name="current_password"
                        required
                        autocomplete="current-password"
                        class="w-full px-4 py-3 rounded-xl border border-gray-300 focus:ring-2 focus:ring-gray-900 focus:outline-none pr-12"
                    />
                    <button
                        type="button"
                        data-password-toggle="current_password"
                        aria-label="Show password"
                        aria-pressed="false"
                        class="password-toggle absolute inset-y-0 right-0 flex items-center pr-4 text-gray-500 hover:text-gray-800 focus:outline-none"
                    >
                        <i class="fas fa-eye"></i>
                    </button>
                </div>
            </div>

            <div class="mb-5">
                <label for="password" class="block text-sm font-medium text-gray-700 mb-2">
                    New Password
                </label>
                <div class="relative">
                    <input
                        id="password"
                        type="password"
                        name="password"
                        required
                        autocomplete="new-password"
                        class="w-full px-4 py-3 rounded-xl border border-gray-300 focus:ring-2 focus:ring-gray-900 focus:outline-none pr-12"
                    />
                    <button
                        type="button"
                        data-password-toggle="password"
                        aria-label="Show password"
                        aria-pressed="false"
                        class="password-toggle absolute inset-y-0 right-0 flex items-center pr-4 text-gray-500 hover:text-gray-800 focus:outline-none"
                    >
                        <i class="fas fa-eye"></i>
                    </button>
                </div>
            </div>

            <div class="mb-5">
                <label for="password_confirmation" class="block text-sm font-medium text-gray-700 mb-2">
                    Confirm New Password
                </label>
                <div class="relative">
                    <input
                        id="password_confirmation"
                        type="password"
                        name="password_confirmation"
                        required
                        autocomplete="new-password"
                        class="w-full px-4 py-3 rounded-xl border border-gray-300 focus:ring-2 focus:ring-gray-900 focus:outline-none pr-12"
                    />
                    <button
                        type="button"
                        data-password-toggle="password_confirmation"
                        aria-label="Show password"
                        aria-pressed="false"
                        class="password-toggle absolute inset-y-0 right-0 flex items-center pr-4 text-gray-500 hover:text-gray-800 focus:outline-none"
                    >
                        <i class="fas fa-eye"></i>
                    </button>
                </div>
            </div>

            <p class="text-xs text-gray-500 mb-6">
                Use at least 12 characters with uppercase and lowercase letters, a number, and a symbol. Avoid names, dates, and passwords used elsewhere. New passwords are checked against Have I Been Pwned. We will email you a one-time code before saving the change.
            </p>

            <button
                type="submit"
                class="w-full bg-gray-950 text-white py-3 rounded-xl font-semibold hover:bg-gray-800 transition"
            >
                Send Verification Code
            </button>
        </form>

        <form method="POST" action="{{ route('logout') }}" class="mt-4">
            @csrf
            <button type="submit" class="w-full text-sm text-gray-500 hover:text-gray-800 transition">
                Log out
            </button>
        </form>
    </div>

    <script>
        (function () {
            var toggles = document.querySelectorAll('[data-password-toggle]');

            toggles.forEach(function (toggle) {
                var field = document.getElementById(toggle.getAttribute('data-password-toggle'));
                var icon = toggle.querySelector('i');

                if (!field || !icon) {
                    return;
                }

                toggle.addEventListener('click', function () {
                    var isVisible = field.getAttribute('type') === 'text';

                    field.setAttribute('type', isVisible ? 'password' : 'text');
                    icon.classList.toggle('fa-eye', isVisible);
                    icon.classList.toggle('fa-eye-slash', !isVisible);
                    toggle.setAttribute('aria-pressed', isVisible ? 'false' : 'true');
                    toggle.setAttribute('aria-label', isVisible ? 'Show password' : 'Hide password');
                });
            });
        })();
    </script>

</body>
</html>
