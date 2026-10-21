import { FormEvent } from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import AuthLayout from '@/layouts/auth-layout';
import { Button } from '@/components/shadcn/button';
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
        <AuthLayout
            pageTitle="Verify your email"
            title="Verify your email"
            description="Before you continue, please confirm your email address by clicking the link we just sent you. If it did not arrive, we can send another."
            footer={
                <Link as="button" method="post" href="/logout" className="font-semibold text-primary hover:underline">
                    Log out
                </Link>
            }
        >
            {flash?.status && (
                <p role="status" className="mb-5 rounded-lg bg-secondary px-3.5 py-2.5 text-sm text-secondary-foreground">
                    {flash.status}
                </p>
            )}

            <form onSubmit={submit}>
                <Button type="submit" size="lg" disabled={processing} className="h-11.5 w-full">
                    {processing ? 'Sending...' : 'Resend verification email'}
                </Button>
            </form>
        </AuthLayout>
    );
}
