import { useEffect, useRef } from 'react';

type TurnstileApi = {
    render: (
        el: HTMLElement,
        options: Record<string, unknown>,
    ) => string | undefined;
    remove: (id: string) => void;
};

declare global {
    interface Window {
        turnstile?: TurnstileApi;
    }
}

const SRC =
    'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';

// Cloudflare Turnstile, loaded only when the free demo needs it
export function Turnstile({
    siteKey,
    onToken,
}: {
    siteKey: string;
    onToken: (token: string | null) => void;
}) {
    const box = useRef<HTMLDivElement>(null);

    useEffect(() => {
        let id: string | undefined;
        const mount = () => {
            if (box.current && window.turnstile && !id) {
                id = window.turnstile.render(box.current, {
                    sitekey: siteKey,
                    size: 'flexible',
                    callback: (t: string) => onToken(t),
                    'expired-callback': () => onToken(null),
                    'error-callback': () => onToken(null),
                });
            }
        };

        if (window.turnstile) {
            mount();
        } else {
            let script = document.querySelector<HTMLScriptElement>(
                `script[src="${SRC}"]`,
            );

            if (!script) {
                script = document.createElement('script');
                script.src = SRC;
                script.async = true;
                document.head.appendChild(script);
            }

            script.addEventListener('load', mount);
        }

        return () => {
            if (id && window.turnstile) {
                window.turnstile.remove(id);
            }
        };
    }, [siteKey, onToken]);

    return <div ref={box} className="min-h-[65px] w-full" />;
}
