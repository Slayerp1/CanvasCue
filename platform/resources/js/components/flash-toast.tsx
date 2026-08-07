import { usePage } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useEffect, useState } from 'react';

export function FlashToast() {
    const { props } = usePage();
    const flash = props.flash as { success?: string | null; error?: string | null; info?: string | null } | undefined;

    const [visible, setVisible] = useState(false);
    const [message, setMessage] = useState('');
    const [type, setType] = useState<'success' | 'error' | 'info'>('success');

    useEffect(() => {
        if (flash?.success) {
            setMessage(flash.success);
            setType('success');
            setVisible(true);
            const timer = setTimeout(() => setVisible(false), 5000);
            return () => clearTimeout(timer);
        } else if (flash?.error) {
            setMessage(flash.error);
            setType('error');
            setVisible(true);
            const timer = setTimeout(() => setVisible(false), 5000);
            return () => clearTimeout(timer);
        } else if (flash?.info) {
            setMessage(flash.info);
            setType('info');
            setVisible(true);
            const timer = setTimeout(() => setVisible(false), 5000);
            return () => clearTimeout(timer);
        }
    }, [flash]);

    if (!visible || !message) return null;

    return (
        <div
            className={`animate-in fade-in slide-in-from-top-5 fixed top-6 right-6 z-[100] flex max-w-sm min-w-[280px] items-center justify-between gap-3 rounded-md px-4 py-3 text-[13px] font-medium shadow-lg transition-all duration-300 ${
                type === 'success'
                    ? 'bg-emerald-600 text-white'
                    : type === 'info'
                      ? 'bg-zinc-900 text-white'
                      : 'bg-destructive text-destructive-foreground'
            }`}
        >
            <span className="leading-snug">{message}</span>
            <button
                type="button"
                onClick={() => setVisible(false)}
                className="ml-4 cursor-pointer opacity-85 transition-opacity hover:opacity-100"
                aria-label="Close alert"
            >
                <X className="size-3.5" />
            </button>
        </div>
    );
}
