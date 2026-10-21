import { FormEvent, useState } from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import { Eye, EyeOff } from 'lucide-react';
import AuthLayout from '@/layouts/auth-layout';
import { Button } from '@/components/shadcn/button';
import { Checkbox } from '@/components/shadcn/checkbox';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';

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
    const [showPassword, setShowPassword] = useState(false);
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

    return (
        <AuthLayout
            pageTitle="Sign in"
            title="Welcome back"
            description="Sign in to continue to your workspace."
            footer="Need access? Contact your administrator."
        >
            {flash?.status && (
                <p role="status" className="mb-5 rounded-lg bg-brand-amber-soft px-3.5 py-2.5 text-sm text-brand-amber-ink">
                    {flash.status}
                </p>
            )}

            <form className="space-y-5" onSubmit={submit} noValidate>
                <div>
                    <Label htmlFor="email">Work email</Label>
                    <Input
                        id="email"
                        name="email"
                        type="email"
                        value={data.email}
                        onChange={(event) => setData('email', event.target.value)}
                        autoComplete="email"
                        autoFocus
                        required
                        placeholder="you@company.com"
                        aria-invalid={Boolean(errors.email)}
                        aria-describedby={errors.email ? 'email-error' : undefined}
                    />
                    {errors.email && (
                        <p id="email-error" role="alert" className="mt-1.5 text-sm text-destructive">
                            {errors.email}
                        </p>
                    )}
                </div>

                <div>
                    <Label htmlFor="password">Password</Label>
                    <div className="relative">
                        <Input
                            id="password"
                            name="password"
                            type={showPassword ? 'text' : 'password'}
                            value={data.password}
                            onChange={(event) => setData('password', event.target.value)}
                            autoComplete="current-password"
                            required
                            placeholder="Enter your password"
                            className="pr-11"
                            aria-invalid={Boolean(errors.password)}
                            aria-describedby={errors.password ? 'password-error' : undefined}
                        />
                        <button
                            type="button"
                            onClick={() => setShowPassword((value) => !value)}
                            aria-label={showPassword ? 'Hide password' : 'Show password'}
                            className="absolute top-1/2 right-2 grid size-8 -translate-y-1/2 place-items-center rounded-md text-muted-foreground hover:text-primary focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none"
                        >
                            {showPassword ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                        </button>
                    </div>
                    {errors.password && (
                        <p id="password-error" role="alert" className="mt-1.5 text-sm text-destructive">
                            {errors.password}
                        </p>
                    )}
                </div>

                <div className="flex items-center justify-between gap-3">
                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="remember"
                            name="remember"
                            checked={data.remember}
                            onCheckedChange={(checked) => setData('remember', checked === true)}
                        />
                        <label htmlFor="remember" className="text-sm select-none">
                            Remember me
                        </label>
                    </div>
                    <Link href="/forgot-password" className="text-sm font-semibold text-primary hover:underline">
                        Forgot password?
                    </Link>
                </div>

                <Button type="submit" size="lg" disabled={processing} className="h-11.5 w-full">
                    {processing ? 'Signing in...' : 'Sign in'}
                </Button>
            </form>
        </AuthLayout>
    );
}
