import { FormEvent } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { SharedProps } from '../../types';

export default function VerifyEmail() {
    const { flash } = usePage<SharedProps>().props;
    const { post, processing } = useForm({});

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (!processing) {
            post('/email/verification-notification');
        }
    }

    return (
        <>
            <Head title="Verify your email" />
            <main className="flex min-h-screen items-center justify-center px-6 py-12">
                <div className="w-full max-w-md rounded-xl bg-white p-8 shadow-sm ring-1 ring-slate-200">
                    <h1 className="text-2xl font-semibold text-slate-900">Verify your email</h1>
                    <p className="mt-2 text-sm text-slate-600">
                        Before you continue, please confirm your email address by clicking the link we just sent you. If it did not arrive, we can send
                        another.
                    </p>

                    {flash?.status && (
                        <p role="status" className="mt-5 rounded-lg bg-indigo-50 px-3 py-2 text-sm text-indigo-800 ring-1 ring-indigo-200">
                            {flash.status}
                        </p>
                    )}

                    <form className="mt-6 space-y-4" onSubmit={submit}>
                        <button
                            type="submit"
                            disabled={processing}
                            className="w-full rounded-lg bg-indigo-600 px-4 py-2.5 font-medium text-white transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            {processing ? 'Sending...' : 'Resend verification email'}
                        </button>
                    </form>

                    <p className="mt-6 text-center text-sm">
                        <Link as="button" method="post" href="/logout" className="font-medium text-indigo-600 hover:text-indigo-800">
                            Log out
                        </Link>
                    </p>
                </div>
            </main>
        </>
    );
}
