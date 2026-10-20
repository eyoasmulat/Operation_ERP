import { FormEvent } from 'react';
import { Head, useForm } from '@inertiajs/react';
import FlashMessage from '../../components/common/flash-message';
import PageHeader from '../../components/common/page-header';
import Button from '../../components/ui/button';
import FormField from '../../components/ui/form-field';
import Input from '../../components/ui/input';

type ProfileProps = {
    profile: {
        name: string;
        email: string;
    };
};

function ProfileForm({ profile }: ProfileProps) {
    const { data, setData, patch, processing, errors } = useForm({ name: profile.name });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        patch('/profile', { preserveScroll: true });
    }

    return (
        <form onSubmit={submit} className="space-y-4 rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <div>
                <h2 className="text-lg font-semibold text-slate-900">Profile</h2>
                <p className="mt-1 text-sm text-slate-500">Your email is your login. An administrator manages it.</p>
            </div>

            <FormField label="Name" htmlFor="name" error={errors.name} required>
                <Input id="name" value={data.name} onChange={(event) => setData('name', event.target.value)} hasError={Boolean(errors.name)} autoComplete="name" />
            </FormField>

            <FormField label="Email" htmlFor="email">
                <Input id="email" value={profile.email} disabled readOnly />
            </FormField>

            <Button type="submit" loading={processing}>
                Save
            </Button>
        </form>
    );
}

function PasswordForm() {
    const { data, setData, put, processing, errors, reset } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        put('/password', {
            preserveScroll: true,
            onSuccess: () => reset(),
            onError: () => reset('password', 'password_confirmation', 'current_password'),
        });
    }

    return (
        <form onSubmit={submit} className="space-y-4 rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <div>
                <h2 className="text-lg font-semibold text-slate-900">Change password</h2>
                <p className="mt-1 text-sm text-slate-500">Use at least 12 characters. Your other signed-in devices will be signed out.</p>
            </div>

            <FormField label="Current password" htmlFor="current_password" error={errors.current_password} required>
                <Input
                    id="current_password"
                    type="password"
                    value={data.current_password}
                    onChange={(event) => setData('current_password', event.target.value)}
                    hasError={Boolean(errors.current_password)}
                    autoComplete="current-password"
                />
            </FormField>

            <FormField label="New password" htmlFor="password" error={errors.password} required>
                <Input
                    id="password"
                    type="password"
                    value={data.password}
                    onChange={(event) => setData('password', event.target.value)}
                    hasError={Boolean(errors.password)}
                    autoComplete="new-password"
                />
            </FormField>

            <FormField label="Confirm new password" htmlFor="password_confirmation" required>
                <Input
                    id="password_confirmation"
                    type="password"
                    value={data.password_confirmation}
                    onChange={(event) => setData('password_confirmation', event.target.value)}
                    autoComplete="new-password"
                />
            </FormField>

            <Button type="submit" loading={processing}>
                Update password
            </Button>
        </form>
    );
}

export default function EditProfile({ profile }: ProfileProps) {
    return (
        <>
            <Head title="My profile" />
            <PageHeader title="My profile" description="Your name and sign-in password." />
            <FlashMessage />
            <div className="grid max-w-2xl gap-6">
                <ProfileForm profile={profile} />
                <PasswordForm />
            </div>
        </>
    );
}
