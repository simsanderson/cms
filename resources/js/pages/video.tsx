import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { boxed, Row, Toggle } from '@/components/field';
import { MediaPicker, type Media } from '@/components/media-picker';
import { RichText } from '@/components/rich-text';
import { LanguageTabs, Translated, type Words } from '@/components/translated';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';
import { LeaveGuard } from '@/components/leave-guard';

type Props = {
    title: string; id: number | null; view: string | null; machine: boolean; topics: string[]; speakers: string[];
    lessons: { id: number; label: string }[];
    record: { title: string; slug: string; body: string; speaker: string; topic: string; video_url: string; video_id: number | null; lesson_id: number | null; image_id: number | null; published: boolean; translations: Record<string, Words> };
    video: Pick<Media, 'id' | 'title' | 'ext'> | null; image: Pick<Media, 'id' | 'title' | 'thumb_url'> | null; languages: Record<string, string>;
};

export default function VideoEditor({ title, id, view, machine, topics, speakers, record, video, image, languages, lessons }: Props) {
    const form = useForm(record);
    const [film, setFilm] = useState(video);
    const [still, setStill] = useState(image);
    const lesson = lessons.find((one) => one.id === form.data.lesson_id);
    const [picking, setPicking] = useState<'video' | 'image' | null>(null);
    const [language, setLanguage] = useState('en');
    const words = form.data.translations[language];
    const errors = form.errors as Record<string, string>;

    const save = (event: React.FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onError: (found: object) => { if (Object.keys(found).some((key) => !key.startsWith('translations.'))) setLanguage('en'); } };
        if (id) form.put(`/admin/videos/${id}`, options);
        else form.post('/admin/videos', options);
    };

    const suggested = (name: 'topic' | 'speaker', label: string, known: string[], help?: string) => (
        <Row label={label} htmlFor={name} help={help} error={errors[name]}>
            <Input id={name} list={`${name}-known`} maxLength={120} value={form.data[name]} onChange={(e) => form.setData(name, e.target.value)} />
            <datalist id={`${name}-known`}>{known.map((one) => <option key={one} value={one} />)}</datalist>
        </Row>
    );

    return (
        <form onSubmit={save} className="grid max-w-3xl gap-4">
            <Head title={title} />
            <LeaveGuard dirty={form.isDirty} />
            <div className="bg-background sticky top-0 z-10 -mx-1 flex flex-wrap items-center gap-2 border-b px-1 py-2">
                <h1 className="me-auto text-2xl font-bold">{title}</h1>
                <Button asChild variant="ghost"><Link href="/admin/videos">{__('All videos')}</Link></Button>
                {view && <Button asChild variant="outline"><a href={view} target="_blank" rel="noreferrer">{__('View')}</a></Button>}
                <Button type="submit" disabled={form.processing}>{__('Save')}</Button>
            </div>
            <LanguageTabs languages={languages} value={language} onChange={setLanguage} />
            {words && <Translated key={language} language={language} words={words} original={form.data} machine={machine} errors={errors}
                onChange={(change) => form.setData((data) => ({ ...data, translations: { ...data.translations, [language]: { ...data.translations[language], ...change } } }))} />}
            <div className={words ? 'hidden' : 'contents'}>
                <Row label={__('Title')} htmlFor="title" error={errors.title}>
                    <Input id="title" required={!words} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                </Row>
                <Row label={__('Web address')} htmlFor="slug" help={__('Small letters, numbers and dashes. Leave it empty to make it from the title.')} error={errors.slug}>
                    <Input id="slug" value={form.data.slug} onChange={(e) => form.setData('slug', e.target.value)} />
                </Row>
                {suggested('topic', __('Topic'), topics, __('Videos are grouped by topic on the site.'))}
                {suggested('speaker', __('Speaker'), speakers)}
                <Row label={__('Lesson video')} htmlFor="lesson_id" help={__('Plays that lesson\'s video. Change it in the lesson and it changes here too.')} error={errors.lesson_id}>
                    <select id="lesson_id" className={boxed} value={form.data.lesson_id ?? ''} onChange={(e) => form.setData('lesson_id', e.target.value ? Number(e.target.value) : null)}>
                        <option value="">{__('None: this video is only in the library')}</option>
                        {lessons.map((one) => <option key={one.id} value={one.id}>{one.label}</option>)}
                    </select>
                    {lesson && <Link className="text-sm underline" href={`/admin/lessons/${lesson.id}/edit`}>{__('Edit the lesson')}</Link>}
                </Row>
                {!form.data.lesson_id && <>
                <Row label={__('YouTube or Vimeo link')} htmlFor="video_url" error={errors.video_url}>
                    <Input id="video_url" type="url" value={form.data.video_url} onChange={(e) => form.setData('video_url', e.target.value.trim())} />
                </Row>
                <Row label={__('Video file')} help={__('MP4 or WebM, up to 20 MB. It is taken out of public view, so only those with the library can play it.')} error={errors.video_id}>
                    <div className="flex flex-wrap items-center gap-3">
                        {film && <span className="text-sm">{film.title} ({film.ext})</span>}
                        <Button type="button" variant="outline" onClick={() => setPicking('video')}>{__('Choose a file')}</Button>
                        {film && <Button type="button" variant="ghost" onClick={() => { setFilm(null); form.setData('video_id', null); }}>{__('Remove')}</Button>}
                    </div>
                </Row>
                </>}
                <Row label={__('Still picture')} error={errors.image_id}>
                    <div className="flex flex-wrap items-center gap-3">
                        {still && <img src={still.thumb_url ?? undefined} alt="" className="h-16 rounded-md border object-cover" />}
                        <Button type="button" variant="outline" onClick={() => setPicking('image')}>{__('Choose image')}</Button>
                        {still && <Button type="button" variant="ghost" onClick={() => { setStill(null); form.setData('image_id', null); }}>{__('Remove')}</Button>}
                    </div>
                </Row>
                <Row label={__('Description')} error={errors.body}>
                    <RichText value={form.data.body} onChange={(body) => form.setData('body', body)} />
                </Row>
                <Toggle label={__('Published')} help={__('When off, only editors can see it.')} checked={form.data.published} onChange={(value) => form.setData('published', value)} />
            </div>
            {picking && <MediaPicker any={picking === 'video'} onClose={() => setPicking(null)} onPick={(file) => {
                if (picking === 'video') { setFilm(file); form.setData('video_id', file.id); }
                else { setStill(file); form.setData('image_id', file.id); }
                setPicking(null);
            }} />}
        </form>
    );
}
