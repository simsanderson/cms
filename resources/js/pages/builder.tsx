import '@puckeditor/core/puck.css';
import puckStyles from '@puckeditor/core/puck.css?inline';
import { Head, router, usePage } from '@inertiajs/react';
import { type Config, createUsePuck, Puck, useGetPuck } from '@puckeditor/core';
import { Monitor, Smartphone, Tablet } from 'lucide-react';
import { createContext, useContext, useEffect, useMemo, useState } from 'react';
import { createPortal } from 'react-dom';
import { BlockFields, type FormChoice, StyleFields } from '@/components/block-fields';
import { InlineBlock, inlineStyles } from '@/components/inline-block';
import { KeepModal, type Library, LibraryModal } from '@/components/library';
import { Confirm } from '@/components/modal';
import { CompanionButton } from '@/components/companion-button';
import { Notices } from '@/components/notice';
import { Button } from '@/components/ui/button';
import { api } from '@/lib/api';
import { type Block, type BlockField, type BlockStyle, type BlockType, classNames, type Device, newItem } from '@/lib/blocks';
import { AddBlock } from '@/components/block-editor';
import { useUnsavedWarning } from '@/components/leave-guard';
import { OthersEditing } from '@/components/others-editing';
import { Recover } from '@/components/recover';
import { type Data, fromEditor, type Item, toEditor } from '@/lib/builder';
import { setWords, __ } from '@/lib/words';
import type { Shared } from '@/types';

type Props = {
    title: string; path: string; view: string | null; published: boolean; drafted: boolean; back?: string; template?: string;
    blocks: Block[]; blockTypes: BlockType[]; forms: FormChoice[]; styles: string; library: Library;
};

const useBuilder = createUsePuck();
const Forms = createContext<FormChoice[]>([]);
const drawn = new Map<string, string>();

/** A block as the server draws it, which is how the public page will show it, with its text there to be typed over. */
function ServerBlock({ id, block, label }: { id: string; block: Block; label: string }) {
    const getPuck = useGetPuck();
    const { template } = useContext(Top);
    const selected = useBuilder((s) => s.selectedItem?.props.id === id);
    const select = () => {
        const { dispatch, getSelectorForId } = getPuck();
        dispatch({ type: 'setUi', ui: { itemSelector: getSelectorForId(id) ?? null } });
    };
    // Puts what was typed where the settings panel and saving will find it.
    const write = (path: string, value: string) => {
        const { dispatch, getItemById, getSelectorForId } = getPuck();
        const item = getItemById(id);
        const at = getSelectorForId(id);
        if (!item || !at) return;

        const [name, index, sub] = path.split('.');
        const props: Record<string, any> = { ...item.props };
        props[name] = sub === undefined ? value : props[name].map((one: object, i: number) => (i === Number(index) ? { ...one, [sub]: value } : one));
        dispatch({ type: 'replace', destinationIndex: at.index, destinationZone: at.zone, data: { ...item, props: { ...props, id } } });
    };

    const asked = JSON.stringify(block);
    const [html, setHtml] = useState(drawn.get(asked) ?? null);

    useEffect(() => {
        if (drawn.has(asked)) {
            setHtml(drawn.get(asked)!);

            return;
        }

        // A short wait, so typing does not ask for every letter.
        const timer = setTimeout(() => {
            api<{ html: string }>('/admin/blocks/draw', { method: 'POST', body: JSON.stringify({ blocks: [block], template }) })
                .then((data) => { drawn.set(asked, data.html); setHtml(data.html); })
                .catch(() => setHtml(''));
        }, 300);

        return () => clearTimeout(timer);
    }, [asked]);

    return <InlineBlock html={html} label={label} selected={selected} onSelect={select} onWrite={write} />;
}

