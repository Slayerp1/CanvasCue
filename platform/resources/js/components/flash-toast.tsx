import { usePage } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useEffect, useState } from 'react';

export function FlashToast() {
    const { props } = usePage();
    const flash = props.flash as { success?: string | null; error?: string | null } | undefined;

    const [visible, setVisible] = useState(false);
    const [message, setMessage] = useState('');
    const [type, setType] = useState<'success' | 'error'>('success');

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
        }
    }, [flash]);

    if (!visible || !message) return null;

    return (
        <div
            className={`animate-in fade-in slide-in-from-bottom-5 fixed bottom-6 left-6 z-[100] flex max-w-sm min-w-[280px] items-center justify-between gap-3 rounded-md px-4 py-3 text-[13px] font-medium text-white shadow-lg transition-all duration-300 ${
                type === 'success' ? 'bg-[#03b875]' : 'bg-red-600'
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
