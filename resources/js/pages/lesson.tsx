import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Row, Toggle } from '@/components/field';
import { MediaPicker, type Media } from '@/components/media-picker';
import { RichText } from '@/components/rich-text';
import { LanguageTabs, Translated, type Words } from '@/components/translated';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';
import { LeaveGuard } from '@/components/leave-guard';
import { Recover } from '@/components/recover';
import { EditorHeader } from '@/components/editor-header';

type File = Pick<Media, 'id' | 'title' | 'ext'>;
type Props = {
    title: string; id: number | null; course: { id: number; title: string }; view: string | null; machine: boolean;
    parts: string[];
    record: { part: string; minutes: number | string; title: string; body: string; video_url: string; video_id: number | null; audio_id: number | null; files: number[]; published: boolean; translations: Record<string, Words> };
    video: File | null; audio: File | null; documents: File[]; languages: Record<string, string>;
};

export default function LessonEditor({ title, id, course, view, machine, record, video, audio, documents, languages, parts }: Props) {
    const form = useForm(record);
    const [film, setFilm] = useState(video);
    const [sound, setSound] = useState(audio);
    const [papers, setPapers] = useState(documents);
    const [picking, setPicking] = useState<'video' | 'audio' | 'document' | null>(null);
    const [language, setLanguage] = useState('en');
    const words = form.data.translations[language];
    const errors = form.errors as Record<string, string>;

    const save = (event: React.FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onError: (found: object) => { if (Object.keys(found).some((key) => !key.startsWith('translations.'))) setLanguage('en'); } };
        if (id) form.put(`/admin/lessons/${id}`, options);
        else form.post(`/admin/courses/${course.id}/lessons`, options);
    };

    const pick = (file: Media) => {
        if (picking === 'video') { setFilm(file); form.setData('video_id', file.id); }
        if (picking === 'audio') { setSound(file); form.setData('audio_id', file.id); }
        if (picking === 'document' && !form.data.files.includes(file.id)) { setPapers([...papers, file]); form.setData('files', [...form.data.files, file.id]); }
        setPicking(null);
    };

    const one = (label: string, chosen: File | null, choose: () => void, remove: () => void, error: string | undefined, help: string) => (
        <Row label={label} help={help} error={error}>
            <div className="flex flex-wrap items-center gap-3">
                {chosen && <span className="text-sm">{chosen.title} ({chosen.ext})</span>}
                <Button type="button" variant="outline" onClick={choose}>{__('Choose a file')}</Button>
                {chosen && <Button type="button" variant="ghost" onClick={remove}>{__('Remove')}</Button>}
            </div>
        </Row>
    );

    return (
        <form onSubmit={save} className="grid max-w-3xl gap-4">
            <Head title={title} />
            <LeaveGuard dirty={form.isDirty} />
            <Recover data={form.data} extra={{ film, sound, papers }} dirty={form.isDirty} restore={(data, e) => { form.setData((now) => ({ ...now, ...data })); if (e) { setFilm(e.film); setSound(e.sound); setPapers(e.papers); } }} />
            <EditorHeader title={title} back={{ href: `/admin/courses/${course.id}/edit`, label: __('Back to the course') }} history={id ? `/admin/lessons/${id}/history` : null} view={view} saving={form.processing} />
            <p className="text-muted-foreground text-sm">{course.title}</p>
            <LanguageTabs languages={languages} value={language} onChange={setLanguage} />
            {words && <Translated label={__('Written text')} key={language} language={language} words={words} original={form.data} machine={machine} errors={errors}
                onChange={(change) => form.setData((data) => ({ ...data, translations: { ...data.translations, [language]: { ...data.translations[language], ...change } } }))} />}
            <div className={words ? 'hidden' : 'contents'}>
                <Row label={__('Title')} htmlFor="title" error={errors.title}>
                    <Input id="title" required={!words} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                </Row>
                <Row label={__('Part')} htmlFor="part" help={__('A heading such as “Week 1”. Lessons in a row under the same one are listed together. Leave empty for none.')} error={errors.part}>
                    <Input id="part" list="parts" maxLength={200} value={form.data.part} onChange={(e) => form.setData('part', e.target.value)} />
                    <datalist id="parts">{parts.map((one) => <option key={one} value={one} />)}</datalist>
                </Row>
                <p className="text-muted-foreground text-sm">{__('Add text, video, audio or files, in any combination.')}</p>
                <Row label={__('Written text')} error={errors.body}>
                    <RichText value={form.data.body} onChange={(body) => form.setData('body', body)} />
                </Row>
                <Row label={__('YouTube or Vimeo link')} htmlFor="video_url" error={errors.video_url}>
                    <Input id="video_url" type="url" value={form.data.video_url} onChange={(e) => form.setData('video_url', e.target.value.trim())} />
                </Row>
                {one(__('Video file'), film, () => setPicking('video'), () => { setFilm(null); form.setData('video_id', null); }, errors.video_id, __('MP4 or WebM, up to 20 MB. Put longer videos on YouTube or Vimeo.'))}
                {one(__('Audio file'), sound, () => setPicking('audio'), () => { setSound(null); form.setData('audio_id', null); }, errors.audio_id, __('MP3, up to 20 MB.'))}
                <Row label={__('Documents and resources')} help={__('PDF, Word, Excel, PowerPoint and pictures, up to 20 MB each.')} error={errors.files}>
                    <div className="grid justify-items-start gap-2">
                        {papers.map((paper) => (
                            <span key={paper.id} className="flex items-center gap-2 text-sm">
                                {paper.title} ({paper.ext})
                                <Button type="button" variant="ghost" size="sm" onClick={() => { setPapers(papers.filter((other) => other.id !== paper.id)); form.setData('files', form.data.files.filter((other) => other !== paper.id)); }}>{__('Remove')}</Button>
                            </span>
                        ))}
                        <Button type="button" variant="outline" onClick={() => setPicking('document')}>{__('Add a file')}</Button>
                    </div>
                </Row>
                <Row label={__('Length in minutes')} htmlFor="minutes" help={__('Shown in the list of lessons. Leave empty not to show it.')} error={errors.minutes}>
                    <Input id="minutes" type="number" min={1} max={6000} className="max-w-40" value={form.data.minutes} onChange={(e) => form.setData('minutes', e.target.value)} />
                </Row>
                <Toggle label={__('Published')} help={__('When off, only editors can see it.')} checked={form.data.published} onChange={(value) => form.setData('published', value)} />
            </div>
            {picking && <MediaPicker any onClose={() => setPicking(null)} onPick={pick} />}
        </form>
    );
}
