import { useId } from 'react';
import type { SVGAttributes } from 'react';

/**
 * The Ghelys mark: an outer arc (engineering) holding an inner arc (care),
 * joined by a ribbon that sweeps forward into the G.
 *
 * `tone` picks the colouring:
 * - `auto`  follows the theme — navy gradient in light mode, teal in dark
 *           (via the --logo-from / --logo-to tokens in app.css)
 * - `light` always navy, for light surfaces regardless of theme
 * - `dark`  always teal, for dark surfaces regardless of theme
 * - `mono`  a single colour taken from `currentColor`
 */
type LogoTone = 'auto' | 'light' | 'dark' | 'mono';

const OUTER_C =
    'M456.39 199 A193 193 0 1 0 238.49 446.07 L250.47 378.12 A124 124 0 1 1 382.12 199 Z';
const OUTER_CLIP =
    'M30 0 L700 0 L700 309 L496 309 C430 310 380 348 330 392 C270 445 175 440 125 384 L30 330 Z';
const INNER_C =
    'M258 252 A132 132 0 1 0 522 252 A132 132 0 1 0 258 252 Z M328 252 A62 62 0 1 1 452 252 A62 62 0 1 1 328 252 Z';
const RIBBON =
    'M125 384 C240 405 360 250 480 248 L588 248 L558 298 C562 380 510 470 410 471 C350 471 310 452 283 430 L337 392 C420 425 500 400 496 309 C430 310 380 348 330 392 C270 445 175 440 125 384 Z';

const STOPS: Record<LogoTone, [string, string]> = {
    auto: ['var(--logo-from)', 'var(--logo-to)'],
    light: ['#2A63B0', '#0A1F4D'],
    dark: ['#5FF5DD', '#14B8A6'],
    mono: ['currentColor', 'currentColor'],
};

export default function AppLogoIcon({
    tone = 'auto',
    ...props
}: SVGAttributes<SVGElement> & { tone?: LogoTone }) {
    // useId output contains characters that are not safe inside url(#…)
    const id = 'gx' + useId().replace(/[^a-zA-Z0-9_-]/g, '');
    const [from, to] = STOPS[tone];
    const paint = `url(#${id}-g)`;

    return (
        <svg
            viewBox="75 58 518 418"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
            {...props}
        >
            <defs>
                <linearGradient
                    id={`${id}-g`}
                    gradientUnits="userSpaceOnUse"
                    x1="120"
                    y1="80"
                    x2="560"
                    y2="470"
                >
                    <stop offset="0" style={{ stopColor: from }} />
                    <stop offset="1" style={{ stopColor: to }} />
                </linearGradient>
                <clipPath id={`${id}-o`}>
                    <path d={OUTER_CLIP} />
                </clipPath>
                <clipPath id={`${id}-i`}>
                    <circle cx="272" cy="256" r="113" />
                </clipPath>
                <mask
                    id={`${id}-m`}
                    maskUnits="userSpaceOnUse"
                    x="0"
                    y="0"
                    width="700"
                    height="600"
                >
                    <rect width="700" height="600" fill="#fff" />
                    <path
                        d={RIBBON}
                        fill="#000"
                        stroke="#000"
                        strokeWidth="10"
                        strokeLinejoin="round"
                    />
                </mask>
            </defs>
            <g mask={`url(#${id}-m)`}>
                <path d={OUTER_C} fill={paint} clipPath={`url(#${id}-o)`} />
                <path
                    d={INNER_C}
                    fill={paint}
                    fillRule="evenodd"
                    clipPath={`url(#${id}-i)`}
                />
            </g>
            <path d={RIBBON} fill={paint} />
        </svg>
    );
}
