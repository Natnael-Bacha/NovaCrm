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
        <main>
            <h1>Two-factor challenge</h1>

            <form onSubmit={submit}>
                <label>
                    Authentication code
                    <input
                        type="text"
                        value={data.code}
                        onChange={(event) => setData('code', event.target.value)}
                        autoComplete="one-time-code"
                    />
                </label>

                <label>
                    Recovery code
                    <input
                        type="text"
                        value={data.recovery_code}
                        onChange={(event) => setData('recovery_code', event.target.value)}
                    />
                </label>

                {errors.code && <div>{errors.code}</div>}
                {errors.recovery_code && <div>{errors.recovery_code}</div>}

                <button type="submit" disabled={processing}>
                    Continue
                </button>
            </form>
        </main>
    );
}
