import { Head, Link, router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Check, Minus } from 'lucide-react';
import { useState } from 'react';
import { ActionButton } from '@/components/actions';
import { boxed } from '@/components/field';
import { Confirm } from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Pager } from '@/components/pager';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';
import type { Action } from '@/types';

type Props = {
    title: string;
    about: string | null;
    aboutLink?: { label: string; href: string } | null;
    columns: { key: string; label: string; sortable: boolean }[];
    rows: { id: number; cells: Record<string, any>; actions: Action[] }[];
    headerActions: Action[];
    filters: { key: string; label: string; value: string; default?: string; options: { value: string; label: string }[] }[];
    /** What to say when there is nothing, where the usual words would not do. */
    empty?: string | null;
    bulk: { label: string; url: string; confirm: string }[];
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

const empty = (value: any) => value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0);

export default function List({ empty: nothing, aboutLink, title, about, columns, rows, headerActions = [], filters = [], bulk = [], searchable, search, sort, direction, page, lastPage }: Props) {
    const [term, setTerm] = useState(search);
    const path = window.location.pathname;

    const [ticked, setTicked] = useState<number[]>([]);
    const [asking, setAsking] = useState<Props['bulk'][number] | null>(null);
    // Only rows still on the screen count as ticked.
    const chosen = ticked.filter((id) => rows.some((row) => row.id === id));
    const picked = Object.fromEntries(filters.map((filter) => [filter.key, filter.value]));

    const find = (event: React.FormEvent) => {
        event.preventDefault();
        router.get(path, { ...picked, ...(term ? { search: term } : {}) }, { preserveState: true });
    };

    const filter = (key: string, value: string) => router.get(path, { ...picked, [key]: value, ...(search ? { search } : {}) }, { preserveState: true });

    const sorted = (key: string) => `${path}?${new URLSearchParams({ ...picked, ...(search ? { search } : {}), sort: key, direction: sort === key && direction === 'asc' ? 'desc' : 'asc' })}`;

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
                <div className="me-auto">
                    <h1 className="text-2xl font-bold">{title}</h1>
                    {about && <p className="text-muted-foreground text-sm">{about}{aboutLink && <> <Link className="underline" href={aboutLink.href}>{aboutLink.label}</Link></>}</p>}
                </div>
                {headerActions.map((action, index) => <ActionButton key={action.label} action={action} size="default" variant={index === headerActions.length - 1 ? 'default' : 'outline'} />)}
            </div>
            {(searchable || filters.length > 0) && (
                <div className="mt-4 flex flex-wrap items-end gap-3">
                    {searchable && (
                        <form onSubmit={find} className="w-full sm:max-w-xs">
                            <Input type="search" value={term} onChange={(event) => setTerm(event.target.value)} placeholder={__('Search')} aria-label={__('Search')} />
                        </form>
                    )}
                    {filters.map((one) => (
                        <label key={one.key} className="grid min-w-40 flex-1 gap-1 text-xs font-medium sm:flex-none">
                            {one.label}
                            <select className={boxed + ' font-normal'} value={one.value} onChange={(event) => filter(one.key, event.target.value)}>
                                <option value="all">{__('All')}</option>
                                {one.options.map((choice) => <option key={choice.value} value={choice.value}>{choice.label}</option>)}
                            </select>
                        </label>
                    ))}
                </div>
            )}
            {bulk.length > 0 && rows.length > 0 && (
                <div className="mt-3 flex flex-wrap items-center gap-2">
                    <label className="me-2 flex items-center gap-2 text-sm">
                        <input type="checkbox" className="size-4" checked={chosen.length === rows.length} onChange={(event) => setTicked(event.target.checked ? rows.map((row) => row.id) : [])} />
                        {__('Tick all on this page')}
                    </label>
                    {chosen.length > 0 && bulk.map((one) => <Button key={one.url} size="sm" variant="outline" onClick={() => setAsking(one)}>{one.label} ({chosen.length})</Button>)}
                </div>
            )}
            <Confirm open={asking !== null} onClose={() => setAsking(null)} title={asking?.label ?? ''} question={asking?.confirm ?? ''}
                onYes={() => router.post(asking!.url, { ids: chosen }, { preserveScroll: true, onSuccess: () => setTicked([]) })} />
            {/* A table where there is room; elsewhere each row is a card with its headings beside the values. */}
            <div className="xl:bg-card mt-4 xl:overflow-x-auto xl:rounded-xl xl:border">
                <table className="w-full text-sm max-xl:block">
                    <thead className="max-xl:hidden">
                        <tr className="border-b text-start">
                            {bulk.length > 0 && <th className="w-8" />}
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
                    <tbody className="max-xl:grid max-xl:grid-cols-[repeat(auto-fill,minmax(min(100%,20rem),1fr))] max-xl:gap-3">
                        {rows.length === 0 && <tr className="max-xl:col-span-full max-xl:block"><td colSpan={columns.length + 2} className="text-muted-foreground p-6 text-center max-xl:block">{search || filters.some((one) => one.value !== 'all' && one.value !== one.default) ? __('Nothing matches. Change the search or the filters.') : nothing ? nothing : headerActions.length > 0 ? __('Nothing here yet. Add the first one with the button at the top.') : __('Nothing here yet.')}</td></tr>}
                        {rows.map((row) => (
                            <tr key={row.id} className={`max-xl:bg-card max-xl:block max-xl:rounded-xl max-xl:border max-xl:py-2 xl:border-b xl:last:border-0 ${opens(row.actions) ? 'hover:bg-muted/50 cursor-pointer' : ''}`} onClick={(event) => open(event, row.actions)}>
                                {bulk.length > 0 && (
                                    <td className="px-3 py-1">
                                        <input type="checkbox" className="size-4" aria-label={__('Tick')} checked={chosen.includes(row.id)}
                                            onChange={(event) => setTicked(event.target.checked ? [...chosen, row.id] : chosen.filter((id) => id !== row.id))} />
                                    </td>
                                )}
                                {columns.map((column, index) => (
                                    <td key={column.key} className={`px-3 break-words whitespace-pre-line max-xl:flex max-xl:items-baseline max-xl:justify-between max-xl:gap-3 max-xl:py-1 xl:py-2 ${index === 0 ? 'max-xl:text-base max-xl:font-semibold' : ''} ${empty(row.cells[column.key]) ? 'max-xl:hidden' : ''}`}>
                                        {index > 0 && <span className="text-muted-foreground shrink-0 xl:hidden">{column.label}</span>}
                                        <span className={`min-w-0 max-xl:[overflow-wrap:anywhere] ${index > 0 ? 'max-xl:text-end' : ''}`}><Cell value={row.cells[column.key]} /></span>
                                    </td>
                                ))}
                                <td className="px-3 py-1.5 max-xl:block">
                                    <span className="flex flex-wrap gap-1 max-xl:pt-1 xl:min-w-44 xl:justify-end">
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
