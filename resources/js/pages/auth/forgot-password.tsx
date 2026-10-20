import { FormEvent } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';

type ForgotPasswordProps = {
    flash?: { status?: string | null };
};

export default function ForgotPassword() {
    const { flash } = usePage<ForgotPasswordProps>().props;
    const { data, setData, post, processing, errors } = useForm({ email: '' });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (!processing) {
            post('/forgot-password');
        }
    }

    return (
        <>
            <Head title="Forgot your password?" />
            <main className="flex min-h-screen items-center justify-center px-6 py-12">
                <div className="w-full max-w-md rounded-xl bg-white p-8 shadow-sm ring-1 ring-slate-200">
                    <h1 className="text-2xl font-semibold text-slate-900">Forgot your password?</h1>
                    <p className="mt-2 text-sm text-slate-600">Enter your email and, if there is an account for it, we will send you a link to choose a new password.</p>

                    {flash?.status && (
                        <p role="status" className="mt-5 rounded-lg bg-indigo-50 px-3 py-2 text-sm text-indigo-800 ring-1 ring-indigo-200">
                            {flash.status}
                        </p>
                    )}

                    <form className="mt-6 space-y-5" onSubmit={submit} noValidate>
                        <div>
                            <label className="mb-1 block text-sm font-medium text-slate-700" htmlFor="email">
                                Email
                            </label>
                            <input
                                id="email"
                                type="email"
                                value={data.email}
                                onChange={(event) => setData('email', event.target.value)}
                                autoComplete="email"
                                autoFocus
                                required
                                aria-invalid={Boolean(errors.email)}
                                className="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-slate-900 outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200"
                            />
                            {errors.email && (
                                <p role="alert" className="mt-1 text-sm text-red-600">
                                    {errors.email}
                                </p>
                            )}
                        </div>

                        <button
                            type="submit"
                            disabled={processing}
                            className="w-full rounded-lg bg-indigo-600 px-4 py-2.5 font-medium text-white transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            {processing ? 'Sending...' : 'Email me a reset link'}
                        </button>
                    </form>

                    <p className="mt-6 text-center text-sm">
                        <Link href="/login" className="font-medium text-indigo-600 hover:text-indigo-800">
                            Back to sign in
                        </Link>
                    </p>
                </div>
            </main>
        </>
    );
}
