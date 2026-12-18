import { KeyRound } from 'lucide-react';
import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { getKey, keyPattern, setKey } from '@/lib/agent';

// Live state of the browser-held key
export function useOwnKey(): string | null {
    const [key, setState] = useState<string | null>(null);

    useEffect(() => {
        const read = () => setState(getKey());
        read();
        window.addEventListener('agent-key', read);
        window.addEventListener('storage', read);

        return () => {
            window.removeEventListener('agent-key', read);
            window.removeEventListener('storage', read);
        };
    }, []);

    return key;
}

export function KeyDialog({
    open,
    onOpenChange,
    reason,
    onSaved,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    reason?: string | null;
    onSaved?: () => void;
}) {
    const [value, setValue] = useState('');
    const [error, setError] = useState<string | null>(null);
    const current = useOwnKey();

    function save() {
        const key = value.trim();

        if (!keyPattern.test(key)) {
            setError(
                'That does not look like a Claude API key. It starts with sk-ant-.',
            );

            return;
        }

        setKey(key);
        setValue('');
        setError(null);
        onOpenChange(false);
        onSaved?.();
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <KeyRound className="size-4" /> Your Claude API key
                    </DialogTitle>
                    <DialogDescription>
                        {reason ??
                            'Runs use your own key and are billed to your Anthropic account.'}
                    </DialogDescription>
                </DialogHeader>
                <div className="grid gap-2">
                    <Label htmlFor="claude-key">API key</Label>
                    <Input
                        id="claude-key"
                        type="password"
                        autoComplete="off"
                        spellCheck={false}
                        placeholder={
                            current
                                ? '•••• saved in this browser'
                                : 'sk-ant-...'
                        }
                        value={value}
                        onChange={(e) => setValue(e.target.value)}
                        onKeyDown={(e) => e.key === 'Enter' && save()}
                    />
                    <InputError message={error ?? undefined} />
                    <p className="text-xs text-muted-foreground">
                        Kept only in this browser and sent with each step. The
                        server uses it for the call and never stores it. Get one
                        at console.anthropic.com.
                    </p>
                </div>
                <DialogFooter className="gap-2">
                    {current && (
                        <Button
                            variant="ghost"
                            onClick={() => {
                                setKey(null);
                                onOpenChange(false);
                            }}
                        >
                            Forget key
                        </Button>
                    )}
                    <Button onClick={save} disabled={value.trim() === ''}>
                        Use this key
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
