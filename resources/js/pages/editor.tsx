import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { EditorHeader, publishing } from '@/components/editor-header';
import { slugify } from '@/lib/slug';
import { BlockList } from '@/components/block-editor';
import { type Design, type DesignField, DesignFields } from '@/components/design-fields';
import { DesignPreview, layer } from '@/components/design-preview';
import { boxed, Row, Toggle } from '@/components/field';
import { type Library, LibraryModal } from '@/components/library';
import { MediaPicker, type Media } from '@/components/media-picker';
import { Confirm, Modal } from '@/components/modal';
import { RichText } from '@/components/rich-text';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { api } from '@/lib/api';
import { type Block, type BlockType, newId, wording } from '@/lib/blocks';
import { __ } from '@/lib/words';
import { LeaveGuard } from '@/components/leave-guard';
import { Recover } from '@/components/recover';

type Words = { title: string; excerpt: string; body: string; blocks: Record<string, string>; current: boolean };

type Props = {
    title: string; path: string; prefix: string; kind: 'page' | 'post'; id: number | null;
    record: { title: string; slug: string; body: string; blocks: Block[] | null; excerpt: string; search_title: string; search_description: string; section_id: string; byline_id: string; published_at: string; publish_at: string; published: boolean; is_home: boolean; image_id: number | null; audience: string; design: Design; design_later: boolean; translations: Record<string, Words> };
    designFields: DesignField[];
    designInherited: Design;
    audiences: { value: string; label: string }[]; languages: Record<string, string>;
    behind: string[];
    sections: { id: number; name: string }[];
    bylines: { id: number; name: string }[];
    machine: boolean;
    image: Pick<Media, 'id' | 'thumb_url' | 'title'> | null;
    view: string | null;
    forms: { name: string; slug: string }[];
    blockTypes: BlockType[];
    library: Library;
    drafted: boolean;
    history: { id: number; when: string; who: string | null }[];
};

/** A moment as the datetime box wants it: in the person's own time. */
const local = (value: string) => value ? new Date(new Date(value).getTime() - new Date(value).getTimezoneOffset() * 60000).toISOString().slice(0, 16) : '';

