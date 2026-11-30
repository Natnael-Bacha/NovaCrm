<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Novatra CRM - Verify Password Change</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-gray-950 flex items-center justify-center p-6">

    <div class="w-full max-w-md bg-white rounded-2xl shadow-xl p-8">

        <div class="mb-8">
            <h1 class="text-2xl font-bold text-gray-900">Verify It's You</h1>
            <p class="text-gray-500 mt-2 text-sm">
                Enter the one-time code sent to your email address to finish changing your password.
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

        <form method="POST" action="{{ route('password.change.confirm') }}">
            @csrf

            <div class="mb-6">
                <label for="code" class="block text-sm font-medium text-gray-700 mb-2">
                    One-Time Email Code
                </label>
                <input
                    id="code"
                    type="text"
                    name="code"
                    inputmode="numeric"
                    pattern="[0-9]{6}"
                    maxlength="6"
                    required
                    autocomplete="one-time-code"
                    class="w-full px-4 py-3 rounded-xl border border-gray-300 focus:ring-2 focus:ring-gray-900 focus:outline-none tracking-[0.4em]"
                />
                <p class="text-xs text-gray-500 mt-2">The code expires after 10 minutes.</p>
            </div>

            <button
                type="submit"
                class="w-full bg-gray-950 text-white py-3 rounded-xl font-semibold hover:bg-gray-800 transition"
            >
                Confirm Password Change
            </button>
        </form>

        <a href="{{ route('password.change') }}" class="block mt-5 text-center text-sm text-gray-500 hover:text-gray-900">
            Request a new code
        </a>
    </div>

</body>
</html>
