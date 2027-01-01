import { Head, Link, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { boxed, Row, Toggle } from '@/components/field';
import { QuestionList, type FieldRow } from '@/components/questions';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';
import { LeaveGuard } from '@/components/leave-guard';
import { Recover } from '@/components/recover';

type Route = { field: string; match?: string; value: string; user: number | '' | null; email?: string | null };
type Props = {
    title: string; id: number | null;
    record: {
        name: string; slug: string; fields: FieldRow[]; button: string; thanks: string; notify: number[]; open: boolean; members: boolean; drafts: boolean;
        second: { on: boolean; field: string; subject: string; message: string };
        reply: { on: boolean; field: string; subject: string; message: string };
        routes: Route[];
        group: { id: string; field: string };
        webhook: string;
        also: string;
        payment: { on: boolean; type: string; amount: string; currency: string; description: string; later?: boolean; every?: string | null };
    };
    people: { id: number; name: string }[];
    manager: boolean;
    groups: { id: number; name: string }[];
    secret: string | null;
    currencies: string[];
    paypalReady: boolean;
};

const Section = ({ title, children }: { title: string; children: React.ReactNode }) => (
    <section className="bg-card grid gap-3 rounded-xl border p-4"><h2 className="font-bold">{title}</h2>{children}</section>
);

const slugify = (text: string) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');

export default function FormEditor({ title, id, record, people, manager, groups, secret, currencies, paypalReady }: Props) {
    const form = useForm(record);
    const errors = form.errors as Record<string, string>;
    const setFields = (fields: FieldRow[]) => form.setData('fields', fields);
    const { reply, second, routes, payment } = form.data;
    const emails = form.data.fields.filter((field) => field.type === 'email');
    const setRoute = (index: number, change: Partial<Route>) => form.setData('routes', routes.map((route, at) => (at === index ? { ...route, ...change } : route)));

    const save = (event: React.FormEvent) => {
        event.preventDefault();
        if (id) form.put('/admin/forms/' + id, { preserveScroll: true });
        else form.post('/admin/forms');
    };

    return (
        <form onSubmit={save} className="grid max-w-2xl gap-4">
            <Head title={title} />
            <LeaveGuard dirty={form.isDirty} />
            <Recover data={form.data} dirty={form.isDirty} restore={(data) => form.setData((now) => ({ ...now, ...data }))} />
            <div className="bg-background sticky top-0 z-10 -mx-1 flex flex-wrap items-center gap-2 border-b px-1 py-2">
                <h1 className="me-auto text-2xl font-bold">{title}</h1>
                <Button asChild variant="ghost"><Link href="/admin/forms">{__('All forms')}</Link></Button>
                <Button type="submit" disabled={form.processing}>{__('Save')}</Button>
            </div>
            {Object.keys(errors).length > 0 && <p className="text-destructive text-sm" role="alert">{Object.values(errors)[0]}</p>}
            <Row label={__('Name')} htmlFor="name" error={errors.name}>
                <Input id="name" required maxLength={200} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)}
                    onBlur={() => !form.data.slug && form.setData('slug', slugify(form.data.name))} />
            </Row>
            <Row label={__('Web address')} htmlFor="slug" help={__('To show it, use the form button in the page editor, or link to /form/ followed by this address.')} error={errors.slug}>
                <Input id="slug" required maxLength={100} value={form.data.slug} onChange={(e) => form.setData('slug', e.target.value)} />
            </Row>
            <h2 className="font-bold">{__('Questions')}</h2>
            <QuestionList fields={form.data.fields} least={1} onChange={setFields} priced={payment.on && payment.type === 'count'} />
            <Row label={__('Send button text')} htmlFor="button" error={errors.button}>
                <Input id="button" maxLength={100} placeholder={__('Send')} value={form.data.button} onChange={(e) => form.setData('button', e.target.value)} />
            </Row>
            <Row label={__('Message after sending')} htmlFor="thanks" error={errors.thanks}>
                <textarea id="thanks" className={boxed} rows={2} maxLength={1000} placeholder={__('Thank you. Your message has been sent.')} value={form.data.thanks} onChange={(e) => form.setData('thanks', e.target.value)} />
            </Row>
            <fieldset className="grid gap-2">
                <legend className="mb-2 text-sm font-medium">{__('Who is told (email and app notice)')}</legend>
                {people.map((person) => (
                    <Toggle key={person.id} label={person.name} checked={form.data.notify.includes(person.id)}
                        onChange={(on) => form.setData('notify', on ? [...form.data.notify, person.id] : form.data.notify.filter((other) => other !== person.id))} />
                ))}
            </fieldset>
            {manager && (
                <Row label={__('Also email these addresses')} htmlFor="also" help={__('For people without an account here, one on each line. They receive what was sent.')} error={errors.also}>
                    <textarea id="also" className={boxed} rows={2} maxLength={2000} value={form.data.also} onChange={(e) => form.setData('also', e.target.value)} />
                </Row>
            )}
            <Section title={__('Answer the sender')}>
                <Toggle label={__('Send them an email')} checked={reply.on} onChange={(on) => form.setData('reply', { ...reply, on, field: reply.field || emails[0]?.key || '' })} />
                {reply.on && (
                    <>
                        <Row label={__('To the address given in')} htmlFor="reply-field" error={errors['reply.field']}>
                            <select id="reply-field" className={boxed} required value={reply.field ?? ''} onChange={(e) => form.setData('reply', { ...reply, field: e.target.value })}>
                                <option value="">{__('Choose')}</option>
                                {emails.map((field) => <option key={field.key} value={field.key}>{field.label}</option>)}
                            </select>
                        </Row>
                        <Row label={__('Subject')} htmlFor="reply-subject" error={errors['reply.subject']}>
                            <Input id="reply-subject" required maxLength={200} value={reply.subject} onChange={(e) => form.setData('reply', { ...reply, subject: e.target.value })} />
                        </Row>
                        <Row label={__('Message')} htmlFor="reply-message" error={errors['reply.message']}>
                            <textarea id="reply-message" className={boxed} rows={4} required maxLength={5000} value={reply.message} onChange={(e) => form.setData('reply', { ...reply, message: e.target.value })} />
                        </Row>
                    </>
                )}
            </Section>
            <Section title={__('Write to someone else named on the form')}>
                <Toggle label={__('Send them an email too')} help={__('Such as a pastor or a parent. Put a short question’s key in braces, such as {name}, to name the sender.')} checked={second.on} onChange={(on) => form.setData('second', { ...second, on, field: second.field || emails[1]?.key || emails[0]?.key || '' })} />
                {second.on && (
                    <>
                        <Row label={__('To the address given in')} htmlFor="second-field" error={errors['second.field']}>
                            <select id="second-field" className={boxed} required value={second.field ?? ''} onChange={(e) => form.setData('second', { ...second, field: e.target.value })}>
                                <option value="">{__('Choose')}</option>
                                {emails.map((field) => <option key={field.key} value={field.key}>{field.label}</option>)}
                            </select>
                        </Row>
                        <Row label={__('Subject')} htmlFor="second-subject" error={errors['second.subject']}>
                            <Input id="second-subject" required maxLength={200} value={second.subject} onChange={(e) => form.setData('second', { ...second, subject: e.target.value })} />
                        </Row>
                        <Row label={__('Message')} htmlFor="second-message" error={errors['second.message']}>
                            <textarea id="second-message" className={boxed} rows={4} required maxLength={5000} value={second.message} onChange={(e) => form.setData('second', { ...second, message: e.target.value })} />
                        </Row>
                    </>
                )}
            </Section>
            {manager && (
                <Section title={__('Add the sender to a group')}>
                    <p className="text-muted-foreground text-sm">{__('Each entry gets a button to approve. Someone with no account is then emailed an invitation.')}</p>
                    <Row label={__('Group')} htmlFor="group" help={groups.length ? undefined : __('Make a group under Groups first.')} error={errors['group.id']}>
                        <select id="group" className={boxed} value={form.data.group.id} onChange={(e) => form.setData('group', { id: e.target.value, field: form.data.group.field || emails[0]?.key || '' })}>
                            <option value="">{__('None')}</option>
                            {groups.map((group) => <option key={group.id} value={String(group.id)}>{group.name}</option>)}
                        </select>
                    </Row>
                    {form.data.group.id && (
                        <Row label={__('To the address given in')} htmlFor="group-field" error={errors['group.field']}>
                            <select id="group-field" className={boxed} required value={form.data.group.field} onChange={(e) => form.setData('group', { ...form.data.group, field: e.target.value })}>
                                <option value="">{__('Choose')}</option>
                                {emails.map((field) => <option key={field.key} value={field.key}>{field.label}</option>)}
                            </select>
                        </Row>
                    )}
                </Section>
            )}
            {manager && (
                <Section title={__('Tell others depending on an answer')}>
                    <p className="text-muted-foreground text-sm">{__('Particular answers can also go to particular people or email addresses.')}</p>
                    {routes.map((route, index) => {
                        const asked = form.data.fields.find((field) => field.key === route.field);
                        const choices = asked?.type === 'select' ? asked.options.filter(Boolean).map((option) => [option, option])
                            : asked?.type === 'checkbox' ? [['Yes', __('Yes')], ['No', __('No')]] : null;
                        const byEmail = route.user === null;

                        return (
                            <div key={index} className="flex flex-wrap items-center gap-2 border-b pb-2 last:border-0">
                                <select className={boxed + ' !w-auto max-w-full'} required aria-label={__('Question')} value={route.field} onChange={(e) => setRoute(index, { field: e.target.value, match: 'is', value: '' })}>
                                    <option value="">{__('Question')}</option>
                                    {form.data.fields.map((field) => <option key={field.key} value={field.key}>{field.label}</option>)}
                                </select>
                                {choices ? (
                                    <select className={boxed + ' !w-auto max-w-full'} required aria-label={__('Answer')} value={route.value} onChange={(e) => setRoute(index, { value: e.target.value })}>
                                        <option value="">{__('Answer')}</option>
                                        {choices.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                                    </select>
                                ) : (
                                    <>
                                        <select className={boxed + ' !w-auto'} aria-label={__('How to compare')} value={route.match ?? 'is'} onChange={(e) => setRoute(index, { match: e.target.value })}>
                                            <option value="is">{__('is')}</option>
                                            <option value="contains">{__('contains')}</option>
                                        </select>
                                        <Input className="w-40" required maxLength={200} aria-label={__('Answer')} placeholder={__('Answer')} value={route.value} onChange={(e) => setRoute(index, { value: e.target.value })} />
                                    </>
                                )}
                                <select className={boxed + ' !w-auto max-w-full'} required aria-label={__('Tell')} value={byEmail ? 'email' : (route.user ?? '')}
                                    onChange={(e) => setRoute(index, e.target.value === 'email' ? { user: null, email: '' } : { user: Number(e.target.value), email: null })}>
                                    <option value="">{__('Tell')}</option>
                                    {people.map((person) => <option key={person.id} value={person.id}>{person.name}</option>)}
                                    <option value="email">{__('An email address')}</option>
                                </select>
                                {byEmail && <Input className="w-56" type="email" required maxLength={254} aria-label={__('Email')} placeholder={__('Email')} value={route.email ?? ''} onChange={(e) => setRoute(index, { email: e.target.value })} />}
                                <Button type="button" variant="ghost" size="icon" title={__('Remove')} aria-label={__('Remove')} onClick={() => form.setData('routes', routes.filter((_, at) => at !== index))}><Trash2 /></Button>
                            </div>
                        );
                    })}
                    <div><Button type="button" variant="outline" size="sm" onClick={() => form.setData('routes', [...routes, { field: '', match: 'is', value: '', user: '' }])}>{__('Add a rule')}</Button></div>
                </Section>
            )}
            {manager && (
                <Section title={__('Send to another service')}>
                    <Row label={__('Web address to send each entry to')} htmlFor="webhook" help={__('Leave empty for none. It must start with https://')} error={errors.webhook}>
                        <Input id="webhook" type="url" value={form.data.webhook} onChange={(e) => form.setData('webhook', e.target.value)} />
                    </Row>
                    {secret && <p className="text-muted-foreground text-xs break-all">{__('Signing key:')} {secret}</p>}
                </Section>
            )}
            <Section title={__('Payment')}>
                <Toggle label={__('Take a payment through PayPal')} checked={payment.on} onChange={(on) => form.setData('payment', { ...payment, on })} />
                {payment.on && (
                    <>
                        {!paypalReady && <p className="text-destructive text-sm"><Link className="underline" href="/admin/settings?tab=payments">{__('PayPal is not set up yet. The owner adds the keys under Settings, Payments.')}</Link></p>}
                        <Row label={__('Amount is')} htmlFor="pay-type">
                            <select id="pay-type" className={boxed} value={payment.type} onChange={(e) => form.setData('payment', { ...payment, type: e.target.value })}>
                                <option value="fixed">{__('Set by me')}</option>
                                <option value="choose">{__('Chosen by the sender, such as a donation')}</option>
                                <option value="count">{__('Added up from the numbers asked for')}</option>
                            </select>
                        </Row>
                        <Row label={__('How often')} htmlFor="pay-every" help={__('A repeating payment is taken by PayPal until it is stopped, for memberships, retainers or monthly gifts.')}>
                            <select id="pay-every" className={boxed} value={payment.every ?? ''} onChange={(e) => form.setData('payment', { ...payment, every: e.target.value })}>
                                <option value="">{__('Once')}</option>
                                <option value="month">{__('Every month')}</option>
                                <option value="year">{__('Every year')}</option>
                                <option value="ask">{__('The sender chooses: once, monthly or yearly')}</option>
                            </select>
                        </Row>
                        {payment.type === 'count' && <p className="text-muted-foreground text-sm">{__('Give a question the kind “Number” and a price for each. The total is what the numbers come to.')}</p>}
                        <div className="flex gap-2">
                            {payment.type !== 'count' && <Row label={payment.type === 'choose' ? __('Smallest amount') : __('Amount')} htmlFor="pay-amount" error={errors['payment.amount']}>
                                <Input id="pay-amount" type="number" required min="1" step="0.01" value={payment.amount} onChange={(e) => form.setData('payment', { ...payment, amount: e.target.value })} />
                            </Row>}
                            <Row label={__('Currency')} htmlFor="pay-currency">
                                <select id="pay-currency" className={boxed} value={payment.currency} onChange={(e) => form.setData('payment', { ...payment, currency: e.target.value })}>
                                    {currencies.map((code) => <option key={code}>{code}</option>)}
                                </select>
                            </Row>
                        </div>
                        <Row label={__('What the payment is for')} htmlFor="pay-description" help={__('Shown on PayPal.')}>
                            <Input id="pay-description" maxLength={127} value={payment.description ?? ''} onChange={(e) => form.setData('payment', { ...payment, description: e.target.value })} />
                        </Row>
                        {!payment.every && <Toggle label={__('Also offer paying later')} help={__('Such as at the door. The entry says what is owed.')} checked={!!payment.later} onChange={(later) => form.setData('payment', { ...payment, later })} />}
                        <p className="text-muted-foreground text-sm">{__('With a payment, people are told and the sender answered only once the money arrives.')}</p>
                    </>
                )}
            </Section>
            <Toggle label={__('Only people who are signed in')} checked={form.data.members} onChange={(members) => form.setData('members', members)} />
            {form.data.members && (
                <Toggle label={__('Let them save and finish later')} help={__('For long forms. What they typed is waiting when they come back; files are attached when they send it.')} checked={form.data.drafts} onChange={(drafts) => form.setData('drafts', drafts)} />
            )}
            <Toggle label={__('Open')} help={__('Turning this off removes the form from the site. What was sent is kept.')} checked={form.data.open} onChange={(open) => form.setData('open', open)} />
        </form>
    );
}
