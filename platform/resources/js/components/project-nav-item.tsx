import { type MockProject } from '@/data/mock-canvases';
import { Link } from '@inertiajs/react';
import { Folder } from 'lucide-react';

interface ProjectNavItemProps {
    project: MockProject;
    isActive?: boolean;
}

export function ProjectNavItem({ project, isActive }: ProjectNavItemProps) {
    const activeClass = isActive ? 'bg-[#ece8e4] text-[#111]' : 'text-[#4b4642] hover:bg-[#f7f6f5] hover:text-[#111]';

    return (
        <Link
            href="#"
            className={`group flex items-center justify-between rounded-lg px-2.5 py-1.5 transition-colors ${activeClass}`}
            title={project.name}
        >
            <div className="flex items-center gap-2.5 overflow-hidden">
                <Folder
                    className="size-4 shrink-0 transition-colors"
                    fill={project.color || 'currentColor'}
                    stroke={project.color || 'currentColor'}
                    strokeWidth={1.5}
                />
                <span className="truncate text-[14px] leading-5 font-medium">{project.name}</span>
            </div>

            <span className="shrink-0 text-[12px] text-[#8c8782] opacity-0 transition-opacity group-focus-within:opacity-100 group-hover:opacity-100">
                {project.canvases.length}
            </span>
        </Link>
    );
}
