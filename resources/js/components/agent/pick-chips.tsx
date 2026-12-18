import { cn } from '@/lib/utils';
import type { Pick } from '@/types';

// Toggle chips for the systems a task may use
export function PickChips({
    picks,
    value,
    onChange,
}: {
    picks: Pick[];
    value: string[];
    onChange: (next: string[]) => void;
}) {
    return (
        <div className="flex flex-wrap gap-2">
            {picks.map((p) => {
                const on = value.includes(p.value);

                return (
                    <button
                        key={p.value}
                        type="button"
                        aria-pressed={on}
                        onClick={() =>
                            onChange(
                                on
                                    ? value.filter((v) => v !== p.value)
                                    : [...value, p.value],
                            )
                        }
                        className={cn(
                            'rounded-full border px-3 py-1.5 text-xs transition-colors',
                            on
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'hover:bg-accent',
                        )}
                    >
                        {p.label}
                    </button>
                );
            })}
        </div>
    );
}
