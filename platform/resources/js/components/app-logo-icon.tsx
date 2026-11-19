import { SVGAttributes } from 'react';

/** CanvasCue mark: two layered canvases with a review pin. Original design. */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="CanvasCue">
            <rect x="4" y="14" width="38" height="38" rx="11" fill="#FFC21A" />
            <rect x="22" y="4" width="38" height="38" rx="11" fill="#2F6BFF" />
            <path d="M33 14H31a9 9 0 0 0-9 9v19h11a9 9 0 0 0 9-9V14Z" fill="#14C7E8" />
            <circle cx="41" cy="23" r="5.5" fill="#fff" />
        </svg>
    );
}
