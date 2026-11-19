import { cn } from '@/lib/utils';
import { LucideIcon } from 'lucide-react';

type EmptyStateProps = {
    icon: LucideIcon;
    title: string;
    description?: string;
    action?: {
        label: string;
        onClick: () => void;
        icon?: LucideIcon;
    };
    className?: string;
};

/**
 * Standardised empty state component.
 * Usage: <EmptyState icon={Globe} title="No canvases yet" description="..." action={{ label: "New canvas", onClick: ... }} />
 */
export function EmptyState({ icon: Icon, title, description, action, className }: EmptyStateProps) {
    const ActionIcon = action?.icon;

    return (
        <div
            className={cn(
                'mt-6 flex flex-col items-center justify-center rounded-2xl border border-dashed border-[#dedbd8] bg-[#fbfaf9] py-20 text-center',
                className,
            )}
        >
            <div className="mx-auto grid size-14 place-items-center rounded-2xl border-2 border-dashed border-[#c4c0bb] bg-white text-[#8c8782] shadow-sm">
                <Icon className="size-6" strokeWidth={1.5} />
            </div>
            <h2 className="mt-5 text-[18px] font-medium text-[#111]">{title}</h2>
            {description && <p className="mt-2.5 max-w-sm text-sm leading-relaxed text-[#6f6964]">{description}</p>}
            {action && (
                <button
                    type="button"
                    onClick={action.onClick}
                    className="mt-8 inline-flex items-center gap-2 rounded-lg bg-[#0F766E] px-5 py-2.5 text-[14px] font-medium text-white shadow-sm transition-colors hover:bg-[#164ff0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0F766E] focus-visible:ring-offset-2"
                >
                    {ActionIcon && <ActionIcon className="size-4" strokeWidth={2.5} />}
                    {action.label}
                </button>
            )}
        </div>
    );
}
