<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Dashboard Error</title>
    <style>
        body {
            margin: 0;
            padding: 2rem;
            background: #f8fafc;
            color: #0f172a;
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
        }

        main {
            max-width: 56rem;
            margin: 3rem auto;
            padding: 2rem;
            border: 1px solid #cbd5e1;
            border-radius: 1rem;
            background: #fff;
        }

        h1 {
            margin-top: 0;
        }

        dt {
            margin-top: 1.25rem;
            font-weight: 700;
        }

        dd {
            margin: 0.4rem 0 0;
            overflow-wrap: anywhere;
            white-space: pre-wrap;
        }

        .notice {
            color: #92400e;
        }
    </style>
</head>
<body>
    <main>
        <h1>Dashboard error</h1>
        <p class="notice">Temporary diagnostics are enabled for this admin dashboard.</p>

        <dl>
            <dt>Exception</dt>
            <dd>{{ $exceptionClass }}</dd>

            <dt>Message</dt>
            <dd>{{ $message }}</dd>

            <dt>Location</dt>
            <dd>{{ $file }}:{{ $line }}</dd>
        </dl>
    </main>
</body>
</html>
