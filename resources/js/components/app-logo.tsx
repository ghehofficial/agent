import AppLogoIcon from '@/components/app-logo-icon';
import { cn } from '@/lib/utils';

// Ghelys mark + lowercase wordmark, "agent" in brand teal
export default function AppLogo({
    tone = 'auto',
    className,
}: {
    tone?: 'auto' | 'dark';
    className?: string;
}) {
    return (
        <span className={cn('flex min-w-0 items-center gap-2', className)}>
            <AppLogoIcon tone={tone} className="h-7 w-9 shrink-0" />
            <span className="truncate text-lg font-semibold tracking-tight lowercase">
                ghelys{' '}
                <span
                    className={
                        tone === 'dark'
                            ? 'text-brand-teal'
                            : 'text-brand-teal-deep dark:text-brand-teal'
                    }
                >
                    agent
                </span>
            </span>
        </span>
    );
}
