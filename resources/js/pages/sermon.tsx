import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { EditorHeader, publishing } from '@/components/editor-header';
import { boxed, Row, Toggle } from '@/components/field';
import { MediaPicker, type Media } from '@/components/media-picker';
import { RichText } from '@/components/rich-text';
import { LanguageTabs, Translated, type Words } from '@/components/translated';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';
import { LeaveGuard } from '@/components/leave-guard';
import { Recover } from '@/components/recover';

type FileName = 'audio_id' | 'video_id' | 'pdf_id';
type File = Pick<Media, 'id' | 'title' | 'ext'> | null;
type Props = {
    title: string; id: number | null; view: string | null; machine: boolean; book: string | null; languages: Record<string, string>;
    labels: Record<'name' | 'speaker' | 'passage' | 'series' | 'service', string>; shows: Record<'passage' | 'service', boolean>; usualService: boolean;
    known: Record<'speaker' | 'series' | 'service', string[]>; files: Record<FileName, File>; image: Pick<Media, 'id' | 'title' | 'thumb_url'> | null;
    record: Words & {
        slug: string; preached_on: string; speaker: string; passage: string; series: string; service: string; video_url: string; audio_url: string;
        video_id: number | null; audio_id: number | null; pdf_id: number | null; image_id: number | null; published: boolean; translations: Record<string, Words>;
    };
};

export default function SermonEditor({ labels, shows, usualService, title, id, view, machine, book, known, files, image, record, languages }: Props) {
    const form = useForm(record);
    const [chosen, setChosen] = useState(files);
    const [still, setStill] = useState(image);
    const [picking, setPicking] = useState<FileName | 'image_id' | null>(null);
    const [language, setLanguage] = useState('en');
    const words = form.data.translations[language];
    const errors = form.errors as Record<string, string>;

    const save = (event: React.FormEvent) => {
        event.preventDefault();
        const publish = publishing(event);
        const options = { preserveScroll: true, onSuccess: () => { if (publish !== undefined) form.setData('published', publish); }, onError: (found: object) => { if (Object.keys(found).some((key) => !key.startsWith('translations.'))) setLanguage('en'); } };
        form.transform((data) => (publish === undefined ? data : { ...data, published: publish }));
        if (id) form.put(`/admin/sermons/${id}`, options);
        else form.post('/admin/sermons', options);
    };

    type Name = 'title' | 'slug' | 'preached_on' | 'passage' | 'video_url' | 'audio_url';
    const input = (name: Name, label: string, type = 'text', help?: string) => (
        <Row label={label} htmlFor={name} help={help} error={errors[name]}>
            <Input id={name} type={type} value={form.data[name]} onChange={(e) => form.setData(name, e.target.value)} />
        </Row>
    );

    const suggested = (name: 'speaker' | 'series' | 'service', label: string, help?: string) => (
        <Row label={label} htmlFor={name} help={help} error={errors[name]}>
            <Input id={name} list={`${name}-known`} maxLength={120} value={form.data[name]} onChange={(e) => form.setData(name, e.target.value)} />
            <datalist id={`${name}-known`}>{known[name].map((one) => <option key={one} value={one} />)}</datalist>
        </Row>
    );

    const file = (name: FileName, label: string, help: string) => (
        <Row label={label} help={help} error={errors[name]}>
            <div className="flex flex-wrap items-center gap-3">
                {chosen[name] && <span className="text-sm">{chosen[name].title} ({chosen[name].ext})</span>}
                <Button type="button" variant="outline" onClick={() => setPicking(name)}>{__('Choose a file')}</Button>
                {chosen[name] && <Button type="button" variant="ghost" onClick={() => { setChosen({ ...chosen, [name]: null }); form.setData(name, null); }}>{__('Remove')}</Button>}
            </div>
        </Row>
    );

    return (
        <form onSubmit={save} className="grid max-w-3xl gap-4">
            <Head title={title} />
            <LeaveGuard dirty={form.isDirty} />
            <Recover data={form.data} extra={{ chosen, still }} dirty={form.isDirty} restore={(data, e) => { form.setData((now) => ({ ...now, ...data })); if (e) { setChosen(e.chosen); setStill(e.still); } }} />
            <EditorHeader title={title} back={{ href: '/admin/sermons', label: __('Back to the list') }} view={view} published={record.published} saving={form.processing} />
            <LanguageTabs languages={languages} value={language} onChange={setLanguage} />
            {words && <Translated key={language} language={language} words={words} original={form.data} summary machine={machine} errors={errors}
                onChange={(change) => form.setData((data) => ({ ...data, translations: { ...data.translations, [language]: { ...data.translations[language], ...change } } }))} />}
            <div className={words ? 'hidden' : 'contents'}>
                {input('title', __('Title'))}
                <div className="grid gap-4 sm:grid-cols-2">
                    {input('preached_on', __('Date'), 'date')}
                    {suggested('speaker', labels.speaker)}
                    {shows.passage && input('passage', labels.passage, 'text', book ? __('Filed under :book.', { book }) : __('Start with the book’s name, such as John 3:16, so people can filter by book.'))}
                    {suggested('series', labels.series)}
                    {shows.service && suggested('service', labels.service, usualService ? __('Such as Sunday morning.') : undefined)}
                </div>
                <Row label={__('Summary')} htmlFor="excerpt" error={errors.excerpt}>
                    <textarea id="excerpt" className={boxed} rows={2} maxLength={500} value={form.data.excerpt} onChange={(e) => form.setData('excerpt', e.target.value)} />
                </Row>
                {file('audio_id', __('Sound file'), __('MP3, up to 20 MB.'))}
                {input('audio_url', __('Or a link to the sound file'), 'url', __('For a recording kept elsewhere, such as a longer one. The address of the MP3 itself.'))}
                {input('video_url', __('YouTube or Vimeo link'), 'url')}
                {file('video_id', __('Video file'), __('MP4 or WebM, up to 20 MB.'))}
                {file('pdf_id', __('PDF'), __('Notes or the whole message. It is shown on the page, with a link to download it.'))}
                <Row label={__('Description')} error={errors.body}>
                    <RichText value={form.data.body} onChange={(body) => form.setData('body', body)} />
                </Row>
                <Row label={__('Main image')} error={errors.image_id}>
                    <div className="flex flex-wrap items-center gap-3">
                        {still && <img src={still.thumb_url ?? undefined} alt="" className="h-16 rounded-md border object-cover" />}
                        <Button type="button" variant="outline" onClick={() => setPicking('image_id')}>{__('Choose image')}</Button>
                        {still && <Button type="button" variant="ghost" onClick={() => { setStill(null); form.setData('image_id', null); }}>{__('Remove')}</Button>}
                    </div>
                </Row>
                {input('slug', __('Web address'), 'text', __('Small letters, numbers and dashes. Leave it empty to make it from the title.'))}
                <Toggle label={__('Published')} help={__('When off, only editors can see it.')} checked={form.data.published} onChange={(value) => form.setData('published', value)} />
            </div>
            {picking && <MediaPicker any={picking !== 'image_id'} onClose={() => setPicking(null)} onPick={(picked) => {
                if (picking === 'image_id') setStill(picked);
                else setChosen({ ...chosen, [picking]: picked });
                form.setData(picking, picked.id);
                setPicking(null);
            }} />}
        </form>
    );
}
