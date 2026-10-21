import { type ReactNode } from 'react';
import { Head } from '@inertiajs/react';
import Logo from '@/components/brand/logo';

type AuthLayoutProps = {
    /** Browser tab title. */
    pageTitle: string;
    title: string;
    description?: ReactNode;
    children: ReactNode;
    footer?: ReactNode;
};


export default function AuthLayout({ pageTitle, title, description, children, footer }: AuthLayoutProps) {
    return (
        <>
            <Head title={pageTitle} />
            <main className="grid min-h-screen bg-background lg:grid-cols-[5fr_7fr]">
                <section className="hidden flex-col justify-between bg-primary px-14 py-12 text-white lg:flex">
                    <Logo markClassName="bg-white" wordmarkClassName="text-white" />

                    <div className="max-w-md">
                        <div className="mb-6 h-1 w-12 rounded-full bg-brand-amber" />
                        <h1 className="text-[44px] leading-[1.1] font-bold tracking-tight">Your people and organization, in one place.</h1>
                        <p className="mt-5 max-w-sm text-[17px] leading-relaxed text-white/80">
                            Employees, units, accounts and access, managed with clarity.
                        </p>
                    </div>

                    <p className="text-sm text-white/75">Powered by AIT Technology</p>
                </section>

                <section className="flex flex-col items-center justify-center px-5 py-10 sm:px-10">
                    <div className="mb-8 lg:hidden">
                        <Logo />
                    </div>

                    <div className="w-full max-w-110 rounded-2xl border border-border bg-card p-8 shadow-[0_12px_40px_rgb(10_31_68/0.06)] sm:p-10">
                        <h2 className="text-[28px] font-bold tracking-tight">{title}</h2>
                        {description && <p className="mt-2 mb-7 text-sm leading-relaxed text-muted-foreground">{description}</p>}
                        {!description && <div className="mb-7" />}
                        {children}
                    </div>

                    {footer && <div className="mt-6 text-center text-sm text-muted-foreground">{footer}</div>}
                </section>
            </main>
        </>
    );
}
