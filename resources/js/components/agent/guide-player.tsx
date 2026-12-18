import { ChevronLeft, ChevronRight, RotateCcw } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { NativeSelect } from '@/components/portal/page';
import { Button } from '@/components/ui/button';

export type GuideStep = { title: string; body: ReactNode };

// One step at a time: Next, Back, Start over, Jump to step
export function GuidePlayer({ steps }: { steps: GuideStep[] }) {
    const [i, setI] = useState(0);
    const step = steps[i];

    return (
        <div className="space-y-3 rounded-xl border bg-muted/40 p-4">
            <div className="flex items-center justify-between gap-2">
                <span className="text-xs font-medium text-muted-foreground tabular-nums">
                    Step {i + 1} of {steps.length}
                </span>
                <NativeSelect
                    aria-label="Jump to step"
                    className="h-8 w-auto max-w-[60%] text-xs"
                    value={i}
                    onChange={(e) => setI(Number(e.target.value))}
                >
                    {steps.map((s, n) => (
                        <option key={n} value={n}>
                            {n + 1}. {s.title}
                        </option>
                    ))}
                </NativeSelect>
            </div>
            <div className="min-h-24 space-y-1">
                <p className="text-sm font-medium">{step.title}</p>
                <div className="text-sm text-pretty text-muted-foreground">
                    {step.body}
                </div>
            </div>
            <div className="flex items-center justify-between gap-2">
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={() => setI(0)}
                    disabled={i === 0}
                >
                    <RotateCcw className="size-3.5" /> Start over
                </Button>
                <div className="flex gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => setI(i - 1)}
                        disabled={i === 0}
                        aria-label="Back"
                    >
                        <ChevronLeft className="size-4" />
                    </Button>
                    <Button
                        size="sm"
                        onClick={() => setI(i + 1)}
                        disabled={i === steps.length - 1}
                    >
                        Next <ChevronRight className="size-4" />
                    </Button>
                </div>
            </div>
        </div>
    );
}
