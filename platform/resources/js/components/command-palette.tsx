import { CommandDialog, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { router, usePage } from '@inertiajs/react';
import { FileImage, Folder, MessageSquare, UserRound } from 'lucide-react';
import { useEffect, useState } from 'react';

type SearchResult = {
    type: 'project' | 'canvas' | 'thread' | 'member';
    id: string;
    name?: string;
    title?: string;
    canvas_title?: string;
    created_by?: string | null;
    url: string;
};

type SearchResponse = {
    projects: SearchResult[];
    canvases: SearchResult[];
    comment_threads: SearchResult[];
    members: SearchResult[];
};

const EMPTY_RESULTS: SearchResponse = { projects: [], canvases: [], comment_threads: [], members: [] };

export function CommandPalette({ open, setOpen }: { open: boolean; setOpen: (open: boolean) => void }) {
    const { currentWorkspace } = usePage<any>().props;
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<SearchResponse>(EMPTY_RESULTS);
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        const down = (e: KeyboardEvent) => {
            if (e.key === 'k' && (e.metaKey || e.ctrlKey)) {
                e.preventDefault();
                setOpen(true);
            }
        };

        document.addEventListener('keydown', down);
        return () => document.removeEventListener('keydown', down);
    }, [setOpen]);

    useEffect(() => {
        if (!query || query.length < 2 || !currentWorkspace) {
            setResults(EMPTY_RESULTS);
            return;
        }

        const fetchResults = async () => {
            setLoading(true);
            try {
                const res = await fetch(route('workspaces.search', { workspace: currentWorkspace.id, q: query }));
                if (res.ok) {
                    const data: Partial<SearchResponse> = await res.json();
                    setResults({
                        projects: data.projects ?? [],
                        canvases: data.canvases ?? [],
                        comment_threads: data.comment_threads ?? [],
                        members: data.members ?? [],
                    });
                }
            } catch (e) {
                console.error(e);
            } finally {
                setLoading(false);
            }
        };

        const debounce = setTimeout(fetchResults, 300);
        return () => clearTimeout(debounce);
    }, [query, currentWorkspace]);

    const navigate = (url: string) => {
        setOpen(false);
        router.visit(url);
    };

    return (
        <CommandDialog open={open} onOpenChange={setOpen} shouldFilter={false}>
            <CommandInput placeholder="Search canvases, projects, comments, and people..." value={query} onValueChange={setQuery} />
            <CommandList>
                <CommandEmpty>{loading ? 'Searching...' : 'No results found.'}</CommandEmpty>
                {results.canvases.length > 0 && (
                    <CommandGroup heading="Canvases">
                        {results.canvases.map((c) => (
                            <CommandItem key={c.id} onSelect={() => navigate(c.url)}>
                                <FileImage className="mr-2 h-4 w-4" />
                                <span>{c.title}</span>
                                {c.created_by && <span className="ml-2 text-xs text-gray-400">by {c.created_by}</span>}
                            </CommandItem>
                        ))}
                    </CommandGroup>
                )}
                {results.projects.length > 0 && (
                    <CommandGroup heading="Projects">
                        {results.projects.map((p) => (
                            <CommandItem key={p.id} onSelect={() => navigate(p.url)}>
                                <Folder className="mr-2 h-4 w-4" />
                                <span>{p.name}</span>
                            </CommandItem>
                        ))}
                    </CommandGroup>
                )}
                {results.comment_threads.length > 0 && (
                    <CommandGroup heading="Comments">
                        {results.comment_threads.map((t) => (
                            <CommandItem key={t.id} onSelect={() => navigate(t.url)}>
                                <MessageSquare className="mr-2 h-4 w-4" />
                                <span>{t.title}</span>
                                <span className="ml-2 text-xs text-gray-400">in {t.canvas_title}</span>
                            </CommandItem>
                        ))}
                    </CommandGroup>
                )}
                {results.members.length > 0 && (
                    <CommandGroup heading="People">
                        {results.members.map((m) => (
                            <CommandItem key={m.id} onSelect={() => navigate(m.url)}>
                                <UserRound className="mr-2 h-4 w-4" />
                                <span>{m.name}</span>
                                <span className="ml-2 text-xs text-gray-400">Workspace member</span>
                            </CommandItem>
                        ))}
                    </CommandGroup>
                )}
            </CommandList>
        </CommandDialog>
    );
}
