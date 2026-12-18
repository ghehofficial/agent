import { Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    History,
    Menu,
    MessageCircle,
    Play,
    Plug,
    ScrollText,
    Shield,
    Webhook,
    Code2,
} from 'lucide-react';
import { useEffect } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sheet,
    SheetContent,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { UserMenuContent } from '@/components/user-menu-content';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

type NavLink = { title: string; href: string; icon: typeof Play; auth?: true };

const NAV: NavLink[] = [
    { title: 'Run', href: '/', icon: Play },
    { title: 'Runs', href: '/runs', icon: History, auth: true },
    { title: 'Leads', href: '/leads', icon: MessageCircle, auth: true },
    { title: 'Connect', href: '/connectors', icon: Plug, auth: true },
    { title: 'Audit', href: '/audit', icon: ScrollText, auth: true },
    { title: 'Embed', href: '/embeds', icon: Code2, auth: true },
    { title: 'Triggers', href: '/triggers', icon: Webhook, auth: true },
    { title: 'Docs', href: '/docs', icon: BookOpen },
];

function isActive(current: string, href: string): boolean {
    const path = current.split('?')[0];

    if (href === '/') {
        return path === '/' || path.startsWith('/runs/');
    }

    if (href === '/connectors') {
        return path.startsWith('/connectors') || path.startsWith('/connect');
    }

    return path === href || path.startsWith(`${href}/`);
}

function useFlash() {
    const { flash } = usePage().props as {
        flash?: { success?: string | null; error?: string | null };
    };

    useEffect(() => {
        if (flash?.success) {
            toast.success(flash.success);
        }

        if (flash?.error) {
            toast.error(flash.error);
        }
    }, [flash?.success, flash?.error]);
}

export default function AppLayout({
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: ReactNode;
}) {
    const page = usePage();
    const { auth, name } = page.props;
    const user = auth?.user ?? null;
    const isAdmin = Boolean(user?.is_admin);
    const initials = useInitials();
    useFlash();

    const links = NAV.filter((l) => !l.auth || user);

    return (
        <div className="flex min-h-svh flex-col bg-background">
            <header className="sticky top-0 z-40 border-b bg-background/95 backdrop-blur">
                <div className="mx-auto flex h-14 max-w-screen-2xl items-center gap-2 px-3 md:px-6">
                    <Sheet>
                        <SheetTrigger asChild>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="lg:hidden"
                                aria-label="Menu"
                            >
                                <Menu className="size-5" />
                            </Button>
                        </SheetTrigger>
                        <SheetContent side="left" className="w-64 p-4">
                            <SheetTitle className="text-sm">{name}</SheetTitle>
                            <nav className="flex flex-col gap-1">
                                {links.map((l) => (
                                    <Link
                                        key={l.href}
                                        href={l.href}
                                        className={cn(
                                            'flex items-center gap-3 rounded-md px-3 py-2.5 text-sm font-medium hover:bg-accent',
                                            isActive(page.url, l.href) &&
                                                'bg-accent',
                                        )}
                                    >
                                        <l.icon className="size-4" />
                                        {l.title}
                                    </Link>
                                ))}
                                {isAdmin && (
                                    <Link
                                        href="/admin"
                                        className="flex items-center gap-3 rounded-md px-3 py-2.5 text-sm font-medium hover:bg-accent"
                                    >
                                        <Shield className="size-4" />
                                        Admin
                                    </Link>
                                )}
                            </nav>
                        </SheetContent>
                    </Sheet>

                    <Link href="/" className="flex min-w-0 items-center gap-2">
                        <span className="flex size-8 shrink-0 items-center justify-center rounded-md bg-primary text-primary-foreground">
                            <AppLogoIcon className="size-5 fill-current" />
                        </span>
                        <span className="truncate text-sm font-semibold">
                            {name}
                        </span>
                    </Link>

                    <nav className="ml-4 hidden items-center gap-1 lg:flex">
                        {links.map((l) => (
                            <Link
                                key={l.href}
                                href={l.href}
                                className={cn(
                                    'rounded-md px-3 py-1.5 text-sm text-muted-foreground transition-colors hover:bg-accent hover:text-foreground',
                                    isActive(page.url, l.href) &&
                                        'bg-accent font-medium text-foreground',
                                )}
                            >
                                {l.title}
                            </Link>
                        ))}
                        {isAdmin && (
                            <Link
                                href="/admin"
                                className={cn(
                                    'rounded-md px-3 py-1.5 text-sm text-muted-foreground hover:bg-accent hover:text-foreground',
                                    isActive(page.url, '/admin') &&
                                        'bg-accent font-medium text-foreground',
                                )}
                            >
                                Admin
                            </Link>
                        )}
                    </nav>

                    <div className="ml-auto flex items-center gap-2">
                        {user ? (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        className="size-9 rounded-full p-0"
                                        aria-label="Account"
                                    >
                                        <span className="flex size-8 items-center justify-center rounded-full bg-muted text-xs font-medium">
                                            {initials(user.name)}
                                        </span>
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    className="w-56"
                                    align="end"
                                >
                                    <UserMenuContent user={user} />
                                </DropdownMenuContent>
                            </DropdownMenu>
                        ) : (
                            <Button asChild variant="ghost" size="sm">
                                <Link href="/login">Log in</Link>
                            </Button>
                        )}
                    </div>
                </div>
            </header>
            <main className="flex min-w-0 flex-1 flex-col">{children}</main>
        </div>
    );
}
