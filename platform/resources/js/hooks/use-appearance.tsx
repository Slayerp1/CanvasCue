import { useEffect, useState } from 'react';

export type Appearance = 'light' | 'dark' | 'system';

// CanvasCue uses a light-only product theme: white surfaces and dark text. The appearance API is kept for
// compatibility, but the chosen appearance never applies a dark class.
const applyTheme = () => {
    document.documentElement.classList.remove('dark');
};

const mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');

const handleSystemThemeChange = () => {
    applyTheme();
};

export function initializeTheme() {
    localStorage.setItem('appearance', 'light');
    applyTheme();

    // Add the event listener for system theme changes...
    mediaQuery.addEventListener('change', handleSystemThemeChange);
}

export function useAppearance() {
    const [appearance, setAppearance] = useState<Appearance>('system');

    const updateAppearance = (mode: Appearance) => {
        setAppearance(mode);
        localStorage.setItem('appearance', mode);
        applyTheme();
    };

    useEffect(() => {
        updateAppearance('light');

        return () => mediaQuery.removeEventListener('change', handleSystemThemeChange);
    }, []);

    return { appearance, updateAppearance };
}
