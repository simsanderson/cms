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

type Props = {
    title: string; id: number | null; view: string | null; machine: boolean; zones: string[]; forms: { id: number; name: string }[]; staff: { id: number; name: string }[];
    audiences: { value: string; label: string }[]; languages: Record<string, string>; image: Pick<Media, 'id' | 'title' | 'thumb_url'> | null;
    record: Words & {
        slug: string; image_id: number | null; timezone: string; all_day: boolean; start_date: string; start_time: string; end_date: string; end_time: string;
        repeats: string; repeat_until: string; skipped: string; place: string; address: string; online_url: string; audience: string; published: boolean;
        signup: boolean; capacity: number | string; party: number | string; notify: number[]; notify_emails: string; form_id: string; translations: Record<string, Words>;
    };
};

export default function EventEditor({ title, id, view, machine, zones, staff, audiences, languages, image, record, forms }: Props) {
    const form = useForm({ ...record, timezone: record.timezone || Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC' });
    const [still, setStill] = useState(image);
    const [picking, setPicking] = useState(false);
    const [language, setLanguage] = useState('en');
    const words = form.data.translations[language];
    const errors = form.errors as Record<string, string>;

    const save = (event: React.FormEvent) => {
        event.preventDefault();
        const publish = publishing(event);
        const options = { preserveScroll: true, onSuccess: () => { if (publish !== undefined) form.setData('published', publish); }, onError: (found: object) => { if (Object.keys(found).some((key) => !key.startsWith('translations.'))) setLanguage('en'); } };
        form.transform((data) => (publish === undefined ? data : { ...data, published: publish }));
        if (id) form.put(`/admin/events/${id}`, options);
        else form.post('/admin/events', options);
    };

    type Name = 'title' | 'slug' | 'start_date' | 'start_time' | 'end_date' | 'end_time' | 'repeat_until' | 'place' | 'address' | 'online_url' | 'capacity' | 'party';
    const input = (name: Name, label: string, type = 'text', help?: string) => (
        <Row label={label} htmlFor={name} help={help} error={errors[name]}>
            <Input id={name} type={type} value={form.data[name]} onChange={(e) => form.setData(name, e.target.value)} />
        </Row>
    );

    return (
        <form onSubmit={save} className="grid max-w-3xl gap-4">
            <Head title={title} />
            <LeaveGuard dirty={form.isDirty} />
            <Recover data={form.data} extra={{ still }} dirty={form.isDirty} restore={(data, e) => { form.setData((now) => ({ ...now, ...data })); setStill(e?.still ?? null); }} />
            <EditorHeader title={title} back={{ href: '/admin/events', label: __('All events') }} history={id ? `/admin/events/${id}/history` : null} view={view} published={record.published} saving={form.processing} />
            <LanguageTabs languages={languages} value={language} onChange={setLanguage} />
            {words && <Translated key={language} language={language} words={words} original={form.data} summary machine={machine} errors={errors}
                onChange={(change) => form.setData((data) => ({ ...data, translations: { ...data.translations, [language]: { ...data.translations[language], ...change } } }))} />}
            <div className={words ? 'hidden' : 'contents'}>
                {input('title', __('Title'))}
                <Toggle label={__('All day')} checked={form.data.all_day} onChange={(value) => form.setData('all_day', value)} />
                <div className="grid gap-4 sm:grid-cols-2">
                    {input('start_date', __('Starts on'), 'date')}
                    {!form.data.all_day && input('start_time', __('Starts at'), 'time')}
                    {input('end_date', __('Ends on'), 'date', __('Leave empty if it ends the same day.'))}
                    {!form.data.all_day && input('end_time', __('Ends at'), 'time')}
                </div>
                <Row label={__('Time zone')} htmlFor="timezone" error={errors.timezone}>
                    <select id="timezone" className={boxed} value={form.data.timezone} onChange={(e) => form.setData('timezone', e.target.value)}>
                        {[...(zones.includes(form.data.timezone) ? [] : [form.data.timezone]), ...zones].map((zone) => <option key={zone} value={zone}>{zone}</option>)}
                    </select>
                </Row>
                <Row label={__('Repeats')} htmlFor="repeats" error={errors.repeats}>
                    <select id="repeats" className={boxed} value={form.data.repeats} onChange={(e) => form.setData('repeats', e.target.value)}>
                        <option value="">{__('Once')}</option>
                        <option value="weekly">{__('Every week')}</option>
                        <option value="fortnightly">{__('Every two weeks')}</option>
                        <option value="monthly">{__('Every month on the same date')}</option>
                        <option value="monthly_weekday">{__('Every month on the same weekday, such as the second Tuesday')}</option>
                    </select>
                </Row>
                {form.data.repeats && (
                    <>
                        {input('repeat_until', __('Repeats until'), 'date', __('Leave empty to repeat with no end.'))}
                        <Row label={__('Dates it is not held')} htmlFor="skipped" help={__('One date a line, as year-month-day. Those signed up for one are told.')} error={errors.skipped}>
                            <textarea id="skipped" className={boxed} rows={3} value={form.data.skipped} onChange={(e) => form.setData('skipped', e.target.value)} />
                        </Row>
                    </>
                )}
                {input('place', __('Place'))}
                {input('address', __('Address of the place'), 'text', __('A link to a map is made from it.'))}
                {input('online_url', __('Link to join online'), 'url')}
                <Row label={__('Summary')} htmlFor="excerpt" error={errors.excerpt}>
                    <textarea id="excerpt" className={boxed} rows={2} maxLength={500} value={form.data.excerpt} onChange={(e) => form.setData('excerpt', e.target.value)} />
                </Row>
                <Row label={__('Description')} error={errors.body}>
                    <RichText value={form.data.body} onChange={(body) => form.setData('body', body)} />
                </Row>
                <Row label={__('Main image')} error={errors.image_id}>
                    <div className="flex flex-wrap items-center gap-3">
                        {still && <img src={still.thumb_url ?? undefined} alt="" className="h-16 rounded-md border object-cover" />}
                        <Button type="button" variant="outline" onClick={() => setPicking(true)}>{__('Choose image')}</Button>
                        {still && <Button type="button" variant="ghost" onClick={() => { setStill(null); form.setData('image_id', null); }}>{__('Remove')}</Button>}
                    </div>
                </Row>
                <Row label={__('Registration form')} htmlFor="form_id" help={__('Shown on the event’s page until it is over. Make it under Forms; it may ask anything and take payment.')} error={errors.form_id}>
                    <select id="form_id" className={boxed} value={form.data.form_id} onChange={(e) => form.setData('form_id', e.target.value)}>
                        <option value="">{__('None')}</option>
                        {forms.map((one) => <option key={one.id} value={String(one.id)}>{one.name}</option>)}
                    </select>
                </Row>
                <Toggle label={__('People can sign up')} checked={form.data.signup} onChange={(value) => form.setData('signup', value)} />
                {form.data.signup && (
                    <>
                        <div className="grid gap-4 sm:grid-cols-2">
                            {input('capacity', __('Places on each date'), 'number', __('Leave empty for no limit.'))}
                            {input('party', __('Most one person can sign up'), 'number')}
                        </div>
                        <Row label={__('Staff told of each sign-up')} error={errors.notify}>
                            <div className="grid gap-2">
                                {staff.map((one) => (
                                    <Toggle key={one.id} label={one.name} checked={form.data.notify.includes(one.id)}
                                        onChange={(on) => form.setData('notify', on ? [...form.data.notify, one.id] : form.data.notify.filter((other) => other !== one.id))} />
                                ))}
                            </div>
                        </Row>
                        <Row label={__('Also email')} htmlFor="notify_emails" help={__('Addresses of people without an account here, one a line.')} error={errors.notify_emails}>
                            <textarea id="notify_emails" className={boxed} rows={2} value={form.data.notify_emails} onChange={(e) => form.setData('notify_emails', e.target.value)} />
                        </Row>
                    </>
                )}
                <Row label={__('Who can see it')} htmlFor="audience" error={errors.audience}>
                    <select id="audience" className={boxed} value={form.data.audience} onChange={(e) => form.setData('audience', e.target.value)}>
                        {audiences.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                    </select>
                </Row>
                {input('slug', __('Web address'), 'text', __('Small letters, numbers and dashes. Leave it empty to make it from the title.'))}
                <Toggle label={__('Published')} help={__('When off, only editors can see it.')} checked={form.data.published} onChange={(value) => form.setData('published', value)} />
            </div>
            {picking && <MediaPicker onClose={() => setPicking(false)} onPick={(file) => { setStill(file); form.setData('image_id', file.id); setPicking(false); }} />}
        </form>
    );
}
