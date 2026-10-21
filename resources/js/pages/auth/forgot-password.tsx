import { FormEvent } from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import AuthLayout from '@/layouts/auth-layout';
import { Button } from '@/components/shadcn/button';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';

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
        <AuthLayout
            pageTitle="Forgot your password?"
            title="Forgot your password?"
            description="Enter your email and, if there is an account for it, we will send you a link to choose a new password."
            footer={
                <Link href="/login" className="font-semibold text-primary hover:underline">
                    Back to sign in
                </Link>
            }
        >
            {flash?.status && (
                <p role="status" className="mb-5 rounded-lg bg-secondary px-3.5 py-2.5 text-sm text-secondary-foreground">
                    {flash.status}
                </p>
            )}

            <form className="space-y-5" onSubmit={submit} noValidate>
                <div>
                    <Label htmlFor="email">Work email</Label>
                    <Input
                        id="email"
                        type="email"
                        value={data.email}
                        onChange={(event) => setData('email', event.target.value)}
                        autoComplete="email"
                        autoFocus
                        required
                        placeholder="you@company.com"
                        aria-invalid={Boolean(errors.email)}
                    />
                    {errors.email && (
                        <p role="alert" className="mt-1.5 text-sm text-destructive">
                            {errors.email}
                        </p>
                    )}
                </div>

                <Button type="submit" size="lg" disabled={processing} className="h-11.5 w-full">
                    {processing ? 'Sending...' : 'Email me a reset link'}
                </Button>
            </form>
        </AuthLayout>
    );
}
