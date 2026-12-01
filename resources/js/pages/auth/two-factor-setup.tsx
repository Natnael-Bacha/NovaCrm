import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

type TwoFactorSetupProps = {
    qrCode: string;
    secretKey: string;
    recoveryCodes: string[];
};

export default function TwoFactorSetup({
    qrCode,
    secretKey,
    recoveryCodes,
}: TwoFactorSetupProps) {
    const { data, setData, post, processing, errors } = useForm({
        code: '',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        post('/two-factor/setup');
    };

    return (
        <main className="flex min-h-screen items-center justify-center bg-gray-100 px-4 py-10 dark:bg-gray-950">
            <div className="w-full max-w-3xl rounded-2xl border border-gray-200 bg-white p-6 shadow-xl sm:p-8 dark:border-gray-800 dark:bg-gray-900">
                <div className="mb-8">
                    <span className="inline-flex rounded-full bg-gray-950 px-3 py-1 text-xs font-semibold tracking-wide text-white uppercase dark:bg-white dark:text-gray-950">
                        Required security step
                    </span>

                    <h1 className="mt-4 text-2xl font-bold tracking-tight text-gray-950 sm:text-3xl dark:text-white">
                        Set up two-factor authentication
                    </h1>

                    <p className="mt-2 max-w-2xl text-sm leading-6 text-gray-600 dark:text-gray-400">
                        Two-factor authentication is required to access your
                        account. Scan the QR code with Google Authenticator,
                        then enter the six-digit code to continue.
                    </p>
                </div>

                <div className="grid gap-8 md:grid-cols-2">
                    <div>
                        <div className="mx-auto flex aspect-square w-full max-w-64 items-center justify-center rounded-xl border border-gray-200 bg-white p-4 shadow-sm [&_svg]:h-full [&_svg]:w-full">
                            <div
                                className="w-full"
                                dangerouslySetInnerHTML={{ __html: qrCode }}
                            />
                        </div>

                        <p className="mt-4 text-center text-sm text-gray-500 dark:text-gray-400">
                            Open Google Authenticator and scan this code.
                        </p>
                    </div>

                    <div className="flex flex-col justify-center">
                        <div>
                            <h2 className="text-sm font-semibold text-gray-950 dark:text-white">
                                Can&apos;t scan the QR code?
                            </h2>
                            <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                Enter this setup key manually in the app.
                            </p>
                            <code className="mt-3 block overflow-x-auto rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 font-mono text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-200">
                                {secretKey}
                            </code>
                        </div>

                        <form onSubmit={submit} className="mt-6 space-y-4">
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
                                    maxLength={6}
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

                            <button
                                type="submit"
                                disabled={processing}
                                className="w-full rounded-xl bg-gray-950 px-4 py-3 text-sm font-semibold text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-white dark:text-gray-950 dark:hover:bg-gray-200"
                            >
                                Confirm and continue
                            </button>
                        </form>
                    </div>
                </div>

                <div className="mt-8 rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-800 dark:bg-gray-950">
                    <h2 className="text-sm font-semibold text-gray-950 dark:text-white">
                        Recovery codes
                    </h2>
                    <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Store these codes somewhere safe. Each code can be used
                        once if you lose access to your authenticator app.
                    </p>

                    <ul className="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        {recoveryCodes.map((code) => (
                            <li
                                key={code}
                                className="rounded-lg border border-gray-200 bg-white px-3 py-2 text-center font-mono text-xs text-gray-800 select-all dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200"
                            >
                                {code}
                            </li>
                        ))}
                    </ul>
                </div>
            </div>
        </main>
    );
}
