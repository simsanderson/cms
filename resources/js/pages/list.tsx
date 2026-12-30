import { Head, Link, router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Check, Minus } from 'lucide-react';
import { useState } from 'react';
import { ActionButton } from '@/components/actions';
import { Pager } from '@/components/pager';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';
import type { Action } from '@/types';

type Props = {
    title: string;
    columns: { key: string; label: string; sortable: boolean }[];
    rows: { id: number; cells: Record<string, any>; actions: Action[] }[];
    headerActions: Action[];
    searchable: boolean;
    search: string;
    sort: string;
    direction: 'asc' | 'desc';
    page: number;
    lastPage: number;
};

function Cell({ value }: { value: any }) {
    if (value === true) return <Check className="size-4 text-green-600" aria-label={__('Yes')} />;
    if (value === false) return <Minus className="text-muted-foreground size-4" aria-label={__('No')} />;
    if (Array.isArray(value)) return <span className="flex flex-wrap gap-1">{value.map((item) => <Badge key={item} variant="secondary">{item}</Badge>)}</span>;

    if (value?.date) return <>{new Date(value.date).toLocaleString(document.documentElement.lang)}</>;

    return <>{value ?? ''}</>;
}

export default function List({ title, columns, rows, headerActions, searchable, search, sort, direction, page, lastPage }: Props) {
    const [term, setTerm] = useState(search);
    const path = window.location.pathname;

    const find = (event: React.FormEvent) => {
        event.preventDefault();
        router.get(path, term ? { search: term } : {}, { preserveState: true });
    };

    const sorted = (key: string) => `${path}?${new URLSearchParams({ ...(search ? { search } : {}), sort: key, direction: sort === key && direction === 'asc' ? 'desc' : 'asc' })}`;

    // Pressing anywhere on a row opens it, as its Open or Edit button does: a page, or a pop-up.
    const opens = (actions: Action[]) => actions.find((action) => action.href && !action.newTab)
        ?? actions.find((action) => action.fields && action.method === 'put');
    const open = (event: React.MouseEvent<HTMLTableRowElement>, actions: Action[]) => {
        const target = event.target as HTMLElement;
        const found = opens(actions);
        // Not its own buttons and links, nor a pop-up one of them opened, nor text being picked out.
        if (!found || !event.currentTarget.contains(target) || target.closest('a, button, input, label') || window.getSelection()?.toString()) return;
        if (found.href) router.visit(found.href);
        else [...event.currentTarget.querySelectorAll('button')].find((button) => button.textContent === found.label)?.click();
    };

    return (
        <>
            <Head title={title} />
            <div className="flex flex-wrap items-center gap-2">
                <h1 className="me-auto text-2xl font-bold">{title}</h1>
                {headerActions.map((action, index) => <ActionButton key={action.label} action={action} size="default" variant={index === headerActions.length - 1 ? 'default' : 'outline'} />)}
            </div>
            {searchable && (
                <form onSubmit={find} className="mt-4 max-w-xs">
                    <Input type="search" value={term} onChange={(event) => setTerm(event.target.value)} placeholder={__('Search')} aria-label={__('Search')} />
                </form>
            )}
            <div className="bg-card mt-4 overflow-x-auto rounded-xl border">
                <table className="w-full text-sm">
                    <thead>
                        <tr className="border-b text-start">
                            {columns.map((column) => (
                                <th key={column.key} className="px-3 py-2 text-start font-medium whitespace-nowrap">
                                    {column.sortable ? (
                                        <Link href={sorted(column.key)} preserveScroll className="inline-flex items-center gap-1">
                                            {column.label}
                                            {sort === column.key && (direction === 'asc' ? <ArrowUp className="size-3" /> : <ArrowDown className="size-3" />)}
                                        </Link>
                                    ) : column.label}
                                </th>
                            ))}
                            <th />
                        </tr>
                    </thead>
                    <tbody>
                        {rows.length === 0 && <tr><td colSpan={columns.length + 1} className="text-muted-foreground p-6 text-center">{__('Nothing here yet.')}</td></tr>}
                        {rows.map((row) => (
                            <tr key={row.id} className={`border-b last:border-0 ${opens(row.actions) ? 'hover:bg-muted/50 cursor-pointer' : ''}`} onClick={(event) => open(event, row.actions)}>
                                {columns.map((column) => <td key={column.key} className="px-3 py-2 break-words whitespace-pre-line"><Cell value={row.cells[column.key]} /></td>)}
                                <td className="px-3 py-1.5">
                                    <span className="flex justify-end gap-1">
                                        {row.actions.map((action) => <ActionButton key={action.label} action={action} variant="ghost" />)}
                                    </span>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <Pager page={page} lastPage={lastPage} />
        </>
    );
}
