<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Novatra CRM - Verify Email</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-gray-950 flex items-center justify-center p-6">

    <div class="w-full max-w-md bg-white rounded-2xl shadow-xl p-8">

        <div class="mb-8">
            <h1 class="text-2xl font-bold text-gray-900">Verify Your Email Address</h1>
            <p class="text-gray-500 mt-2 text-sm">
                Check your inbox for a verification link sent to
                <span class="font-medium text-gray-900">{{ $email }}</span>.
                Verify your email to continue accessing the CRM.
            </p>
        </div>

        @if (session('status'))
            <div class="bg-green-50 text-green-700 p-4 rounded-lg mb-5 text-sm">
                {{ session('status') === 'verification-link-sent'
                    ? 'A new verification link has been sent to your email address.'
                    : session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="bg-red-50 text-red-600 p-4 rounded-lg mb-5 text-sm">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <button
                type="submit"
                class="w-full bg-gray-950 text-white py-3 rounded-xl font-semibold hover:bg-gray-800 transition"
            >
                Resend Verification Email
            </button>
        </form>

        <form method="POST" action="{{ route('logout') }}" class="mt-4">
            @csrf
            <button type="submit" class="w-full text-sm text-gray-500 hover:text-gray-800 transition">
                Log out
            </button>
        </form>
    </div>

</body>
</html>
