import { SVGAttributes } from 'react';

export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="CanvasCue">
            <path d="M12 22C12 16.477 16.477 12 22 12H50" fill="none" stroke="#14213D" strokeWidth="7" strokeLinecap="round" />
            <path d="M12 22V48C12 53.523 16.477 58 22 58H36" fill="none" stroke="#14213D" strokeWidth="7" strokeLinecap="round" />
            <path d="M52 42V22C52 16.477 47.523 12 42 12" fill="none" stroke="#14213D" strokeWidth="7" strokeLinecap="round" />
            <path d="M52 42C52 50.837 44.837 58 36 58" fill="none" stroke="#14213D" strokeWidth="7" strokeLinecap="round" />
            <path d="M32 21C22.059 21 14 29.059 14 39C14 52.125 32 63 32 63C32 63 50 52.125 50 39C50 29.059 41.941 21 32 21Z" fill="#12B8C9" />
            <circle cx="32" cy="38" r="7" fill="white" />
            <circle cx="51" cy="12" r="6" fill="#FF5A45" />
        </svg>
    );
}
