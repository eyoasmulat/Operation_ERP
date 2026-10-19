import { FormEvent } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';

type LoginForm = {
    email: string;
    password: string;
    remember: boolean;
};

type LoginPageProps = {
    flash?: {
        status?: string | null;
    };
};

export default function Login() {
    const { flash } = usePage<LoginPageProps>().props;
    const { data, setData, post, processing, errors, reset } = useForm<LoginForm>({
        email: '',
        password: '',
        remember: false,
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (processing) {
            return;
        }

        post('/login', {
            // Never keep the typed password in the form after a failed attempt.
            onError: () => reset('password'),
        });
    }

    const emailInvalid = Boolean(errors.email);

    return (
        <>
            <Head title="Log in" />
            <main className="flex min-h-screen items-center justify-center px-6 py-12">
                <div className="w-full max-w-md rounded-xl bg-white p-8 shadow-sm ring-1 ring-slate-200">
                    <div className="mb-8">
                        <h1 className="text-2xl font-semibold text-slate-900">Welcome back</h1>
                        <p className="mt-2 text-sm text-slate-600">Sign in to continue to your ERP workspace.</p>
                    </div>

                    {flash?.status && (
                        <p role="status" className="mb-5 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 ring-1 ring-amber-200">
                            {flash.status}
                        </p>
                    )}

                    <form className="space-y-5" onSubmit={submit} noValidate>
                        <div>
                            <label className="mb-1 block text-sm font-medium text-slate-700" htmlFor="email">
                                Email
                            </label>
                            <input
                                id="email"
                                name="email"
                                type="email"
                                value={data.email}
                                onChange={(event) => setData('email', event.target.value)}
                                autoComplete="email"
                                autoFocus
                                required
                                aria-invalid={emailInvalid}
                                aria-describedby={emailInvalid ? 'email-error' : undefined}
                                className="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-slate-900 outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200"
                            />
                            {errors.email && (
                                <p id="email-error" role="alert" className="mt-1 text-sm text-red-600">
                                    {errors.email}
                                </p>
                            )}
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium text-slate-700" htmlFor="password">
                                Password
                            </label>
                            <input
                                id="password"
                                name="password"
                                type="password"
                                value={data.password}
                                onChange={(event) => setData('password', event.target.value)}
                                autoComplete="current-password"
                                required
                                aria-invalid={Boolean(errors.password)}
                                aria-describedby={errors.password ? 'password-error' : undefined}
                                className="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-slate-900 outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200"
                            />
                            {errors.password && (
                                <p id="password-error" role="alert" className="mt-1 text-sm text-red-600">
                                    {errors.password}
                                </p>
                            )}
                        </div>

                        <div className="flex items-center justify-between">
                            <label className="flex items-center gap-2 text-sm text-slate-600">
                                <input
                                    type="checkbox"
                                    name="remember"
                                    checked={data.remember}
                                    onChange={(event) => setData('remember', event.target.checked)}
                                    className="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                />
                                Remember me
                            </label>
                            <Link href="/forgot-password" className="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                                Forgot your password?
                            </Link>
                        </div>

                        <button
                            type="submit"
                            disabled={processing}
                            className="w-full rounded-lg bg-indigo-600 px-4 py-2.5 font-medium text-white transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            {processing ? 'Signing in...' : 'Sign in'}
                        </button>
                    </form>

                    <p className="mt-6 text-center text-sm text-slate-500">Company ERP &amp; Operations Management</p>
                </div>
            </main>
        </>
    );
}
