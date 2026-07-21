import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Head, useForm } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { FormEventHandler } from 'react';

interface UnlockProps {
    token: string;
    title: string;
}

export default function GuestUnlock({ token, title }: UnlockProps) {
    const { data, setData, post, processing, errors } = useForm({
        password: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('guest.canvases.unlock', { token }));
    };

    return (
        <div className="bg-background flex min-h-screen flex-col items-center justify-center p-4">
            <Head title={`Unlock - ${title}`} />

            <div className="w-full max-w-md">
                <div className="mb-8 text-center">
                    <div className="bg-primary/10 text-primary mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-full">
                        <Lock className="h-6 w-6" />
                    </div>
                    <h1 className="text-2xl font-bold tracking-tight">Protected Canvas</h1>
                    <p className="text-muted-foreground mt-2 text-sm">{title}</p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Enter Password</CardTitle>
                        <CardDescription>This canvas requires a password to access.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-4">
                            <div className="space-y-2">
                                <Label htmlFor="password">Password</Label>
                                <Input
                                    id="password"
                                    type="password"
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    placeholder="Enter canvas password"
                                    disabled={processing}
                                />
                                {errors.password && <div className="text-destructive text-sm font-medium">{errors.password}</div>}
                            </div>
                            <Button type="submit" className="w-full" disabled={processing}>
                                Unlock
                            </Button>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </div>
    );
}
