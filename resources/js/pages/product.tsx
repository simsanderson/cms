import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { EditorHeader, publishing } from '@/components/editor-header';
import { slugify } from '@/lib/slug';
import { boxed, Row, Toggle } from '@/components/field';
import { MediaPicker, type Media, Thumb } from '@/components/media-picker';
import { Confirm } from '@/components/modal';
import { RichText } from '@/components/rich-text';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { api } from '@/lib/api';
import { arrayMove } from '@dnd-kit/sortable';
import { Sortable } from '@/components/sortable';
import { LibraryFields } from '@/components/library-fields';
import { __ } from '@/lib/words';
import { LeaveGuard } from '@/components/leave-guard';
import { Recover } from '@/components/recover';

type Words = { title: string; excerpt: string; body: string };
type Variant = { id: number | null; name: string; price: string; sku: string; stock: number | string; weight: number | string; file_id: number | null; digital: boolean };
/** A file as this screen shows it: `open` when anyone with its address can have it. */
type Shown = Pick<Media, 'id' | 'thumb_url' | 'title'> & { open: boolean };

type Props = {
    title: string; id: number | null; source: { name: string; price: string | null; typed: string; was: string; variants: Record<string, string> } | null; currency: string; view: string | null; machine: boolean;
    record: Words & { slug: string; category: string; also: string; kind: string; price: string; was_price: string; sku: string; stock: number | string; image_id: number | null; pictures: number[]; file_id: number | null; published: boolean; taxable: boolean; weight: number | string; media_mail: boolean; ship_class: string; library: boolean; library_months: number | string; audience: string; show_to_all: boolean; variants: Variant[]; translations: Record<string, Words> };
    image: Shown | null; gallery: Shown[]; file: Shown | null; choiceFiles: Record<number, string>; categories: string[]; audiences: { value: string; label: string }[]; languages: Record<string, string>;
};

const shown = (file: Media): Shown => ({ id: file.id, thumb_url: file.thumb_url, title: file.title, open: (file.audience ?? 'all') === 'all' });

