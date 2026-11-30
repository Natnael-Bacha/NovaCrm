<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Novatra CRM - Forgot Password</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-gray-950 flex items-center justify-center p-6">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-xl p-8">
        <div class="mb-8">
            <h1 class="text-2xl font-bold text-gray-900">Forgot Your Password?</h1>
            <p class="text-gray-500 mt-2 text-sm">
                Enter your email address. We will send one email with a signed reset link and a one-time code. Open the link to enter the code.
            </p>
        </div>

        @if (session('status'))
            <div class="bg-green-50 text-green-700 p-4 rounded-lg mb-5 text-sm">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="bg-red-50 text-red-600 p-4 rounded-lg mb-5 text-sm">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('password.email') }}">
            @csrf

            <div class="mb-6">
                <label for="email" class="block text-sm font-medium text-gray-700 mb-2">
                    Email Address
                </label>
                <input
                    id="email"
                    type="email"
                    name="email"
                    value="{{ old('email') }}"
                    placeholder="name@company.com"
                    required
                    autocomplete="email"
                    class="w-full px-4 py-3 rounded-xl border border-gray-300 focus:ring-2 focus:ring-gray-900 focus:outline-none"
                />
            </div>

            <button
                type="submit"
                class="w-full bg-gray-950 text-white py-3 rounded-xl font-semibold hover:bg-gray-800 transition"
            >
                Send Recovery Instructions
            </button>
        </form>

        <a href="{{ route('login') }}" class="block mt-5 text-center text-sm text-gray-600 hover:text-gray-900 hover:underline">
            Back to sign in
        </a>
    </div>
</body>
</html>
