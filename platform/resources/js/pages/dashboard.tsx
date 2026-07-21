import { CanvasCard } from '@/components/canvas-card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
];

export default function Dashboard() {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="min-h-full flex-1 bg-white px-8 py-10 text-[#292929]">
                <div className="mx-auto max-w-6xl">
                    <div className="mb-10 flex items-center gap-3 text-3xl font-medium text-[#77716d]">
                        <ChevronDown size={24} />
                        CANVASES (1)
                    </div>
                    <div className="grid-auto-rows grid grid-cols-[repeat(auto-fill,minmax(310px,1fr))] gap-x-5">
                        <CanvasCard />
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
