import { usePage } from '@inertiajs/react';
import { useState, useEffect } from 'react';
import { X, CheckCircle, AlertCircle } from 'lucide-react';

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
        <div className={`fixed top-6 right-6 z-[100] flex items-center gap-3 rounded-lg px-4 py-3.5 shadow-lg transition-all duration-300 animate-in fade-in slide-in-from-top-5 text-white text-[13px] font-medium min-w-[280px] max-w-sm justify-between ${
            type === 'success' ? 'bg-[#10b981]' : 'bg-red-600'
        }`}>
            <div className="flex items-center gap-2.5">
                {type === 'success' ? (
                    <CheckCircle className="size-4 shrink-0" />
                ) : (
                    <AlertCircle className="size-4 shrink-0" />
                )}
                <span className="leading-snug">{message}</span>
            </div>
            <button 
                type="button" 
                onClick={() => setVisible(false)} 
                className="opacity-80 hover:opacity-100 transition-opacity ml-2 cursor-pointer"
                aria-label="Close alert"
            >
                <X className="size-4" />
            </button>
        </div>
    );
}
