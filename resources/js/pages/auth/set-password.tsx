import { FormEvent } from 'react';
import { Head, useForm } from '@inertiajs/react';

type SetPasswordProps = {
    token: string;
    email: string;
};

type SetPasswordForm = {
    token: string;
    email: string;
    password: string;
    password_confirmation: string;
};

export default function SetPassword({ token, email }: SetPasswordProps) {
    const { data, setData, post, processing, errors, reset } = useForm<SetPasswordForm>({
        token,
        email,
        password: '',
        password_confirmation: '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (processing) {
            return;
        }

        post('/account/setup', {
            onError: () => reset('password', 'password_confirmation'),
        });
    }

    return (
        <>
            <Head title="Set your password" />
            <main className="flex min-h-screen items-center justify-center px-6 py-12">
                <div className="w-full max-w-md rounded-xl bg-white p-8 shadow-sm ring-1 ring-slate-200">
                    <h1 className="text-2xl font-semibold text-slate-900">Set your password</h1>
                    <p className="mt-2 text-sm text-slate-600">
                        Choose a password for <span className="font-medium">{email || 'your account'}</span>. Use at least 12 characters.
                    </p>

                    {errors.email && (
                        <p role="alert" className="mt-5 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 ring-1 ring-red-200">
                            {errors.email}
                        </p>
                    )}

                    <form className="mt-6 space-y-5" onSubmit={submit} noValidate>
                        <div>
                            <label className="mb-1 block text-sm font-medium text-slate-700" htmlFor="password">
                                New password
                            </label>
                            <input
                                id="password"
                                type="password"
                                value={data.password}
                                onChange={(event) => setData('password', event.target.value)}
                                autoComplete="new-password"
                                autoFocus
                                required
                                aria-invalid={Boolean(errors.password)}
                                className="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-slate-900 outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200"
                            />
                            {errors.password && (
                                <p role="alert" className="mt-1 text-sm text-red-600">
                                    {errors.password}
                                </p>
                            )}
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium text-slate-700" htmlFor="password_confirmation">
                                Confirm password
                            </label>
                            <input
                                id="password_confirmation"
                                type="password"
                                value={data.password_confirmation}
                                onChange={(event) => setData('password_confirmation', event.target.value)}
                                autoComplete="new-password"
                                required
                                className="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-slate-900 outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200"
                            />
                        </div>

                        <button
                            type="submit"
                            disabled={processing}
                            className="w-full rounded-lg bg-indigo-600 px-4 py-2.5 font-medium text-white transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            {processing ? 'Saving...' : 'Save password'}
                        </button>
                    </form>
                </div>
            </main>
        </>
    );
}
