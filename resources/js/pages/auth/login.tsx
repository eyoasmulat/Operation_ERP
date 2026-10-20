import { FormEvent } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import Logo from '../../components/brand/logo';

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
            onError: () => reset('password'),
        });
    }

    const emailInvalid = Boolean(errors.email);
    const inputClass =
        'w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-slate-900 outline-none placeholder:text-slate-400 focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20';

    return (
        <>
            <Head title="Sign in" />
            <main className="grid min-h-screen lg:grid-cols-2">
                <section className="relative hidden flex-col justify-between bg-gradient-to-b from-[#0a1929] to-[#0057C6] px-12 py-10 text-white lg:flex xl:px-16">
                    <Logo />

                    <div className="max-w-md">
                        <h1 className="text-4xl leading-tight font-semibold tracking-tight xl:text-5xl">
                            Run your people and organization in one place.
                        </h1>
                        <p className="mt-5 text-base leading-relaxed text-slate-300">
                            Manage employees, organizational units, accounts, roles and permissions with clarity.
                        </p>
                    </div>

                    <p className="text-sm text-slate-500">© Operation ERP</p>
                </section>

                <section className="flex flex-col justify-center bg-white px-6 py-12 sm:px-10 lg:px-16">
                    <div className="mx-auto w-full max-w-md">
                        <div className="mb-8 lg:hidden">
                            <Logo markClassName="bg-brand-teal text-white" wordmarkClassName="text-brand-navy" />
                        </div>

                        <div className="mb-8">
                            <h2 className="text-3xl font-semibold tracking-tight text-slate-900">Welcome back</h2>
                            <p className="mt-2 text-sm text-slate-500">Sign in to continue to your workspace.</p>
                        </div>

                        {flash?.status && (
                            <p
                                role="status"
                                className="mb-5 rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-800 ring-1 ring-amber-200"
                            >
                                {flash.status}
                            </p>
                        )}

                        <form className="space-y-5" onSubmit={submit} noValidate>
                            <div>
                                <label className="mb-1.5 block text-sm font-medium text-slate-700" htmlFor="email">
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
                                    placeholder="you@company.com"
                                    aria-invalid={emailInvalid}
                                    aria-describedby={emailInvalid ? 'email-error' : undefined}
                                    className={inputClass}
                                />
                                {errors.email && (
                                    <p id="email-error" role="alert" className="mt-1.5 text-sm text-red-600">
                                        {errors.email}
                                    </p>
                                )}
                            </div>

                            <div>
                                <label className="mb-1.5 block text-sm font-medium text-slate-700" htmlFor="password">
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
                                    placeholder="Enter your password"
                                    aria-invalid={Boolean(errors.password)}
                                    aria-describedby={errors.password ? 'password-error' : undefined}
                                    className={inputClass}
                                />
                                {errors.password && (
                                    <p id="password-error" role="alert" className="mt-1.5 text-sm text-red-600">
                                        {errors.password}
                                    </p>
                                )}
                            </div>

                            <div className="flex items-center justify-between gap-3">
                                <label className="flex items-center gap-2 text-sm text-slate-600">
                                    <input
                                        type="checkbox"
                                        name="remember"
                                        checked={data.remember}
                                        onChange={(event) => setData('remember', event.target.checked)}
                                        className="size-4 rounded border-slate-300 text-brand-teal focus:ring-brand-teal"
                                    />
                                    Remember me
                                </label>
                                <Link href="/forgot-password" className="text-sm font-medium text-brand-teal hover:text-brand-teal-hover">
                                    Forgot password?
                                </Link>
                            </div>

                            <button
                                type="submit"
                                disabled={processing}
                                className="w-full rounded-xl bg-brand-teal px-4 py-3 text-sm font-semibold text-white transition hover:bg-brand-teal-hover disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                {processing ? 'Signing in...' : 'Sign in'}
                            </button>
                        </form>

                        <p className="mt-8 text-center text-sm text-slate-500">Need access? Contact your administrator.</p>
                    </div>
                </section>
            </main>
        </>
    );
}