/** The style settings follow whichever screen size is being looked at. */
function StyleField({ type, value, onChange, id }: { type: string; value: BlockStyle; onChange: (style: BlockStyle) => void; id: string }) {
    const width = useBuilder((s) => s.appState.ui.viewports.current.width);
    const device: Device = typeof width !== 'number' || width > 1024 ? 'desktop' : width > 640 ? 'tablet' : 'phone';
    const names = { desktop: __('Computer'), tablet: __('Tablet'), phone: __('Phone') };

    return (
        <div className="grid gap-3">
            <p className="text-sm font-medium">{__('Spacing and style')}: {names[device]}</p>
            <StyleFields type={type} style={value ?? {}} onChange={onChange} id={id} device={device} />
        </div>
    );
}

/** Our own inputs, inside the editor's side panel. */
function OwnField({ field, value, onChange, id }: { field: BlockField; value: unknown; onChange: (value: unknown) => void; id: string }) {
    const forms = useContext(Forms);

    return <BlockFields key={id} fields={[field]} props={{ [field.name]: value }} forms={forms} id={id} onChange={(props) => onChange(props[field.name])} />;
}

function editorField(field: BlockField): any {
    if (field.type === 'select') return { type: 'select', label: field.label, options: Object.entries(field.options!).map(([value, label]) => ({ value, label })) };
    if (field.type === 'textarea') return { type: 'textarea', label: field.label };
    if (field.type === 'text' || field.type === 'url') return { type: 'text', label: field.label };

    if (field.type === 'items') {
        return {
            type: 'array', label: field.label, max: 30, defaultItemProps: newItem(field.fields!),
            arrayFields: Object.fromEntries(field.fields!.map((sub) => [sub.name, editorField(sub)])),
            getItemSummary: (item: Record<string, string>, i: number) => item.title || item.name || item.label || item.question || item.number || `${field.label} ${(i ?? 0) + 1}`,
        };
    }

    return { type: 'custom', render: ({ value, onChange, id, name }: any) => <OwnField field={field} value={value} onChange={onChange} id={id || name} /> };
}

function makeConfig(types: BlockType[], template?: string): Config {
    // A header or footer is dressed as one, and laid out in a line as the site does it.
    const Around = template === 'header' || template === 'footer' ? template : 'main';
    const components = Object.fromEntries(types.map((type) => [type.key, {
        label: type.label,
        fields: {
            ...Object.fromEntries(type.fields.map((field) => [field.name, editorField(field)])),
            ...Object.fromEntries(type.slots.map((slot) => [slot, { type: 'slot' }])),
            _style: { type: 'custom', render: ({ value, onChange, id }: any) => <StyleField type={type.key} value={value} onChange={onChange} id={id || type.key} /> },
        },
        defaultProps: {
            ...Object.fromEntries(type.fields.map((f) => [f.name, f.type === 'items' ? [] : f.default ?? ''])),
            ...Object.fromEntries(type.slots.map((slot) => [slot, []])),
            _style: {},
        },
        render: ({ puck: _, id, _style, editMode: _mode, ...props }: any) => {
            const classes = (extra: string) => `blk blk-${type.key} ${extra} ${classNames(_style ?? {})}`;

            // What holds other blocks is laid out here, with places to drop into; the rest the server draws.
            if (type.key === 'columns') {
                return (
                    <div className={classes('columns-' + props.count)}><div className="in"><div className="grid">
                        {type.slots.slice(0, Number(props.count) || 2).map((slot) => { const Slot = props[slot]; // Called, not drawn as an element: it is a new function each time, which would rebuild what is inside and lose the cursor.
                        return <div key={slot} className="col">{Slot({ minEmptyHeight: 80 })}</div>; })}
                    </div></div></div>
                );
            }

            if (type.slots.length) {
                const Slot = props[type.slots[0]];

                return <div className={classes('')}><div className="in">{Slot({ minEmptyHeight: 80 })}</div></div>;
            }

            return <ServerBlock id={id} label={type.label} block={{ id: 'preview-block', type: type.key, style: _style ?? {}, props: Object.fromEntries(type.fields.map((f) => [f.name, props[f.name]])) }} />;
        },
    }]));

    const categories = Object.fromEntries([...new Set(types.map((type) => type.group))].map((group) => [group, { title: group, components: types.filter((type) => type.group === group).map((type) => type.key) }]));

    return { components, categories, root: { fields: {}, render: ({ children }: any) => <Around className={Around === 'main' ? 'blocks' : undefined}>{children}</Around> } } as Config;
}

