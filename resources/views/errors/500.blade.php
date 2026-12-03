<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Server Error</title>
    <style>
        :root {
            color-scheme: light dark;
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
            background: #f8fafc;
            color: #0f172a;
        }

        .card {
            max-width: 32rem;
            margin: 1.5rem;
            padding: 2.5rem;
            border-radius: 1rem;
            background: #ffffff;
            box-shadow: 0 20px 45px rgba(15, 23, 42, 0.12);
            text-align: center;
        }

        .code {
            font-size: 3rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            color: #0f286f;
        }

        h1 {
            margin: 1rem 0 0.5rem;
            font-size: 1.35rem;
        }

        p {
            margin: 0.5rem 0 0;
            line-height: 1.6;
            color: #475569;
        }

        a {
            display: inline-block;
            margin-top: 1.5rem;
            padding: 0.65rem 1.25rem;
            border-radius: 0.65rem;
            background: #0f286f;
            color: #ffffff;
            font-weight: 600;
            text-decoration: none;
        }

        a:hover {
            background: #143594;
        }

        @media (prefers-color-scheme: dark) {
            body {
                background: #020617;
                color: #e2e8f0;
            }

            .card {
                background: #0f172a;
                box-shadow: none;
            }

            .code {
                color: #93c5fd;
            }

            p {
                color: #94a3b8;
            }
        }
    </style>
</head>
<body>
    <main class="card">
        <div class="code">500</div>
        <h1>Something went wrong</h1>
        <p>
            An unexpected error occurred while processing your request.
            Please try again later. If the problem persists, contact your administrator.
        </p>
        <a href="/">Return to the dashboard</a>
    </main>
</body>
</html>
