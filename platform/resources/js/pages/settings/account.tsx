import DeleteUser from '@/components/delete-user';
import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type BreadcrumbItem } from '@/types';
import { Transition } from '@headlessui/react';
import { Head, useForm } from '@inertiajs/react';
import { type FormEventHandler, useRef } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Account settings', href: '/settings/account' }];

export default function Account() {
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);
    const { data, setData, errors, put, reset, processing, recentlySuccessful } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const updatePassword: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('password.update'), {
            preserveScroll: true,
            onSuccess: () => reset(),
            onError: (formErrors) => {
                if (formErrors.password) {
                    reset('password', 'password_confirmation');
                    passwordInput.current?.focus();
                }
                if (formErrors.current_password) {
                    reset('current_password');
                    currentPasswordInput.current?.focus();
                }
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Account settings" />
            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall title="Password" description="Keep your account secure with a strong password." />
                    <form onSubmit={updatePassword} className="space-y-5">
                        {(
                            [
                                ['current_password', 'Current password', 'current-password', currentPasswordInput],
                                ['password', 'New password', 'new-password', passwordInput],
                                ['password_confirmation', 'Confirm password', 'new-password', undefined],
                            ] as const
                        ).map(([field, label, autoComplete, ref]) => (
                            <div className="grid gap-2" key={field}>
                                <Label htmlFor={field}>{label}</Label>
                                <Input
                                    id={field}
                                    ref={ref}
                                    type="password"
                                    value={data[field]}
                                    onChange={(event) => setData(field, event.target.value)}
                                    autoComplete={autoComplete}
                                />
                                <InputError message={errors[field]} />
                            </div>
                        ))}
                        <div className="flex items-center gap-4">
                            <Button disabled={processing}>Save password</Button>
                            <Transition show={recentlySuccessful}>
                                <p className="text-muted-foreground text-sm">Saved</p>
                            </Transition>
                        </div>
                    </form>
                </div>
                <DeleteUser />
            </SettingsLayout>
        </AppLayout>
    );
}