/** Puts our styles inside the preview, which is a page of its own. */
function PreviewStyles({ styles, document: inside, children }: { styles: string; document?: Document; children: React.ReactNode }) {
    const extra = `<style>${puckStyles}</style>${styles}<style>${inlineStyles} .builder-empty { margin: .5rem 1.25rem; padding: 1.5rem; border: 2px dashed var(--color-line); border-radius: 8px; text-align: center; color: var(--color-muted); } main.blocks { min-height: 60vh; padding-bottom: 6rem; }
header > [class*="DropZone"] { width: 100%; min-height: 4rem; }
header [class*="DropZone"] { display: flex; flex-wrap: wrap; gap: var(--space-3); align-items: center; width: 100%; }
header .a-center [class*="DropZone"] { justify-content: center; }
header .a-center [class*="DropZone"] > div:has(.name), header .a-center [class*="DropZone"] > div:has(.menu) { flex: 0 1 auto; margin-inline-end: 0; }
header [class*="DropZone"] > div:has(.blk-section) { flex: 1 0 100%; }
header [class*="DropZone"] > div:has(.menu) { flex: 1 1 0; }
header [class*="DropZone"] > div:has(.name) { margin-inline-end: auto; }
header [class*="DropZone"] > .blk { flex: 1 0 100%; }
footer > [class*="DropZone"] { min-height: 4rem; }
header .menu > ul { flex-wrap: nowrap; overflow: hidden; justify-content: flex-start; }
header .builder-empty { margin: 0; padding: .2rem .5rem; font-size: .75rem; white-space: nowrap; }</style>`;

    useEffect(() => {
        if (!inside) return;
        const holder = inside.createElement('template');
        holder.innerHTML = extra;
        const added = [...holder.content.children];
        inside.head.append(...added);
        // Light or dark as the admin is, so both can be looked at.
        inside.documentElement.style.colorScheme = document.documentElement.classList.contains('dark') ? 'dark' : 'light';

        return () => added.forEach((node) => node.remove());
    }, [inside, styles]);

    return <>{children}</>;
}

