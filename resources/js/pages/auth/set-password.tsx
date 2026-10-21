import { FormEvent } from 'react';
import { useForm } from '@inertiajs/react';
import AuthLayout from '@/layouts/auth-layout';
import { Button } from '@/components/shadcn/button';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';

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
        <AuthLayout
            pageTitle="Set your password"
            title="Set your password"
            description={
                <>
                    Choose a password for <span className="font-semibold text-foreground">{email || 'your account'}</span>. Use at least 12
                    characters.
                </>
            }
        >
            {errors.email && (
                <p role="alert" className="mb-5 rounded-lg bg-brand-amber-soft px-3.5 py-2.5 text-sm text-brand-amber-ink">
                    {errors.email}
                </p>
            )}

            <form className="space-y-5" onSubmit={submit} noValidate>
                <div>
                    <Label htmlFor="password">New password</Label>
                    <Input
                        id="password"
                        type="password"
                        value={data.password}
                        onChange={(event) => setData('password', event.target.value)}
                        autoComplete="new-password"
                        autoFocus
                        required
                        aria-invalid={Boolean(errors.password)}
                    />
                    {errors.password && (
                        <p role="alert" className="mt-1.5 text-sm text-destructive">
                            {errors.password}
                        </p>
                    )}
                </div>

                <div>
                    <Label htmlFor="password_confirmation">Confirm password</Label>
                    <Input
                        id="password_confirmation"
                        type="password"
                        value={data.password_confirmation}
                        onChange={(event) => setData('password_confirmation', event.target.value)}
                        autoComplete="new-password"
                        required
                    />
                </div>

                <Button type="submit" size="lg" disabled={processing} className="h-11.5 w-full">
                    {processing ? 'Saving...' : 'Save password'}
                </Button>
            </form>
        </AuthLayout>
    );
}