export default function ProductEditor({ title, id, currency, view, source, machine, record, image, gallery, file, choiceFiles, categories, audiences, languages }: Props) {
    const form = useForm(record);
    const [picture, setPicture] = useState(image);
    const [more, setMore] = useState(gallery);
    const [download, setDownload] = useState(file);
    const [named, setNamed] = useState<Record<number, string>>(choiceFiles);
    const [choiceAt, setChoiceAt] = useState(0);
    const [picking, setPicking] = useState<'image' | 'gallery' | 'file' | 'choice' | null>(null);
    const [language, setLanguage] = useState('en');
    const [translating, setTranslating] = useState(false);
    const [problem, setProblem] = useState('');
    const [round, setRound] = useState(0);
    const [replacing, setReplacing] = useState(false);
    const words = form.data.translations[language];
    const errors = form.errors as Record<string, string>;
    const variants = form.data.variants;

    const setWords = (change: Partial<Words>, at = language) =>
        form.setData((data) => ({ ...data, translations: { ...data.translations, [at]: { ...data.translations[at], ...change } } }));
    const setVariant = (at: number, change: Partial<Variant>) => form.setData('variants', variants.map((one, i) => (i === at ? { ...one, ...change } : one)));

    const translate = async () => {
        setTranslating(true);
        setProblem('');
        try {
            const done = await api<Partial<Words>>('/admin/pages/translate', { method: 'POST', body: JSON.stringify({ locale: language, title: form.data.title, excerpt: form.data.excerpt, body: form.data.body }) });
            setWords(done);
            setRound((n) => n + 1);
        } catch (error) {
            setProblem((error as Error).message);
        } finally {
            setTranslating(false);
        }
    };

    const pick = (chosen: Media) => {
        if (picking === 'image') { setPicture(shown(chosen)); form.setData('image_id', chosen.id); }
        if (picking === 'file') { setDownload(shown(chosen)); form.setData('file_id', chosen.id); }
        if (picking === 'choice') { setNamed({ ...named, [chosen.id]: chosen.title ?? '' }); setVariant(choiceAt, { file_id: chosen.id }); }
        if (picking === 'gallery' && !form.data.pictures.includes(chosen.id)) { setMore([...more, shown(chosen)]); form.setData('pictures', [...form.data.pictures, chosen.id]); }
        setPicking(null);
    };

    const save = (event: React.FormEvent) => {
        event.preventDefault();
        const publish = publishing(event);
        const options = { preserveScroll: true, onSuccess: () => { if (publish !== undefined) form.setData('published', publish); }, onError: (found: object) => { if (Object.keys(found).some((key) => !key.startsWith('translations.'))) setLanguage('en'); } };
        form.transform((data) => (publish === undefined ? data : { ...data, published: publish }));
        if (id) form.put(`/admin/products/${id}`, options);
        else form.post('/admin/products', options);
    };

    return (
        <form onSubmit={save} className="grid max-w-3xl gap-4">
            <Head title={title} />
            <LeaveGuard dirty={form.isDirty} />
            <Recover data={form.data} extra={{ picture, more, download, named }} dirty={form.isDirty} restore={(data, e) => { form.setData((now) => ({ ...now, ...data })); if (e) { setPicture(e.picture); setMore(e.more); setDownload(e.download); setNamed(e.named); } }} />
            <EditorHeader title={title} back={{ href: '/admin/products', label: __('All products') }} history={id ? `/admin/products/${id}/history` : null} view={view} published={record.published} saving={form.processing} />
            {source && (
                <p className="bg-muted rounded-md p-3 text-sm">
                    {__('Copied from :site. Sending it again replaces the words and pictures here; stock and a price you change stay yours.').replace(':site', source.name)}
                    {source.price && <> {__('Price there: :price').replace(':price', source.price)}</>}
                    {source.price && (form.data.price !== source.typed || form.data.variants.some((one) => one.id && one.id in source.variants && String(one.price) !== source.variants[one.id])) && (
                        <Button type="button" variant="link" className="h-auto p-0 ps-2" onClick={() => form.setData((data) => ({ ...data, price: source.typed, was_price: source.was, variants: data.variants.map((one) => one.id && one.id in source.variants ? { ...one, price: source.variants[one.id] } : one) }))}>{__('Use that price')}</Button>
                    )}
                </p>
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
                    {machine && <div><Button type="button" variant="outline" onClick={() => (words.title || words.excerpt || words.body ? setReplacing(true) : translate())} disabled={translating || !form.data.title}>{translating ? __('Translating…') : __('Translate from the original')}</Button></div>}
                    {problem && <p role="alert" className="text-destructive text-sm">{problem}</p>}
                    <Row label={__('Title')} htmlFor="title-translated" error={errors[`translations.${language}.title`]}>
                        <Input id="title-translated" value={words.title} placeholder={form.data.title} onChange={(e) => setWords({ title: e.target.value })} />
                    </Row>
                    <Row label={__('Summary')} htmlFor="excerpt-translated" error={errors[`translations.${language}.excerpt`]}>
                        <textarea id="excerpt-translated" className={boxed} rows={2} maxLength={500} value={words.excerpt} placeholder={form.data.excerpt} onChange={(e) => setWords({ excerpt: e.target.value })} />
                    </Row>
                    <Row label={__('Description')} error={errors[`translations.${language}.body`]}>
                        <RichText key={`${language}-${round}`} value={words.body} onChange={(body) => setWords({ body }, language)} />
                    </Row>
                </>
            )}
            <div className={words ? 'hidden' : 'contents'}>
                <Row label={__('Title')} htmlFor="title" error={errors.title}>
                    <Input id="title" required={!words} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)}
                        onBlur={() => !form.data.slug && form.setData('slug', slugify(form.data.title))} />
                </Row>
                <Row label={__('Web address')} htmlFor="slug" help={__('Small letters, numbers and dashes.')} error={errors.slug}>
                    <div className="flex items-center gap-1">
                        <span className="text-muted-foreground text-sm">/shop/</span>
                        <Input id="slug" required={!words} value={form.data.slug} onChange={(e) => form.setData('slug', e.target.value)} />
                    </div>
                </Row>
                <Row label={__('Category')} htmlFor="category" help={__('Optional. The shop can show one category at a time.')} error={errors.category}>
                    <Input id="category" list="categories" value={form.data.category} onChange={(e) => form.setData('category', e.target.value)} />
                    <datalist id="categories">{categories.map((one) => <option key={one} value={one} />)}</datalist>
                </Row>
                <Row label={__('Summary')} htmlFor="excerpt" help={__('A line or two for the list in the shop.')} error={errors.excerpt}>
                    <textarea id="excerpt" className={boxed} rows={2} maxLength={500} value={form.data.excerpt} onChange={(e) => form.setData('excerpt', e.target.value)} />
                </Row>
                <Row label={__('Description')} error={errors.body}>
                    <RichText value={form.data.body} onChange={(body) => form.setData('body', body)} />
                </Row>
                <div className="grid items-start gap-4 sm:grid-cols-2">
                    <Row label={__('Price (:currency)', { currency })} htmlFor="price" error={errors.price}>
                        <Input id="price" inputMode="decimal" required={!words} value={form.data.price} onChange={(e) => form.setData('price', e.target.value.trim())} />
                    </Row>
                    <Row label={__('Earlier price')} htmlFor="was_price" help={__('Shown struck through, for a sale.')} error={errors.was_price}>
                        <Input id="was_price" inputMode="decimal" value={form.data.was_price} onChange={(e) => form.setData('was_price', e.target.value.trim())} />
                    </Row>
                    <Row label={__('Item number (SKU)')} htmlFor="sku" error={errors.sku}>
                        <Input id="sku" value={form.data.sku} onChange={(e) => form.setData('sku', e.target.value)} />
                    </Row>
                    <Row label={__('In stock')} htmlFor="stock" help={__('Leave empty for no limit.')} error={errors.stock}>
                        <Input id="stock" type="number" min={0} disabled={variants.length > 0} value={form.data.stock} onChange={(e) => form.setData('stock', e.target.value)} />
                    </Row>
                </div>
                <fieldset className="grid gap-2">
                    <legend className="mb-1 text-sm font-medium">{__('Options (size, colour…)')}</legend>
                    <p className="text-muted-foreground text-sm">{__('Such as sizes or colours. Each can have its own price and stock; an empty price means the one above.')}</p>
                    <Sortable ids={variants.map((_, i) => String(i))} onMove={(from, to) => form.setData('variants', arrayMove(variants, from, to))}>
                        {(i) => { const one = variants[i]; return (
                        <div className="grid gap-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <Input className="min-w-40 flex-1" aria-label={__('Option name')} placeholder={__('Option name')} required={!words} value={one.name} onChange={(e) => setVariant(i, { name: e.target.value })} />
                                <Input className="w-28" inputMode="decimal" aria-label={__('Price (:currency)', { currency })} placeholder={form.data.price || __('Price')} value={one.price} onChange={(e) => setVariant(i, { price: e.target.value.trim() })} />
                                <Input className="w-28" aria-label={__('Item number (SKU)')} placeholder={__('Item number (SKU)')} value={one.sku} onChange={(e) => setVariant(i, { sku: e.target.value })} />
                                <Input className="w-24" type="number" min={0} aria-label={__('In stock')} placeholder={__('In stock')} value={one.stock} onChange={(e) => setVariant(i, { stock: e.target.value })} />
                                {form.data.kind === 'physical' && <Input className="w-24" type="number" min={0} step="any" aria-label={__('Shipping weight (ounces)')} placeholder={__('Ounces')} value={one.weight} onChange={(e) => setVariant(i, { weight: e.target.value })} />}
                                <Button type="button" variant="ghost" size="sm" onClick={() => form.setData('variants', variants.filter((_, at) => at !== i))}>{__('Remove')}</Button>
                            </div>
                            <div className="flex flex-wrap items-center gap-3 text-sm">
                                {one.file_id && <span>{named[one.file_id]}</span>}
                                <Button type="button" variant="ghost" size="sm" onClick={() => { setChoiceAt(i); setPicking('choice'); }}>{__('File for this option')}</Button>
                                {one.file_id && <Button type="button" variant="ghost" size="sm" onClick={() => setVariant(i, { file_id: null })}>{__('Remove the file')}</Button>}
                                <label className="flex items-center gap-2"><input type="checkbox" checked={one.digital} onChange={(e) => setVariant(i, { digital: e.target.checked })} />{__('Nothing to send')}</label>
                            </div>
                            {['name', 'price', 'sku', 'stock', 'weight', 'file_id'].map((key) => errors[`variants.${i}.${key}`]).filter(Boolean).map((message) => <p key={message} className="text-destructive text-sm">{message}</p>)}
                        </div>
                        ); }}
                    </Sortable>
                    <div><Button type="button" variant="outline" size="sm" onClick={() => form.setData('variants', [...variants, { id: null, name: '', price: '', sku: '', stock: '', weight: '', file_id: null, digital: false }])}>{__('Add an option')}</Button></div>
                </fieldset>
                <Row label={__('Also listed under')} htmlFor="also" help={__('Other categories, with commas between them.')} error={errors.also}>
                    <Input id="also" value={form.data.also} onChange={(e) => form.setData('also', e.target.value)} />
                </Row>
                <Row label={__('Type')} htmlFor="kind" error={errors.kind}>
                    <select id="kind" className={boxed} value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)}>
                        <option value="physical">{__('Something to send')}</option>
                        <option value="giftcard">{__('A gift card')}</option>
                        <option value="download">{__('A file to download')}</option>
                    </select>
                </Row>
                {form.data.kind === 'physical' && (
                    <>
                        <Row label={__('Shipping weight (ounces)')} htmlFor="weight" help={__('Needed for USPS prices. A choice with its own weight uses that.')} error={errors.weight}>
                            <Input id="weight" type="number" min={0} step="any" className="max-w-40" value={form.data.weight} onChange={(e) => form.setData('weight', e.target.value)} />
                        </Row>
                        <Toggle label={__('Books and media')} help={__('May go by Media Mail, which USPS allows only for books, recordings and the like.')} checked={form.data.media_mail} onChange={(value) => form.setData('media_mail', value)} />
                        <Input aria-label={__('Shipping class')} placeholder={__('Shipping class, such as Banner')} maxLength={60} value={form.data.ship_class} onChange={(e) => form.setData('ship_class', e.target.value)} />
                    </>
                )}
                {form.data.kind === 'download' && (
                    <Row label={__('The file people get')} error={errors.file_id}>
                        <div className="flex flex-wrap items-center gap-3">
                            {download && <span className="text-sm">{download.title}</span>}
                            <Button type="button" variant="outline" onClick={() => setPicking('file')}>{__('Choose a file')}</Button>
                        </div>
                    </Row>
                )}
                <Row label={__('Main image')} error={errors.image_id}>
                    <div className="flex items-center gap-3">
                        {picture?.thumb_url && <img src={picture.thumb_url} alt={picture.title ?? ''} className="size-20 rounded-md object-cover" />}
                        <Button type="button" variant="outline" onClick={() => setPicking('image')}>{__('Choose image')}</Button>
                        {picture && <Button type="button" variant="ghost" onClick={() => { setPicture(null); form.setData('image_id', null); }}>{__('Remove')}</Button>}
                    </div>
                </Row>
                <Row label={__('More pictures')} error={errors.pictures}>
                    <div className="flex flex-wrap items-center gap-3">
                        {more.map((one) => (
                            <span key={one.id} className="grid w-20 justify-items-center gap-1">
                                <Thumb file={one} />
                                <Button type="button" variant="ghost" size="sm" onClick={() => { setMore(more.filter((other) => other.id !== one.id)); form.setData('pictures', form.data.pictures.filter((other) => other !== one.id)); }}>{__('Remove')}</Button>
                            </span>
                        ))}
                        <Button type="button" variant="outline" onClick={() => setPicking('gallery')}>{__('Add a picture')}</Button>
                    </div>
                </Row>
                <Row label={__('Who can buy it')} htmlFor="audience" help={form.data.show_to_all ? __('Anyone else sees it and its price, but cannot buy it.') : __('Anyone else does not see it in the shop or in search.')} error={errors.audience}>
                    <select id="audience" className={boxed} value={form.data.audience} onChange={(e) => form.setData('audience', e.target.value)}>
                        {audiences.map((choice) => <option key={choice.value} value={choice.value}>{choice.label}</option>)}
                        {!audiences.some((choice) => choice.value === form.data.audience) && <option value={form.data.audience}>{__('a level that was removed')}</option>}
                    </select>
                </Row>
                {form.data.audience !== 'all' && <Toggle label={__('Everyone may see it')} help={__('It shows in the shop for all, and only those chosen above can buy it.')} checked={form.data.show_to_all} onChange={(value) => form.setData('show_to_all', value)} />}
                <Toggle label={__('Taxable')} help={__('Off for things you do not charge sales tax on.')} checked={form.data.taxable} onChange={(value) => form.setData('taxable', value)} />
                <LibraryFields on={form.data.library} months={form.data.library_months} label={__('Months it stays open after they buy')} errors={errors}
                    onChange={(change) => form.setData((data) => ({ ...data, ...change }))} />
                <Toggle label={__('Published')} help={__('Off keeps it out of the shop.')} checked={form.data.published} onChange={(value) => form.setData('published', value)} />
            </div>
            <Confirm open={replacing} title={__('Translate from the original')} question={__('This replaces what is written for this language. Nothing is kept until you save.')}
                onClose={() => setReplacing(false)} onYes={translate} />
            {picking && <MediaPicker any={picking === 'file' || picking === 'choice'} onClose={() => setPicking(null)} onPick={pick} />}
        </form>
    );
}
