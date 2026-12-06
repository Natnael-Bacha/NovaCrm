import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

export default function ConfirmPassword() {
    const { data, setData, post, processing, errors } = useForm({
        password: '',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        post('/user/confirm-password');
    };

    return (
        <main>
            <h1>Confirm password</h1>

            <form onSubmit={submit}>
                <input
                    type="password"
                    value={data.password}
                    onChange={(event) =>
                        setData('password', event.target.value)
                    }
                    autoComplete="current-password"
                    required
                />

                {errors.password && <div>{errors.password}</div>}

                <button type="submit" disabled={processing}>
                    Confirm
                </button>
            </form>
        </main>
    );
}