export default function Builder({ title, path, view, published, drafted, blocks, blockTypes, forms, styles, library, back: leaveTo, template }: Props) {
    const { words } = usePage<Shared>().props;
    setWords(words);
    const start = useMemo<Data>(() => ({ content: toEditor(blocks, blockTypes), root: { props: {} } }), []);
    const config = useMemo(() => makeConfig(blockTypes, template), []);
    const [content, setContent] = useState<Item[]>(start.content);
    const [saved, setSaved] = useState(() => JSON.stringify(fromEditor(start.content, blockTypes)));
    // Where to go, held while we ask about what is not saved.
    const [leaving, setLeaving] = useState<(() => void) | null>(null);
    const [busy, setBusy] = useState(false);
    const now = JSON.stringify(fromEditor(content, blockTypes));
    const changed = now !== saved;

    const [discarding, setDiscarding] = useState(false);
    useUnsavedWarning(changed);
    // The editor takes its blocks only when it is made, so bringing some back makes it again.
    const [round, setRound] = useState(0);
    const restore = (kept: string) => {
        start.content = toEditor(JSON.parse(kept), blockTypes);
        setContent(start.content);
        setRound((n) => n + 1);
    };
    const save = (publish: boolean) => {
        setBusy(true);
        router.put(`${path}/blocks`, { blocks: JSON.parse(now), publish }, {
            preserveScroll: true, preserveState: true,
            onSuccess: () => setSaved(now),
            onError: (errors) => import('sonner').then(({ toast }) => toast.error(Object.values(errors)[0])),
            onFinish: () => setBusy(false),
        });
    };
    const back = () => router.visit(leaveTo ?? `${path}/edit`);

    const go = (to: () => void) => (changed ? setLeaving(() => to) : to());

    const wording = useMemo(() => dictionary(), []);
    const top = { library, types: blockTypes, styles, published, drafted, preview: `${path}/preview`, template, discard: () => setDiscarding(true), view, changed, busy, save, back: () => go(back), admin: () => go(() => router.visit('/admin')) };

    return (
        <Top.Provider value={top}>
        <Forms.Provider value={forms}>
            <Head title={title} />
            <div className="builder relative">
                {content.length === 0 && <p className="bg-card text-muted-foreground pointer-events-none absolute start-1/2 top-1/2 z-10 w-72 -translate-x-1/2 rounded-lg border p-4 text-center text-sm shadow-sm">{__('This page is empty. Press Add a block above, or drag one from the left. Layouts gives you a ready-made page.')}</p>}
                <Puck
                    key={round}
                    config={config}
                    data={start as any}
                    onChange={(data: any) => setContent(data.content)}
                    headerTitle={title}
                    height="100dvh"
                    iframe={{ enabled: true, syncHostStyles: false }}
                    viewports={[
                        { width: 390, height: 'auto', label: __('Phone'), icon: <Smartphone size={16} /> },
                        { width: 768, height: 'auto', label: __('Tablet'), icon: <Tablet size={16} /> },
                        { width: 1280, height: 'auto', label: __('Computer'), icon: <Monitor size={16} /> },
                    ]}
                    ui={{ viewports: { current: { width: window.innerWidth < 768 ? 390 : 1280, height: 'auto' }, controlsVisible: true, options: [] } } as any}
                    dictionary={wording}
                    overrides={overrides}
                />
            </div>
            <div className="fixed start-1/2 top-16 z-40 w-[min(40rem,90vw)] -translate-x-1/2 empty:hidden [&>div]:bg-background [&>div]:shadow-lg"><Recover data={now} dirty={changed} restore={restore} /></div>
            <Confirm open={leaving !== null} danger title={__('Leave without saving')} question={__('What you changed here is not saved and will be lost.')} onClose={() => setLeaving(null)} onYes={() => { window.dispatchEvent(new Event('unsaved:forget')); leaving?.(); }} />
            <Confirm open={discarding} danger title={__('Discard draft')} question={__('The unpublished changes are thrown away and the page stays as it is now public.')}
                onClose={() => setDiscarding(false)} onYes={() => router.delete(`${path}/draft`, { preserveState: false })} />
            <div className="fixed start-1/2 bottom-3 z-40 w-[min(32rem,90vw)] -translate-x-1/2 empty:hidden"><OthersEditing at={`${path}/builder`} /></div>
            <CompanionButton />
            <Notices />
        </Forms.Provider>
        </Top.Provider>
    );
}

type TopState = { template?: string; library: Library; types: BlockType[]; styles: string; published: boolean; drafted: boolean; preview: string; discard: () => void; view: string | null; changed: boolean; busy: boolean; save: (publish: boolean) => void; back: () => void; admin: () => void };
const Top = createContext<TopState>(null!);

