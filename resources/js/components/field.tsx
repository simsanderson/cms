import { usePage } from '@inertiajs/react';
import { __ } from '@/lib/words';
import { useState } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PersonPicker } from '@/components/person-picker';
import type { Field } from '@/types';

export const boxed = 'border-input bg-background focus-visible:ring-ring/50 w-full rounded-md border px-3 py-2 text-sm shadow-xs outline-none focus-visible:ring-[3px]';

export function Row({ label, htmlFor, help, error, children }: {
    label: string;
    htmlFor?: string;
    help?: string | null;
    error?: string;
    children: React.ReactNode;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={htmlFor}>{label}</Label>
            {children}
            {help && <p className="text-muted-foreground text-xs">{help}</p>}
            {error && <p className="text-destructive text-sm">{error}</p>}
        </div>
    );
}

export function Toggle({ label, checked, onChange, help, error }: { label: string; checked: boolean; onChange: (value: boolean) => void; help?: string; error?: string }) {
    const box = (
        <label className="flex items-start gap-2 text-sm">
            <Checkbox checked={checked} onCheckedChange={(value) => onChange(value === true)} className="mt-0.5" />
            <span>
                <span className="font-medium">{label}</span>
                {help && <span className="text-muted-foreground block text-xs">{help}</span>}
            </span>
        </label>
    );

    return error ? <div className="grid gap-1">{box}<p role="alert" className="text-destructive text-sm">{error}</p></div> : box;
}

/** One input drawn from the server's description of it. */
export function FieldInput({ field, value, onChange, error }: {
    field: Field;
    value: unknown;
    onChange: (value: string | boolean | string[]) => void;
    error?: string;
}) {
    const id = 'field-' + field.name;
    const lists = (usePage().props.lists ?? {}) as Record<string, { value: string; label: string }[]>;
    const options = field.list ? (lists[field.list] ?? []) : field.options;
    const [find, setFind] = useState('');

    if (field.type === 'toggle') {
        return <Toggle label={field.label} checked={Boolean(value)} onChange={onChange} help={field.help ?? undefined} error={error} />;
    }

    // Words to read, nothing to fill in.
    if (field.type === 'note') {
        return <div className="grid gap-1"><span className="text-sm font-medium">{field.label}</span><p className="text-muted-foreground text-sm break-words whitespace-pre-line">{field.help}</p>{error && <p role="alert" className="text-destructive text-sm">{error}</p>}</div>;
    }

    let input: React.ReactNode;

    if (field.type === 'person') {
        input = <PersonPicker id={id} search={field.search!} pick={field.pick!} value={String(value ?? '')} onChange={onChange} />;
    } else if (field.type === 'select') {
        input = (
            <select id={id} className={boxed} value={String(value ?? '')} onChange={(event) => onChange(event.target.value)}>
                {field.options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
            </select>
        );
    } else if (field.type === 'multiselect') {
        const chosen = (value as string[]) ?? [];
        input = (
            <div className="border-input grid max-h-48 gap-2 overflow-y-auto rounded-md border p-3">
                {options.length === 0 && <span className="text-muted-foreground text-sm">{__('There is nothing to choose yet.')}</span>}
                {options.length > 8 && <Input type="search" value={find} onChange={(e) => setFind(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') e.preventDefault(); }} placeholder={__('Search')} aria-label={__('Search')} />}
                {[...options.filter((option) => chosen.includes(option.value)), ...options.filter((option) => !chosen.includes(option.value) && option.label.toLowerCase().includes(find.toLowerCase())).slice(0, 100)].map((option) => (
                    <Toggle key={option.value} label={option.label} checked={chosen.includes(option.value)}
                        onChange={(on) => onChange(on ? [...chosen, option.value] : chosen.filter((v) => v !== option.value))} />
                ))}
            </div>
        );
    } else if (field.type === 'datetime') {
        // Typed and shown in the person's own time, kept as one moment the server agrees on.
        const moment = value ? new Date(String(value)) : null;
        const local = moment ? new Date(moment.getTime() - moment.getTimezoneOffset() * 60000).toISOString().slice(0, 16) : '';
        input = <Input id={id} type="datetime-local" value={local} onChange={(event) => onChange(event.target.value ? new Date(event.target.value).toISOString() : '')} />;
    } else if (field.type === 'textarea') {
        input = <textarea id={id} className={boxed} rows={3} value={String(value ?? '')} onChange={(event) => onChange(event.target.value)} />;
    } else {
        input = <Input id={id} type={field.type} autoComplete={field.type === 'password' ? 'new-password' : 'off'}
            value={String(value ?? '')} onChange={(event) => onChange(event.target.value)} />;
    }

    return <Row label={field.label} htmlFor={id} help={field.help} error={error}>{input}</Row>;
}