export default function Editor({ title, path, prefix, kind, id, record, image, view, forms, languages, behind, machine, audiences, blockTypes, library, drafted, history, designFields, designInherited, sections, bylines }: Props) {
    const [looking, setLooking] = useState(false);
    const [designing, setDesigning] = useState(false);
    const [restoring, setRestoring] = useState<number | null>(null);
    const [choosing, setChoosing] = useState(false);
    const form = useForm(record);
    const [picked, setPicked] = useState(image);
    const [picking, setPicking] = useState(false);
    // 'en' is the original; the rest are its translations.
    const [language, setLanguage] = useState('en');
    const [translating, setTranslating] = useState(false);
    const [problem, setProblem] = useState('');
    // The writing box reads its words only when it is made, so a machine translation makes it again.
    const [round, setRound] = useState(0);
    const [replacing, setReplacing] = useState(false);
    const words = form.data.translations[language];
    const blocks = form.data.blocks;
    const texts = blocks ? wording(blocks, blockTypes) : [];
    const [unblocking, setUnblocking] = useState(false);
    const errors = form.errors as Record<string, string>;

    const setWords = (change: Partial<Words>, at = language) =>
        form.setData((data) => ({ ...data, translations: { ...data.translations, [at]: { ...data.translations[at], ...change } } }));

    // What was written stays, as one block of text, with its translations.
    const asBlocks = (data: typeof record): typeof record => {
        const id = newId();

        return {
            ...data, body: '',
            blocks: data.body ? [{ id, type: 'text', props: { html: data.body }, style: {} }] : [],
            translations: Object.fromEntries(Object.entries(data.translations).map(([code, one]) => [code, { ...one, body: '', blocks: one.body ? { [`${id}.html`]: one.body } : {} }])),
        };
    };
    const useBlocks = () => form.setData((data) => asBlocks(data));

    // A new one built with blocks is saved first, then opened in the page builder.
    const [building, setBuilding] = useState(false);
    useEffect(() => {
        if (building && id && !form.isDirty) router.visit(`${path}/${id}/builder`);
    }, [building, id, form.isDirty]);

    // Only the text blocks can go back into the writing box.
    const useWriting = () => {
        const written = (list: Block[], code?: string): string => list.map((block) => block.type === 'text'
            ? (code ? form.data.translations[code].blocks[`${block.id}.html`] ?? block.props.html : block.props.html)
            : Object.values(block.slots ?? {}).map((inside) => written(inside, code)).join('')).join('');
        form.setData((data) => ({
            ...data, blocks: null, body: written(data.blocks ?? []),
            translations: Object.fromEntries(Object.entries(data.translations).map(([code, one]) => [code, { ...one, body: Object.keys(one.blocks).length ? written(data.blocks ?? [], code) : '', blocks: {} }])),
        }));
        setRound((n) => n + 1);
    };

    const translate = async () => {
        setTranslating(true);
        setProblem('');
        try {
            const done = await api<Partial<Words>>(`${path}/translate`, {
                method: 'POST', body: JSON.stringify({ locale: language, title: form.data.title, excerpt: form.data.excerpt, body: form.data.body, blocks: Object.fromEntries(texts.map((one) => [one.path, one.value])) }),
            });
            setWords(done);
            setRound((n) => n + 1);
        } catch (error) {
            setProblem((error as Error).message);
        } finally {
            setTranslating(false);
        }
    };

    const save = (event: React.FormEvent) => {
        event.preventDefault();
        // What is wrong with the original is shown beside it.
        // "Up to date" was said about this save only.
        const unticked = () => form.setData((data) => ({ ...data, translations: Object.fromEntries(Object.entries(data.translations).map(([code, one]) => [code, { ...one, current: false }])) }));
        const publish = publishing(event);
        const build = !id && (event.nativeEvent as SubmitEvent).submitter?.dataset.build !== undefined;
        const options = {
            preserveScroll: true,
            onSuccess: () => { unticked(); if (publish !== undefined) form.setData('published', publish); if (build) setBuilding(true); },
            onError: (found: object) => { if (Object.keys(found).some((key) => !key.startsWith('translations.'))) setLanguage('en'); },
        };
        form.transform((data) => {
            const sent = build && !data.blocks ? asBlocks(data) : data;

            // Posts have their own date; only a page waits with this one.
            const { publish_at, ...rest } = sent;
            const page = kind === 'page' ? { ...rest, publish_at } : rest;

            return publish === undefined ? page : { ...page, published: publish } as typeof sent;
        });
        if (id) form.put(`${path}/${id}`, options);
        else form.post(path, options);
    };

    return (
        <form onSubmit={save} className="grid max-w-3xl gap-4">
            <Head title={title} />
            <LeaveGuard dirty={form.isDirty} />
            <Recover data={form.data} extra={{ picked }} dirty={form.isDirty} restore={(data, e) => { form.setData((now) => ({ ...now, ...data })); setPicked(e?.picked ?? null); setRound((n) => n + 1); }} />
            <EditorHeader title={title} back={{ href: path, label: kind === 'page' ? __('All pages') : __('All posts') }} view={view} saving={form.processing}
                published={record.published} scheduled={kind === 'post' ? record.published_at !== '' && new Date(record.published_at) > new Date() : !record.published && !!record.publish_at}>
                {history.length > 0 && <Button type="button" variant="ghost" onClick={() => setLooking(true)}>{__('History')}</Button>}
                {history.length > 1 && <Button asChild variant="ghost"><Link href={`${path}/${id}/history`}>{__('What changed')}</Link></Button>}
            </EditorHeader>
            {!id && !blocks && (
                <div className="flex flex-wrap gap-2" role="group" aria-label={__('How to make it')}>
                    <Button type="button" size="sm" aria-pressed="true">{__('Write it')}</Button>
                    <Button type="submit" size="sm" variant="outline" data-build="" disabled={form.processing}>{__('Build it with blocks')}</Button>
                    <p className="text-muted-foreground w-full text-xs">{__('Building with blocks saves it as it is and opens the page builder.')}</p>
                </div>
            )}
            {drafted && (
                <div className="border-input flex flex-wrap items-center gap-2 rounded-md border p-3 text-sm">
                    <p className="me-auto">{__('The page builder has changes that are not published. What you see here is the public page; publishing the draft replaces its blocks.')}</p>
                    <Button asChild size="sm"><Link href={`${path}/${id}/builder`}>{__('Open the page builder')}</Link></Button>
                    <Button asChild size="sm" variant="outline"><a href={`${path}/${id}/preview`} target="_blank" rel="noopener">{__('View draft')}</a></Button>
                </div>
            )}
            {Object.keys(languages).length > 0 && (
                <div className="flex flex-wrap gap-1" role="group" aria-label={__('Language')}>
                    {[['en', __('Original')], ...Object.entries(languages)].map(([code, name]) => (
                        <Button key={code} type="button" size="sm" variant={language === code ? 'default' : 'outline'} aria-pressed={language === code}
                            onClick={() => { setLanguage(code); setProblem(''); }}>{name}</Button>
                    ))}
                </div>
            )}
            {words && (
                <>
                    <p className="text-muted-foreground text-sm">{__('What you leave empty is shown as written in the original.')}</p>
                    {behind.includes(language) && (
                        <div className="grid gap-2">
                            <p className="text-sm text-amber-700 dark:text-amber-400">{__('The original has changed since this was translated.')}</p>
                            <Toggle label={__('This translation is up to date')} checked={words.current} onChange={(value) => setWords({ current: value })} />
                        </div>
                    )}
                    {machine && <div><Button type="button" variant="outline" onClick={() => (words.title || words.excerpt || words.body || Object.keys(words.blocks).length ? setReplacing(true) : translate())} disabled={translating || !form.data.title}>{translating ? __('Translating…') : __('Translate from the original')}</Button></div>}
                    {problem && <p role="alert" className="text-destructive text-sm">{problem}</p>}
                    <Row label={__('Title')} htmlFor="title-translated" error={errors[`translations.${language}.title`]}>
                        <Input id="title-translated" value={words.title} placeholder={form.data.title} onChange={(e) => setWords({ title: e.target.value })} />
                    </Row>
                    {kind === 'post' && (
                        <Row label={__('Summary')} htmlFor="excerpt-translated" error={errors[`translations.${language}.excerpt`]}>
                            <textarea id="excerpt-translated" className={boxed} rows={2} maxLength={500} value={words.excerpt} placeholder={form.data.excerpt ?? ''} onChange={(e) => setWords({ excerpt: e.target.value })} />
                        </Row>
                    )}
                    {!blocks && (
                        <Row label={__('Body')} error={errors[`translations.${language}.body`]}>
                            <RichText key={`${language}-${round}`} forms={forms} value={words.body} onChange={(body) => setWords({ body }, language)} />
                        </Row>
                    )}
                    {texts.map((one) => (
                        <Row key={`${language}-${round}-${one.path}`} label={one.label} htmlFor={one.path}>
                            {one.rich ? (
                                <RichText forms={forms} value={words.blocks[one.path] ?? ''} onChange={(text) => setWords({ blocks: { ...words.blocks, [one.path]: text } })} />
                            ) : (
                                <textarea id={one.path} className={boxed} rows={one.value.length > 80 ? 3 : 1} value={words.blocks[one.path] ?? ''} placeholder={one.value}
                                    onChange={(e) => setWords({ blocks: { ...words.blocks, [one.path]: e.target.value } })} />
                            )}
                            {one.rich && <p className="text-muted-foreground text-xs">{one.value.replace(/<[^>]*>/g, ' ').slice(0, 300)}</p>}
                        </Row>
                    ))}
                </>
            )}
            <div className={words ? 'hidden' : 'contents'}>
            <Row label={__('Title')} htmlFor="title" error={form.errors.title}>
                <Input id="title" required={!words} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)}
                    // Suggest an address from the title, never overwriting one already there.
                    onBlur={() => !form.data.slug && form.setData('slug', slugify(form.data.title))} />
            </Row>
            <Row label={__('Web address')} htmlFor="slug" help={__('Small letters, numbers and dashes.')} error={form.errors.slug}>
                <div className="flex items-center gap-1">
                    <span className="text-muted-foreground text-sm">{prefix}</span>
                    <Input id="slug" required={!words} value={form.data.slug} onChange={(e) => form.setData('slug', e.target.value)} />
                </div>
            </Row>
            {kind === 'post' && (
                <Row label={__('Summary')} htmlFor="excerpt" error={form.errors.excerpt}>
                    <textarea id="excerpt" className={boxed} rows={2} maxLength={500} value={form.data.excerpt ?? ''} onChange={(e) => form.setData('excerpt', e.target.value)} />
                </Row>
            )}
            <Row label={__('Main image')} error={form.errors.image_id}>
                <div className="flex items-center gap-3">
                    {picked?.thumb_url && <img src={picked.thumb_url} alt={picked.title ?? ''} className="size-20 rounded-md object-cover" />}
                    <Button type="button" variant="outline" onClick={() => setPicking(true)}>{__('Choose image')}</Button>
                    {picked && <Button type="button" variant="ghost" onClick={() => { setPicked(null); form.setData('image_id', null); }}>{__('Remove')}</Button>}
                </div>
            </Row>
            {blocks ? (
                <div className="grid gap-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="me-auto text-sm font-medium">{__('Blocks')}</span>
                        {id && (form.isDirty
                            ? <span className="text-muted-foreground text-xs">{__('Save to open the page builder.')}</span>
                            : <Button asChild size="sm"><Link href={`${path}/${id}/builder`}>{__('Open the page builder')}</Link></Button>)}
                        <Button type="button" variant="outline" size="sm" onClick={() => setChoosing(true)}>{__('Layouts')}</Button>
                        <Button type="button" variant="ghost" size="sm" onClick={() => setUnblocking(true)}>{__('Use the writing box instead')}</Button>
                    </div>
                    <BlockList types={blockTypes} forms={forms} saved={library.saved} blocks={blocks} onChange={(next) => form.setData('blocks', next)} />
                    {errors.blocks && <p className="text-destructive text-sm">{errors.blocks}</p>}
                </div>
            ) : (
                <Row label={__('Body')} error={form.errors.body}>
                    <RichText key={round} forms={forms} value={form.data.body} onChange={(body) => form.setData('body', body)} />
                    <div><Button type="button" variant="outline" size="sm" onClick={useBlocks}>{__('Use blocks instead')}</Button></div>
                </Row>
            )}
            {kind === 'post' && sections.length > 0 && (
                <Row label={__('Section')} htmlFor="section" error={form.errors.section_id}>
                    <select id="section" className={boxed} value={form.data.section_id} onChange={(e) => form.setData('section_id', e.target.value)}>
                        <option value="">{__('None')}</option>
                        {sections.map((one) => <option key={one.id} value={String(one.id)}>{one.name}</option>)}
                    </select>
                </Row>
            )}
            {kind === 'post' && bylines.length > 0 && (
                <Row label={__('Byline')} htmlFor="byline" error={form.errors.byline_id}>
                    <select id="byline" className={boxed} value={form.data.byline_id} onChange={(e) => form.setData('byline_id', e.target.value)}>
                        <option value="">{__('None')}</option>
                        {bylines.map((one) => <option key={one.id} value={String(one.id)}>{one.name}</option>)}
                    </select>
                </Row>
            )}
            {kind === 'post' && (
                <Row label={__('Publish on')} htmlFor="published_at" help={__('Pick a later time to publish it then.')} error={form.errors.published_at}>
                    <Input id="published_at" type="datetime-local" value={local(form.data.published_at)} onChange={(e) => form.setData('published_at', e.target.value ? new Date(e.target.value).toISOString() : '')} />
                </Row>
            )}
            <Toggle label={__('Published')} help={__('Leave off to keep it as a draft.')} checked={form.data.published} onChange={(value) => form.setData('published', value)} />
            {kind === 'page' && !form.data.published && (
                <Row label={__('Publish on')} htmlFor="publish_at" help={__('Pick a later time to publish it then, or leave empty.')} error={(form.errors as Record<string, string>).publish_at}>
                    <Input id="publish_at" type="datetime-local" value={local(form.data.publish_at)} onChange={(e) => form.setData('publish_at', e.target.value ? new Date(e.target.value).toISOString() : '')} />
                </Row>
            )}
            <Row label={__('Who can read it')} htmlFor="audience" error={form.errors.audience}>
                <select id="audience" className={boxed} value={form.data.audience} onChange={(e) => form.setData('audience', e.target.value)}>
                    {audiences.map((choice) => <option key={choice.value} value={choice.value}>{choice.label}</option>)}
                    {!audiences.some((choice) => choice.value === form.data.audience) && <option value={form.data.audience}>{__('a level that was removed')}</option>}
                </select>
            </Row>
            <details className="border-input rounded-md border p-3" open={errors.search_title || errors.search_description ? true : undefined}>
                <summary className="cursor-pointer text-sm font-medium">{__('Search engines and shared links')}</summary>
                <div className="mt-3 grid gap-4">
                    <div className="bg-muted rounded-md p-3 text-sm">
                        <p className="text-primary truncate font-medium">{form.data.search_title || form.data.title || title}</p>
                        <p className="text-muted-foreground line-clamp-2">{form.data.search_description || form.data.excerpt || __('The first words of the page are used.')}</p>
                    </div>
                    <Row label={__('Title shown in search results')} htmlFor="search_title" help={__('Leave empty to use the title. Up to 70 letters.')} error={errors.search_title}>
                        <Input id="search_title" maxLength={70} value={form.data.search_title} onChange={(e) => form.setData('search_title', e.target.value)} />
                    </Row>
                    <Row label={__('Description shown in search results')} htmlFor="search_description" help={__('One or two sentences, up to 200 letters.')} error={errors.search_description}>
                        <textarea id="search_description" className={boxed} rows={2} maxLength={200} value={form.data.search_description} onChange={(e) => form.setData('search_description', e.target.value)} />
                    </Row>
                </div>
            </details>
            <details className="border-input rounded-md border p-3" open={Object.keys(errors).some((key) => key.startsWith('design.')) || undefined} onToggle={(event) => setDesigning(event.currentTarget.open)}>
                <summary className="cursor-pointer text-sm font-medium">{__('Design of this page')}</summary>
                <div className="mt-3 grid gap-4">
                    <p className="text-muted-foreground text-sm">{__('Only this page. What you leave empty looks like the rest of the site.')}</p>
                    {designing && id && view && <div className="sticky top-2 z-10"><DesignPreview url={record.published ? view : `${path}/${id}/preview`} tokens={layer(designInherited, form.data.design)} /></div>}
                    <DesignFields fields={designFields} inherited={designInherited} value={form.data.design} errors={errors} onChange={(design) => form.setData('design', design)} />
                    {record.published && id && (
                        <>
                            <Toggle label={__('Keep this design as a draft')} help={__('Saving then leaves the public page as it looks now. Turn this off and save to publish it.')}
                                checked={form.data.design_later} onChange={(value) => form.setData('design_later', value)} />
                            {record.design_later && <div><Button asChild size="sm" variant="outline"><a href={`${path}/${id}/preview`} target="_blank" rel="noopener">{__('View draft')}</a></Button></div>}
                        </>
                    )}
                </div>
            </details>
            {kind === 'page' && <Toggle label={__('Use as the home page')} checked={form.data.is_home} onChange={(value) => form.setData('is_home', value)} />}
            </div>
            <Confirm open={replacing} title={__('Translate from the original')} question={__('This replaces what is written for this language. Nothing is kept until you save.')}
                onClose={() => setReplacing(false)} onYes={translate} />
            <Confirm open={unblocking} danger title={__('Use the writing box instead')} question={__('Only the words in text blocks are kept. Other blocks and the layout are lost when you save.')}
                onClose={() => setUnblocking(false)} onYes={useWriting} />
            {choosing && <LibraryModal library={library} onClose={() => setChoosing(false)} onAdd={(added) => form.setData('blocks', [...(blocks ?? []), ...added])} />}
            <Modal open={looking} onClose={() => setLooking(false)} title={__('History')} description={__('Earlier versions, newest first.')}>
                <ul className="grid gap-1">
                    {history.map((one, i) => (
                        <li key={one.id} className="flex flex-wrap items-center gap-2 text-sm">
                            <span className="me-auto">{one.when}{one.who ? ` · ${one.who}` : ''}{i === 0 ? ` · ${__('Current')}` : ''}</span>
                            <Button asChild size="sm" variant="ghost"><a href={`${path}/${id}/history/${one.id}`} target="_blank" rel="noopener">{__('View')}</a></Button>
                            {i > 0 && <Button type="button" size="sm" variant="outline" onClick={() => setRestoring(one.id)}>{__('Bring back')}</Button>}
                        </li>
                    ))}
                </ul>
            </Modal>
            <Confirm open={restoring !== null} title={__('Bring back')} question={__('The words, blocks and design go back to how they were then, at once. What is there now stays in the history. Unsaved changes and drafts are dropped.')}
                onClose={() => setRestoring(null)} onYes={() => router.post(`${path}/${id}/history/${restoring}`, {}, { preserveState: false })} />
            {picking && <MediaPicker onClose={() => setPicking(false)} onPick={(file) => { setPicked(file); form.setData('image_id', file.id); setPicking(false); }} />}
        </form>
    );
}
