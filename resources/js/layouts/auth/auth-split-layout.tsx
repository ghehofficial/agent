import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

// Mobile first: form column; from lg a Ghelys brand panel joins on the left
export default function AuthSplitLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="grid min-h-svh bg-background lg:grid-cols-[1fr_1.05fr]">
            <aside className="dark relative hidden overflow-hidden bg-brand-ink p-10 text-white lg:flex lg:flex-col xl:p-14">
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute -top-40 -left-40 size-[32rem] rounded-full bg-brand-teal/10 blur-3xl"
                />
                <Link href={home()} className="relative w-fit">
                    <AppLogo tone="dark" />
                </Link>

                <div className="relative my-auto max-w-md py-10">
                    <h2 className="text-4xl leading-tight font-semibold tracking-tight text-balance">
                        An agent that works{' '}
                        <span className="text-brand-teal">
                            inside your systems.
                        </span>
                    </h2>
                    <p className="mt-4 text-white/70">
                        It asks before anything risky and logs every step.
                    </p>
                </div>

                <p className="relative text-sm text-white/50">
                    © {new Date().getFullYear()} Ghelys
                </p>
            </aside>

            <div className="flex min-h-svh flex-col px-5 py-5 sm:px-8 lg:px-12">
                <div className="flex items-center justify-between lg:justify-end">
                    <Link
                        href={home()}
                        className="lg:hidden"
                        aria-label="Ghelys Agent home"
                    >
                        <AppLogo />
                    </Link>
                    <Link
                        href={home()}
                        className="-mr-2 inline-flex h-11 items-center gap-1.5 rounded-md px-3 text-sm text-muted-foreground hover:bg-accent hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" />
                        Back
                    </Link>
                </div>

                <main className="flex flex-1 flex-col pt-10 pb-8 sm:justify-center sm:pt-0">
                    <div className="mx-auto w-full max-w-sm">
                        <div className="mb-8">
                            <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
                                {title}
                            </h1>
                            {description && (
                                <p className="mt-2 text-muted-foreground">
                                    {description}
                                </p>
                            )}
                        </div>
                        {children}
                    </div>
                </main>
            </div>
        </div>
    );
}
