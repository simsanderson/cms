import { DndContext, KeyboardSensor, PointerSensor, closestCenter, useSensor, useSensors, type DragEndEvent } from '@dnd-kit/core';
import { SortableContext, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { Head, Link, router } from '@inertiajs/react';
import { GripVertical, IndentDecrease, IndentIncrease, Pencil, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { boxed, Row, Toggle } from '@/components/field';
import { Confirm, Modal } from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dragWords } from '@/lib/dnd';
import { __ } from '@/lib/words';
import { move, tidy } from '@/lib/menu-order';

type Stored = { label: string | null; page_id: number | null; post_id: number | null; url: string | null; new_tab: boolean; audience: string; style: string; color: string; depth: number };
type Item = Stored & { key: string };
type Target = { id: number; title: string; published: boolean };
type Location = 'header' | 'buttons' | 'footer';
type Color = { key: string; name: string; hex: string };
type Choice = { value: string; label: string };

// Stands for "Sign in" to visitors and "Sign out" to those signed in.
const ACCOUNT = '#account';
const REGISTER = '#register';

let next = 0;
const keyed = (items: Stored[]): Item[] => items.map((item) => ({ ...item, key: 'item-' + next++ }));

function Line({ item, name, note, flat, canIndent, onEdit, onRemove, onDepth }: {
    item: Item; name: string; note: string; flat: boolean; canIndent: boolean; onEdit: () => void; onRemove: () => void; onDepth: (depth: number) => void;
}) {
    const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({ id: item.key, attributes: { roleDescription: __('sortable') } });
    const button = 'size-8';

    return (
        <li ref={setNodeRef} style={{ transform: CSS.Translate.toString(transform), transition }}
            className={'bg-card flex items-center gap-1 rounded-lg border p-1.5 ' + (item.depth ? 'ms-8 ' : '') + (isDragging ? 'relative z-10 shadow-lg' : '')}>
            <button type="button" className="text-muted-foreground cursor-grab touch-none p-1.5" aria-label={__('Move :name', { name })} {...attributes} {...listeners}>
                <GripVertical className="size-4" />
            </button>
            <span className="min-w-0 flex-1">
                <span className="block truncate text-sm font-medium">{name}</span>
                <span className="text-muted-foreground block truncate text-xs">{note}</span>
            </span>
            {flat ? null : item.depth
                ? <Button type="button" variant="ghost" size="icon" className={button} title={__('Out of the submenu')} aria-label={__('Out of the submenu')} onClick={() => onDepth(0)}><IndentDecrease className="rtl:-scale-x-100" /></Button>
                : <Button type="button" variant="ghost" size="icon" className={button} disabled={!canIndent} title={__('Into a submenu')} aria-label={__('Into a submenu')} onClick={() => onDepth(1)}><IndentIncrease className="rtl:-scale-x-100" /></Button>}
            <Button type="button" variant="ghost" size="icon" className={button} title={__('Edit')} aria-label={__('Edit')} onClick={onEdit}><Pencil /></Button>
            <Button type="button" variant="ghost" size="icon" className={button} title={__('Remove')} aria-label={__('Remove')} onClick={onRemove}><Trash2 /></Button>
        </li>
    );
}

/** A new link, or one being changed. */
function LinkForm({ item, pages, posts, colors, audiences, button, onClose, onSave }: {
    item: Item | null; pages: Target[]; posts: Target[]; colors: Color[]; audiences: Choice[]; button: boolean; onClose: () => void; onSave: (item: Item) => void;
}) {
    const [type, setType] = useState(item?.post_id ? 'post' : item?.url === ACCOUNT ? 'account' : item?.url === REGISTER ? 'register' : item && !item.page_id ? 'url' : 'page');
    const [data, setData] = useState<Item>(item ?? { key: 'item-' + next++, label: '', page_id: null, post_id: null, url: '', new_tab: false, audience: 'all', style: 'solid', color: 'theme', depth: 0 });
    const targets = type === 'page' ? pages : posts;
    const chosen = type === 'page' ? data.page_id : data.post_id;

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        onSave({ ...data, page_id: type === 'page' ? data.page_id : null, post_id: type === 'post' ? data.post_id : null, url: type === 'url' ? data.url : type === 'account' ? ACCOUNT : type === 'register' ? REGISTER : null });
    };

    return (
        <Modal open onClose={onClose} title={item ? __('Edit link') : __('Add link')}>
            <form className="grid gap-4" onSubmit={submit}>
                <Row label={__('Links to')} htmlFor="type">
                    <select id="type" className={boxed} value={type} onChange={(e) => { setType(e.target.value); if (data.url === ACCOUNT || data.url === REGISTER) setData({ ...data, url: '' }); }}>
                        <option value="page">{__('A page')}</option>
                        <option value="post">{__('A post')}</option>
                        <option value="url">{__('An address')}</option>
                        <option value="account">{__('Sign in or sign out')}</option>
                        <option value="register">{__('Create account')}</option>
                    </select>
                </Row>
                {(type === 'page' || type === 'post') && (
                    <Row label={type === 'page' ? __('Page') : __('Post')} htmlFor="target">
                        <select id="target" className={boxed} required value={chosen ?? ''}
                            onChange={(e) => setData({ ...data, [type === 'page' ? 'page_id' : 'post_id']: Number(e.target.value) || null })}>
                            <option value="">{__('Choose')}</option>
                            {targets.map((target) => <option key={target.id} value={target.id}>{target.title}{target.published ? '' : ' (' + __('draft') + ')'}</option>)}
                        </select>
                    </Row>
                )}
                {type === 'url' && (
                    <Row label={__('Address')} htmlFor="url" help={__('For example /blog for the blog, or https://example.org')}>
                        <Input id="url" required pattern="(https?://|mailto:|tel:|#|/)\S*" value={data.url ?? ''} onChange={(e) => setData({ ...data, url: e.target.value })} />
                    </Row>
                )}
                {type !== 'account' && type !== 'register' && (
                <Row label={__('Wording')} htmlFor="label" help={type === 'url' ? undefined : __('Leave empty to use the title.')}>
                    <Input id="label" required={type === 'url'} maxLength={255} value={data.label ?? ''} onChange={(e) => setData({ ...data, label: e.target.value })} />
                </Row>
                )}
                {type === 'account' ? (
                    <p className="text-muted-foreground text-sm">{__('Visitors see "Sign in"; people signed in see "Sign out".')}</p>
                ) : type === 'register' ? (
                    <p className="text-muted-foreground text-sm"><Link className="underline" href="/admin/settings?tab=accounts">{__('Shown to visitors, only while sign-up is allowed under Settings, Accounts.')}</Link></p>
                ) : (
                    <>
                        <Row label={__('Who sees it')} htmlFor="audience">
                            <select id="audience" className={boxed} value={data.audience} onChange={(e) => setData({ ...data, audience: e.target.value })}>
                                {audiences.map((choice) => <option key={choice.value} value={choice.value}>{choice.label}</option>)}
                                {/* Shown as it is, so it is not mistaken for Everyone. */}
                                {!audiences.some((choice) => choice.value === data.audience) && <option value={data.audience}>{__('a level that was removed')}</option>}
                            </select>
                        </Row>
                        <Toggle label={__('Open in a new tab')} checked={data.new_tab} onChange={(new_tab) => setData({ ...data, new_tab })} />
                    </>
                )}
                {button && (
                    <div className="flex flex-wrap items-end gap-3">
                        <Row label={__('Colour')} htmlFor="color">
                            <select id="color" className={boxed} value={data.color} onChange={(e) => setData({ ...data, color: e.target.value })}>
                                {colors.map((color) => <option key={color.key} value={color.key}>{color.name}</option>)}
                            </select>
                        </Row>
                        <Row label={__('Look')} htmlFor="style">
                            <select id="style" className={boxed} value={data.style} onChange={(e) => setData({ ...data, style: e.target.value })}>
                                <option value="solid">{__('Filled')}</option>
                                <option value="outline">{__('Outline')}</option>
                            </select>
                        </Row>
                        {/* How it will look. */}
                        <span className="rounded-md border-2 px-3 py-1.5 text-sm font-semibold" aria-hidden="true"
                            style={data.style === 'solid'
                                ? { background: colors.find((c) => c.key === data.color)?.hex, borderColor: colors.find((c) => c.key === data.color)?.hex, color: '#fff' }
                                : { borderColor: colors.find((c) => c.key === data.color)?.hex }}>
                            {data.label || __('Button')}
                        </span>
                    </div>
                )}
                <div className="flex justify-end"><Button type="submit">{__('OK')}</Button></div>
            </form>
        </Modal>
    );
}

