import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { createContext, type FormEvent, type ReactNode, useCallback, useContext, useRef, useState } from 'react';

/** Runs `then` right away, or first asks a guest for their name. Members always run straight through. */
type RequireGuestName = (then: () => void) => void;

const GuestNameContext = createContext<RequireGuestName>((then) => then());

/** Gate an action that needs a named guest (comment, reply, reaction, finishing the review). */
export function useRequireGuestName(): RequireGuestName {
    return useContext(GuestNameContext);
}

// Remembered in this browser only, so a client reviewing several canvases types their name once.
const STORAGE_KEY = 'canvascue:guest-identity';

function rememberedIdentity(): { name: string; email: string } {
    try {
        const saved = JSON.parse(window.localStorage.getItem(STORAGE_KEY) ?? 'null') as { name?: unknown; email?: unknown } | null;
        return {
            name: typeof saved?.name === 'string' ? saved.name : '',
            email: typeof saved?.email === 'string' ? saved.email : '',
        };
    } catch {
        return { name: '', email: '' };
    }
}

function rememberIdentity(name: string, email: string) {
    try {
        window.localStorage.setItem(STORAGE_KEY, JSON.stringify({ name, email }));
    } catch {
        // Storage unavailable: the guest is asked again next time.
    }
}

export function GuestNameGate({ guestToken, needsName, children }: { guestToken: string | null; needsName: boolean; children: ReactNode }) {
    const [open, setOpen] = useState(false);
    const [name, setName] = useState('');
    const [email, setEmail] = useState('');
    const [errors, setErrors] = useState<{ name?: string; email?: string; form?: string }>({});
    const [saving, setSaving] = useState(false);
    const pending = useRef<(() => void) | null>(null);
    // Once named in this page, never ask again even before the refreshed props arrive.
    const named = useRef(false);

    const requireGuestName = useCallback<RequireGuestName>(
        (then) => {
            if (!guestToken || !needsName || named.current) {
                then();
                return;
            }
            pending.current = then;
            const saved = rememberedIdentity();
            setName(saved.name);
            setEmail(saved.email);
            setErrors({});
            setOpen(true);
        },
        [guestToken, needsName],
    );

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!guestToken) return;
        const trimmedName = name.trim();
        const trimmedEmail = email.trim();
        if (trimmedName === '') {
            setErrors({ name: 'Enter your name so the team knows who left the feedback.' });
            return;
        }
        setSaving(true);
        router.post(
            route('guest.canvases.identify', { token: guestToken }),
            { name: trimmedName, email: trimmedEmail === '' ? null : trimmedEmail },
            {
                preserveState: true,
                preserveScroll: true,
                onSuccess: () => {
                    named.current = true;
                    rememberIdentity(trimmedName, trimmedEmail);
                    setOpen(false);
                    const then = pending.current;
                    pending.current = null;
                    then?.();
                },
                onError: (failure) =>
                    setErrors({
                        name: failure.name,
                        email: failure.email,
                        form: failure.name || failure.email ? undefined : 'Could not save your name. Try again.',
                    }),
                onFinish: () => setSaving(false),
            },
        );
    }

    return (
        <GuestNameContext.Provider value={requireGuestName}>
            {children}
            <Dialog
                open={open}
                onOpenChange={(next) => {
                    setOpen(next);
                    if (!next) pending.current = null;
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <form onSubmit={submit} className="grid gap-4" noValidate>
                        <DialogHeader>
                            <DialogTitle>Who's leaving feedback?</DialogTitle>
                            <DialogDescription>Your name is shown next to your comments so the team knows who to follow up with.</DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-2">
                            <Label htmlFor="guest-name">Your name</Label>
                            <Input
                                id="guest-name"
                                autoFocus
                                autoComplete="name"
                                maxLength={255}
                                value={name}
                                onChange={(event) => setName(event.target.value)}
                                aria-invalid={errors.name ? true : undefined}
                                aria-describedby={errors.name ? 'guest-name-error' : undefined}
                            />
                            {errors.name && (
                                <p id="guest-name-error" className="text-[13px] text-red-600" role="alert">
                                    {errors.name}
                                </p>
                            )}
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="guest-email">
                                Email <span className="font-normal text-[#6b6661]">(optional, for replies)</span>
                            </Label>
                            <Input
                                id="guest-email"
                                type="email"
                                autoComplete="email"
                                maxLength={255}
                                value={email}
                                onChange={(event) => setEmail(event.target.value)}
                                aria-invalid={errors.email ? true : undefined}
                                aria-describedby={errors.email ? 'guest-email-error' : undefined}
                            />
                            {errors.email && (
                                <p id="guest-email-error" className="text-[13px] text-red-600" role="alert">
                                    {errors.email}
                                </p>
                            )}
                        </div>
                        {errors.form && (
                            <p className="text-[13px] text-red-600" role="alert">
                                {errors.form}
                            </p>
                        )}
                        <DialogFooter>
                            <Button type="submit" disabled={saving} className="bg-[#0F766E] hover:bg-[#115E59]">
                                {saving && <LoaderCircle className="mr-1 size-4 animate-spin" aria-hidden="true" />}
                                Continue
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </GuestNameContext.Provider>
    );
}
