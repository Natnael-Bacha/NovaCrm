import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

type SecurityProps = {
    canManageTwoFactor?: boolean;
    twoFactorEnabled?: boolean;
};

export default function Security({
    canManageTwoFactor = false,
    twoFactorEnabled = false,
}: SecurityProps) {
    const { data, setData, put, processing, errors } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        put('/settings/password');
    };

    return (
        <main>
            <h1>Security</h1>

            {canManageTwoFactor && (
                <p>
                    Two-factor authentication is required and cannot be
                    disabled. Current status:{' '}
                    {twoFactorEnabled ? 'Enabled' : 'Disabled'}.
                </p>
            )}

            <form onSubmit={submit}>
                <label>
                    Current password
                    <input
                        type="password"
                        value={data.current_password}
                        onChange={(event) =>
                            setData('current_password', event.target.value)
                        }
                        autoComplete="current-password"
                        required
                    />
                </label>

                <label>
                    New password
                    <input
                        type="password"
                        value={data.password}
                        onChange={(event) =>
                            setData('password', event.target.value)
                        }
                        autoComplete="new-password"
                        required
                    />
                </label>

                <label>
                    Confirm password
                    <input
                        type="password"
                        value={data.password_confirmation}
                        onChange={(event) =>
                            setData('password_confirmation', event.target.value)
                        }
                        autoComplete="new-password"
                        required
                    />
                </label>

                {errors.current_password && (
                    <div>{errors.current_password}</div>
                )}
                {errors.password && <div>{errors.password}</div>}

                <button type="submit" disabled={processing}>
                    Update password
                </button>
            </form>
        </main>
    );
}