function HeaderActions() {
    const { library, types, published, drafted, preview, discard, view, changed, busy, save, back, admin, template } = useContext(Top);
    const getPuck = useGetPuck();
    const selected = useBuilder((s) => s.selectedItem);
    const [choosing, setChoosing] = useState(false);
    const [keeping, setKeeping] = useState<{ kind: 'block' | 'page'; blocks: Block[] } | null>(null);
    // Added as one change, so one press of undo takes it away again.
    const add = (blocks: Block[], whole: boolean) => {
        const { dispatch, appState } = getPuck();
        dispatch({ type: 'setData', recordHistory: true, data: { ...appState.data, content: [...(library.replace && whole ? [] : appState.data.content), ...toEditor(blocks, types)] } as any });
    };
    const keep = (kind: 'block' | 'page') => {
        const items = (kind === 'block' ? [selected] : getPuck().appState.data.content) as Item[];
        setKeeping({ kind, blocks: fromEditor(items, types) });
    };

    return (
        <>
            {drafted && <span className="text-muted-foreground text-xs">{__('Unpublished draft')}</span>}
            {drafted && <Button type="button" variant="ghost" size="sm" onClick={discard}>{__('Discard draft')}</Button>}
            {/* For those who would rather press than drag. */}
            <AddBlock types={types} saved={library.saved} depth={1} onAdd={(block) => add([block], false)} />
            <Button type="button" variant="ghost" size="sm" onClick={() => setChoosing(true)}>{__('Layouts')}</Button>
            <Button type="button" variant="ghost" size="sm" onClick={() => keep(selected ? 'block' : 'page')}>{selected ? __('Save this block for later') : __('Save as a layout')}</Button>
            <Button type="button" variant="ghost" size="sm" onClick={admin}>{__('Dashboard')}</Button>
            <Button type="button" variant="ghost" size="sm" onClick={back}>{template ? __('Back') : __('Settings and history')}</Button>
            {view && <Button asChild variant="outline" size="sm"><a href={drafted ? preview : view} target="_blank" rel="noopener">{__('View page')}</a></Button>}
            {published ? (
                <>
                    <Button type="button" variant="outline" size="sm" disabled={!changed || busy} onClick={() => save(false)}>{__('Save draft')}</Button>
                    <Button type="button" size="sm" disabled={(!changed && !drafted) || busy} onClick={() => save(true)}>{__('Publish')}</Button>
                </>
            ) : (
                <>
                    <Button type="button" variant="outline" size="sm" disabled={!changed || busy} onClick={() => save(false)}>{__('Save')}</Button>
                    <Button type="button" size="sm" disabled={busy} onClick={() => save(true)}>{__('Publish')}</Button>
                </>
            )}
            {choosing && <LibraryModal library={library} onClose={() => setChoosing(false)} onAdd={add} />}
            {keeping && <KeepModal kind={keeping.kind} blocks={keeping.blocks} onClose={() => setKeeping(null)} />}
        </>
    );
}

function Frame({ children, document: inside }: { children: React.ReactNode; document?: Document }) {
    return <PreviewStyles styles={useContext(Top).styles} document={inside}>{children}</PreviewStyles>;
}

// These stay the same functions for good: a new one would make the editor build its preview again, losing the cursor.
const overrides = { iframe: Frame, headerActions: () => <HeaderActions /> };

/** The editor's own wording, in the reader's language. */
function dictionary() {
    return {
        'header-publish': __('Publish'), 'header-undo': __('Undo'), 'header-redo': __('Redo'),
        'header-toggle-leftsidebar': __('Show or hide the block list'), 'header-toggle-rightsidebar': __('Show or hide the settings'), 'header-toggle-menubar': __('Show or hide the menu'),
        'action-selectparent': __('Select the block around it'), 'action-drag': __('Drag to move'), 'action-duplicate': __('Duplicate'), 'action-delete': __('Remove'),
        'label-page': __('Page'), 'label-component': __('Block'),
        'outline-empty': __('Nothing inside'), 'outline-item-collapse': __('Close'), 'outline-item-expand': __('Open'), 'outline-header-title': __('Outline'),
        'outline-header-collapseall': __('Close all'), 'outline-item-duplicate': __('Duplicate'), 'outline-item-delete': __('Remove'),
        'drawer-category-collapse': __('Close :name', { name: '{title}' }), 'drawer-category-expand': __('Open :name', { name: '{title}' }), 'drawer-category-other': __('Other'),
        'canvas-noconfig': __('This kind of block is not known: :name', { name: '{type}' }), 'field-readonly': __('Cannot be changed'),
        'field-arrayitem-summary': __('Item :number', { number: '{index}' }), 'field-arrayitem-duplicate': __('Duplicate'), 'field-arrayitem-delete': __('Remove'),
        'viewport-zoom-in': __('Zoom in'), 'viewport-zoom-out': __('Zoom out'), 'viewport-zoom-auto': __(':number% (fit)', { number: '{zoom}' }),
        'viewport-toggle-menu': __('Screen size'), 'viewport-switch': __('Show as :name', { name: '{label}' }), 'viewport-switch-default': __('Screen size'),
        'plugin-blocks': __('Blocks'), 'plugin-outline': __('Outline'), 'plugin-fields': __('Settings'), 'plugin-components': __('Blocks'),
        'layout-maximize': __('Make larger'), 'layout-minimize': __('Make smaller'), 'loader-loading': __('Loading'),
    };
}
