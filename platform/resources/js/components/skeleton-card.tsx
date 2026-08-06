import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';

type SkeletonCardProps = {
    className?: string;
};

/**
 * Canvas card skeleton — matches the visual dimensions of CanvasCard.
 * Use while canvas list data is loading.
 */
export function SkeletonCard({ className }: SkeletonCardProps) {
    return (
        <div className={cn('flex flex-col overflow-hidden rounded-xl border border-[#ece8e4] bg-white', className)}>
            {/* Thumbnail placeholder */}
            <Skeleton className="aspect-video w-full rounded-none" />

            {/* Card body */}
            <div className="space-y-2 p-3">
                <Skeleton className="h-3.5 w-3/4 rounded" />
                <Skeleton className="h-3 w-1/2 rounded" />
            </div>

            {/* Footer row */}
            <div className="flex items-center justify-between border-t border-[#ece8e4] px-3 py-2">
                <Skeleton className="h-3 w-16 rounded" />
                <Skeleton className="h-3 w-8 rounded" />
            </div>
        </div>
    );
}

/**
 * Renders a grid of N skeleton canvas cards.
 */
export function SkeletonCardGrid({ count = 6 }: { count?: number }) {
    return (
        <div className="grid gap-x-4 gap-y-6" style={{ gridTemplateColumns: 'repeat(auto-fill, minmax(260px, 1fr))' }}>
            {Array.from({ length: count }).map((_, i) => (
                <SkeletonCard key={i} />
            ))}
        </div>
    );
}