export default function Menus({ menus, pages, posts, colors, audiences }: { menus: Record<Location, Stored[]>; pages: Target[]; posts: Target[]; colors: Color[]; audiences: Choice[] }) {
    const [location, setLocation] = useState<Location>('header');
    const [items, setItems] = useState<Item[]>(() => keyed(menus.header));
    const [editing, setEditing] = useState<Item | 'new' | null>(null);
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');
    const [leaving, setLeaving] = useState<(() => void) | null>(null);
    const unsaved = useRef(false);
    unsaved.current = dirty;

    // Leaving with changes not saved asks first, in our own pop-up.
    useEffect(() => router.on('before', (event) => {
        const { url, method, data } = event.detail.visit;

        if (!unsaved.current || method !== 'get') return;

        event.preventDefault();
        setLeaving(() => () => { unsaved.current = false; router.visit(url, { data }); });
    }), []);

    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 4 } }),
        useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
    );

    const change = (list: Item[]) => { setItems(tidy(list)); setDirty(true); setError(''); };

    const show = (to: Location) => {
        const go = () => { setLocation(to); setItems(keyed(menus[to])); setDirty(false); setError(''); };
        if (dirty) setLeaving(() => go);
        else go();
    };

    const save = () => router.put('/admin/menus/' + location, { items: items.map(({ key, ...item }) => item) }, {
        preserveScroll: true,
        onStart: () => setSaving(true),
        onFinish: () => setSaving(false),
        onSuccess: () => setDirty(false),
        onError: (errors) => setError(Object.values(errors)[0] as string),
    });

    const drop = ({ active, over }: DragEndEvent) => {
        if (over && active.id !== over.id) change(move(items, String(active.id), String(over.id)));
    };

    const describe = (item: Item): [string, string] => {
        if (item.url === REGISTER) return [__('Create account'), __('Visitors, while sign-up is allowed')];
        if (item.url === ACCOUNT) return [__('Sign in / Sign out'), __('Changes with who is looking')];

        const [name, note] = target(item);
        // A level that has since been removed shows the link to staff alone.
        const who = item.audience === 'all' ? '' : audiences.find((choice) => choice.value === item.audience)?.label ?? __('a level that was removed');

        return [name, who ? note + ' · ' + who : note];
    };

    const target = (item: Item): [string, string] => {
        const found = item.page_id ? pages.find((page) => page.id === item.page_id) : item.post_id ? posts.find((post) => post.id === item.post_id) : null;

        if (!found) return [item.label ?? '', item.url ?? ''];

        const kind = item.page_id ? __('Page') : __('Post');

        return [item.label || found.title, found.published ? kind : kind + ' · ' + __('draft, hidden from visitors')];
    };

    return (
        <div className="grid max-w-2xl gap-4">
            <Head title={__('Menus')} />
            <div className="flex flex-wrap items-center gap-2">
                <h1 className="me-auto text-2xl font-bold">{__('Menus')}</h1>
                <Button variant="outline" onClick={() => setEditing('new')}>{__('Add link')}</Button>
                <Button disabled={!dirty || saving} onClick={save}>{__('Save')}</Button>
            </div>
            <nav className="flex gap-1 border-b">
                {([['header', __('Header')], ['buttons', __('Header buttons')], ['footer', __('Footer')]] as const).map(([key, label]) => (
                    <button key={key} type="button" aria-current={location === key ? 'page' : undefined} onClick={() => location !== key && show(key)}
                        className={'-mb-px border-b-2 px-3 py-2 text-sm ' + (location === key ? 'border-primary text-primary font-medium' : 'border-transparent')}>
                        {label}
                    </button>
                ))}
            </nav>
            {error && <p className="text-destructive text-sm">{error}</p>}
            {items.length === 0 && <p className="text-muted-foreground text-sm">{__('This menu is empty.')}</p>}
            <DndContext accessibility={dragWords()} sensors={sensors} collisionDetection={closestCenter} onDragEnd={drop}>
                <SortableContext items={items.map((item) => item.key)} strategy={verticalListSortingStrategy}>
                    <ul className="grid gap-1.5">
                        {items.map((item, index) => {
                            const [name, note] = describe(item);

                            return (
                                <Line key={item.key} item={item} name={name} note={note} flat={location === 'buttons'}
                                    // One level only: a link with links under it stays at the top.
                                    canIndent={index > 0 && !items[index + 1]?.depth}
                                    onEdit={() => setEditing(item)}
                                    onRemove={() => change(items.filter((other) => other.key !== item.key))}
                                    onDepth={(depth) => change(items.map((other) => (other.key === item.key ? { ...other, depth } : other)))} />
                            );
                        })}
                    </ul>
                </SortableContext>
            </DndContext>
            {items.length > 1 && <p className="text-muted-foreground text-xs">{__('Drag to put them in order.')}</p>}
            {editing && (
                <LinkForm item={editing === 'new' ? null : editing} pages={pages} posts={posts} colors={colors} audiences={audiences} button={location === 'buttons'} onClose={() => setEditing(null)}
                    onSave={(saved) => {
                        change(editing === 'new' ? [...items, saved] : items.map((item) => (item.key === saved.key ? saved : item)));
                        setEditing(null);
                    }} />
            )}
            <Confirm open={leaving !== null} danger title={__('Leave without saving')} question={__('Your changes to this menu are not saved.')}
                onClose={() => setLeaving(null)} onYes={() => { setDirty(false); leaving?.(); }} />
        </div>
    );
}
