import { useState } from 'react';

interface TwoFactorChallengeProps {
    csrfToken: string;
    errors?: Record<string, string>;
}

export default function TwoFactorChallenge({
    csrfToken,
    errors = {},
}: TwoFactorChallengeProps) {
    const [processing, setProcessing] = useState(false);
    const [usingRecoveryCode, setUsingRecoveryCode] = useState(
        Boolean(errors.recovery_code),
    );

    return (
        <main className="flex min-h-screen items-center justify-center bg-gray-100 p-4 dark:bg-gray-950">
            <div className="w-full max-w-md rounded-xl border border-gray-200 bg-white p-6 shadow-lg dark:border-gray-800 dark:bg-gray-900">
                <h1 className="mb-4 text-xl font-bold text-gray-950 dark:text-white">
                    Two-factor challenge
                </h1>

                <p className="mb-6 text-sm text-gray-600 dark:text-gray-400">
                    {usingRecoveryCode
                        ? 'Enter one of your saved recovery codes.'
                        : 'Enter the six-digit code from your authenticator app.'}
                </p>

                <form
                    action="/two-factor-challenge"
                    method="POST"
                    target="_self"
                    onSubmit={(event) => {
                        setProcessing(true);

                        if (usingRecoveryCode) {
                            const field =
                                event.currentTarget.elements.namedItem(
                                    'recovery_code',
                                );

                            if (field instanceof HTMLInputElement) {
                                field.value = field.value.trim();
                            }
                        }
                    }}
                    className="space-y-4"
                >
                    <input type="hidden" name="_token" value={csrfToken} />
                    <div>
                        <label
                            htmlFor={
                                usingRecoveryCode ? 'recovery_code' : 'code'
                            }
                            className="block text-sm font-medium text-gray-700 dark:text-gray-300"
                        >
                            {usingRecoveryCode
                                ? 'Recovery code'
                                : 'Authentication code'}
                        </label>
                        <input
                            key={usingRecoveryCode ? 'recovery_code' : 'code'}
                            id={usingRecoveryCode ? 'recovery_code' : 'code'}
                            type="text"
                            name={usingRecoveryCode ? 'recovery_code' : 'code'}
                            inputMode={usingRecoveryCode ? 'text' : 'numeric'}
                            autoCapitalize="off"
                            autoComplete={
                                usingRecoveryCode ? 'off' : 'one-time-code'
                            }
                            autoCorrect="off"
                            placeholder={usingRecoveryCode ? '' : '000000'}
                            spellCheck={false}
                            className={`mt-2 w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-gray-950 shadow-sm transition outline-none focus:border-gray-950 focus:ring-2 focus:ring-gray-950/10 dark:border-gray-700 dark:bg-gray-950 dark:text-white dark:focus:border-white dark:focus:ring-white/10 ${
                                usingRecoveryCode
                                    ? 'font-mono'
                                    : 'text-center font-mono text-lg tracking-[0.4em]'
                            }`}
                            required
                        />
                    </div>

                    {!usingRecoveryCode && errors.code && (
                        <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300">
                            {errors.code}
                        </p>
                    )}

                    {usingRecoveryCode && errors.recovery_code && (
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

                    <button
                        type="button"
                        onClick={() =>
                            setUsingRecoveryCode((current) => !current)
                        }
                        className="w-full text-sm font-medium text-gray-600 underline underline-offset-4 hover:text-gray-950 dark:text-gray-400 dark:hover:text-white"
                    >
                        {usingRecoveryCode
                            ? 'Use an authenticator code instead'
                            : 'Use a recovery code instead'}
                    </button>
                </form>
            </div>
        </main>
    );
}
