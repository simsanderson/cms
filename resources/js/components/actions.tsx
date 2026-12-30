import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { FieldInput } from '@/components/field';
import { Confirm, Modal } from '@/components/modal';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/words';
import type { Action } from '@/types';

type Look = { variant?: 'default' | 'outline' | 'ghost'; size?: 'default' | 'sm' };

function FormModal({ action, onClose }: { action: Action; onClose: () => void }) {
    const form = useForm<Record<string, any>>({ ...action.values });
    const errors = form.errors as Record<string, string>;

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.submit(action.method!, action.url!, { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Modal open onClose={onClose} title={action.heading ?? action.label}>
            <form onSubmit={submit} className="grid gap-4">
                {action.fields!.filter((field) => !field.hideWhen || !form.data[field.hideWhen]).map((field) => (
                    <FieldInput key={field.name} field={field} value={form.data[field.name]}
                        onChange={(value) => form.setData(field.name, value)} error={errors[field.name]} />
                ))}
                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" onClick={onClose}>{__('Cancel')}</Button>
                    <Button type="submit" disabled={form.processing}>{action.submit ?? __('Save')}</Button>
                </div>
            </form>
        </Modal>
    );
}

/** A button described by the server: go somewhere, ask first, or open a form. */
export function ActionButton({ action, variant = 'outline', size = 'sm' }: { action: Action } & Look) {
    const [open, setOpen] = useState(false);

    if (action.href) {
        return (
            <Button asChild variant={variant} size={size}>
                {action.newTab ? <a href={action.href} target="_blank" rel="noopener">{action.label}</a> : <Link href={action.href}>{action.label}</Link>}
            </Button>
        );
    }

    const send = () => router.visit(action.url!, { method: action.method, preserveScroll: true });

    return (
        <>
            <Button variant={variant} size={size} className={action.danger ? 'text-destructive' : ''}
                onClick={() => (action.fields || action.confirm ? setOpen(true) : send())}>
                {action.label}
            </Button>
            {open && action.fields && <FormModal action={action} onClose={() => setOpen(false)} />}
            {action.confirm && <Confirm open={open} onClose={() => setOpen(false)} onYes={send} title={action.label} question={action.confirm} danger={action.danger} />}
        </>
    );
}
