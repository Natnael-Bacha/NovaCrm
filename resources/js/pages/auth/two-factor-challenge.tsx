import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

export default function TwoFactorChallenge() {
    const { data, setData, post, processing, errors } = useForm({
        code: '',
        recovery_code: '',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        post('/two-factor-challenge');
    };

    return (
        <main className="flex min-h-screen items-center justify-center bg-gray-100 p-4 dark:bg-gray-950">
            <div className="w-full max-w-md rounded-xl border border-gray-200 bg-white p-6 shadow-lg dark:border-gray-800 dark:bg-gray-900">
                <h1 className="mb-4 text-xl font-bold text-gray-950 dark:text-white">
                    Two-factor challenge
                </h1>

                <p className="mb-6 text-sm text-gray-600 dark:text-gray-400">
                    Enter the six-digit code from your authenticator app.
                </p>

                <form onSubmit={submit} className="space-y-4">
                    <div>
                        <label
                            htmlFor="code"
                            className="block text-sm font-medium text-gray-700 dark:text-gray-300"
                        >
                            Authentication code
                        </label>
                        <input
                            id="code"
                            type="text"
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            placeholder="000000"
                            value={data.code}
                            onChange={(event) =>
                                setData('code', event.target.value)
                            }
                            className="mt-2 w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-center font-mono text-lg tracking-[0.4em] text-gray-950 shadow-sm transition outline-none focus:border-gray-950 focus:ring-2 focus:ring-gray-950/10 dark:border-gray-700 dark:bg-gray-950 dark:text-white dark:focus:border-white dark:focus:ring-white/10"
                            required
                        />
                    </div>

                    {errors.code && (
                        <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300">
                            {errors.code}
                        </p>
                    )}

                    {errors.recovery_code && (
                        <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300">
                            {errors.recovery_code}
                        </p>
                    )}

                    <button
                        type="submit"
                        disabled={processing}
                        className="w-full rounded-xl bg-gray-950 px-4 py-3 text-sm font-semibold text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-white dark:text-gray-950 dark:hover:bg-gray-200"
                    >
                        Continue
                    </button>
                </form>
            </div>
        </main>
    );
}
