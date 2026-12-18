import type { SVGAttributes } from 'react';

// Agent mark: a node with three links
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 32 32" xmlns="http://www.w3.org/2000/svg">
            <path d="M16 3a3 3 0 1 1 0 6 3 3 0 0 1 0-6Zm-10 17a3 3 0 1 1 0 6 3 3 0 0 1 0-6Zm20 0a3 3 0 1 1 0 6 3 3 0 0 1 0-6ZM16 12a4 4 0 1 1 0 8 4 4 0 0 1 0-8Zm-1 -3h2v3h-2zM8.2 21.3l4.6-3 1.1 1.7-4.6 3zm9.9-1.3 1.1-1.7 4.6 3-1.1 1.7z" />
        </svg>
    );
}
