import AppLogoIcon from '@/components/app-logo-icon';
import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';

interface AuthLayoutProps {
    children: React.ReactNode;
    name?: string;
    title?: string;
    description?: string;
}

/** Shared frame for log in, sign up, password reset and email verification: brand bar, card, footer. */
export default function AuthSimpleLayout({ children, title, description }: AuthLayoutProps) {
    return (
        <div className="flex min-h-svh flex-col bg-[#fafaf9] text-[#111]">
            <header className="flex items-center justify-between px-6 py-5 md:px-10">
                <Link href={route('home')} className="flex items-center gap-2 text-[17px] font-semibold tracking-tight text-[#111]">
                    <AppLogoIcon className="size-7 shrink-0" />
                    CanvasCue
                </Link>
                <Link
                    href={route('home')}
                    className="inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-[13px] font-medium text-[#6b6661] transition-colors hover:text-[#111] focus-visible:ring-2 focus-visible:ring-[#0F766E] focus-visible:outline-none"
                >
                    <ArrowLeft className="size-3.5" aria-hidden="true" />
                    Back to home
                </Link>
            </header>

            <main className="flex flex-1 items-start justify-center px-4 pt-6 pb-16 sm:items-center sm:pt-0">
                <div className="w-full max-w-[400px] rounded-2xl border border-[#ecebea] bg-white p-6 shadow-[0_1px_2px_rgba(0,0,0,0.04),0_8px_24px_rgba(0,0,0,0.04)] sm:p-8">
                    <div className="mb-6 space-y-1.5">
                        <h1 className="text-[22px] leading-7 font-semibold tracking-tight">{title}</h1>
                        {description && <p className="text-[14px] leading-5 text-[#6b6661]">{description}</p>}
                    </div>
                    {children}
                </div>
            </main>

            <footer className="px-6 pb-6 text-center text-[12px] text-[#6b6661]">© {new Date().getFullYear()} CanvasCue</footer>
        </div>
    );
}
