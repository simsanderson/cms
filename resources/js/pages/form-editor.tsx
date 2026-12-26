import { DndContext, KeyboardSensor, PointerSensor, closestCenter, useSensor, useSensors, type DragEndEvent } from '@dnd-kit/core';
import { SortableContext, arrayMove, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { Head, Link, useForm } from '@inertiajs/react';
import { GripVertical, Trash2 } from 'lucide-react';
import { boxed, Row, Toggle } from '@/components/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';

type FieldRow = { key: string; label: string; type: string; required: boolean; options: string[] };
type Route = { field: string; match?: string; value: string; user: number | '' | null; email?: string | null };
type Props = {
    title: string; id: number | null;
    record: {
        name: string; slug: string; fields: FieldRow[]; button: string; thanks: string; notify: number[]; open: boolean;
        reply: { on: boolean; field: string; subject: string; message: string };
        routes: Route[];
        webhook: string;
        also: string;
        payment: { on: boolean; type: string; amount: string; currency: string; description: string };
    };
    people: { id: number; name: string }[];
    manager: boolean;
    secret: string | null;
    currencies: string[];
    paypalReady: boolean;
};

const Section = ({ title, children }: { title: string; children: React.ReactNode }) => (
    <section className="bg-card grid gap-3 rounded-xl border p-4"><h2 className="font-bold">{title}</h2>{children}</section>
);

const slugify = (text: string) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');

function Question({ field, onChange, onRemove, only }: { field: FieldRow; onChange: (field: FieldRow) => void; onRemove: () => void; only: boolean }) {
    const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({ id: field.key });
    const types = { text: __('Short answer'), email: __('Email'), tel: __('Phone number'), textarea: __('Long answer'), select: __('List to choose from'), checkbox: __('Tick box') };

    return (
        <li ref={setNodeRef} style={{ transform: CSS.Translate.toString(transform), transition }}
            className={'bg-card grid gap-2 rounded-lg border p-3 ' + (isDragging ? 'relative z-10 shadow-lg' : '')}>
            <div className="flex items-center gap-2">
                <button type="button" className="text-muted-foreground cursor-grab touch-none p-1" aria-label={__('Move :name', { name: field.label })} {...attributes} {...listeners}>
                    <GripVertical className="size-4" />
                </button>
                <Input required maxLength={200} aria-label={__('Question')} placeholder={__('Question')} value={field.label} onChange={(e) => onChange({ ...field, label: e.target.value })} />
                <Button type="button" variant="ghost" size="icon" className="size-8 shrink-0" disabled={only} title={__('Remove')} aria-label={__('Remove')} onClick={onRemove}><Trash2 /></Button>
            </div>
            <div className="flex flex-wrap items-center gap-3">
                <select className={boxed + ' !w-auto'} aria-label={__('Kind of answer')} value={field.type} onChange={(e) => onChange({ ...field, type: e.target.value })}>
                    {Object.entries(types).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                </select>
                <Toggle label={__('Must be filled in')} checked={field.required} onChange={(required) => onChange({ ...field, required })} />
            </div>
            {field.type === 'select' && (
                <textarea className={boxed} rows={3} aria-label={__('Choices, one on each line')} placeholder={__('Choices, one on each line')}
                    value={field.options.join('\n')} onChange={(e) => onChange({ ...field, options: e.target.value.split('\n') })} />
            )}
        </li>
    );
}

export default function FormEditor({ title, id, record, people, manager, secret, currencies, paypalReady }: Props) {
    const form = useForm(record);
    const errors = form.errors as Record<string, string>;
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 4 } }),
        useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
    );
    const setFields = (fields: FieldRow[]) => form.setData('fields', fields);
    const { reply, routes, payment } = form.data;
    const emails = form.data.fields.filter((field) => field.type === 'email');
    const setRoute = (index: number, change: Partial<Route>) => form.setData('routes', routes.map((route, at) => (at === index ? { ...route, ...change } : route)));

    const drop = ({ active, over }: DragEndEvent) => {
        if (!over || active.id === over.id) return;
        const at = (key: unknown) => form.data.fields.findIndex((field) => field.key === key);
        setFields(arrayMove(form.data.fields, at(active.id), at(over.id)));
    };

    const save = (event: React.FormEvent) => {
        event.preventDefault();
        if (id) form.put('/admin/forms/' + id, { preserveScroll: true });
        else form.post('/admin/forms');
    };

    return (
        <form onSubmit={save} className="grid max-w-2xl gap-4">
            <Head title={title} />
            <div className="flex flex-wrap items-center gap-2">
                <h1 className="me-auto text-2xl font-bold">{title}</h1>
                <Button asChild variant="ghost"><Link href="/admin/forms">{__('Back')}</Link></Button>
                <Button type="submit" disabled={form.processing}>{__('Save')}</Button>
            </div>
            {Object.keys(errors).length > 0 && <p className="text-destructive text-sm" role="alert">{Object.values(errors)[0]}</p>}
            <Row label={__('Name')} htmlFor="name" error={errors.name}>
                <Input id="name" required maxLength={200} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)}
                    onBlur={() => !form.data.slug && form.setData('slug', slugify(form.data.name))} />
            </Row>
            <Row label={__('Address')} htmlFor="slug" help={__('Put it on a page with the form button in the editor, or link to /form/ and this address.')} error={errors.slug}>
                <Input id="slug" required maxLength={100} value={form.data.slug} onChange={(e) => form.setData('slug', e.target.value)} />
            </Row>
            <h2 className="font-bold">{__('Questions')}</h2>
            <DndContext sensors={sensors} collisionDetection={closestCenter} onDragEnd={drop}>
                <SortableContext items={form.data.fields.map((field) => field.key)} strategy={verticalListSortingStrategy}>
                    <ul className="grid gap-2">
                        {form.data.fields.map((field) => (
                            <Question key={field.key} field={field} only={form.data.fields.length === 1}
                                onChange={(changed) => setFields(form.data.fields.map((other) => (other.key === field.key ? changed : other)))}
                                onRemove={() => setFields(form.data.fields.filter((other) => other.key !== field.key))} />
                        ))}
                    </ul>
                </SortableContext>
            </DndContext>
            <div>
                <Button type="button" variant="outline" disabled={form.data.fields.length >= 50}
                    onClick={() => setFields([...form.data.fields, { key: 'q' + Date.now().toString(36), label: '', type: 'text', required: false, options: [] }])}>
                    {__('Add question')}
                </Button>
            </div>
            <Row label={__('Words on the send button')} htmlFor="button" error={errors.button}>
                <Input id="button" maxLength={100} placeholder={__('Send')} value={form.data.button} onChange={(e) => form.setData('button', e.target.value)} />
            </Row>
            <Row label={__('Shown after sending')} htmlFor="thanks" error={errors.thanks}>
                <textarea id="thanks" className={boxed} rows={2} maxLength={1000} placeholder={__('Thank you. Your message has been sent.')} value={form.data.thanks} onChange={(e) => form.setData('thanks', e.target.value)} />
            </Row>
            <fieldset className="grid gap-2">
                <legend className="mb-2 text-sm font-medium">{__('Tell these people by email and push')}</legend>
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
            {manager && (
                <Section title={__('Depending on the answer')}>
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
                        {!paypalReady && <p className="text-destructive text-sm">{__('PayPal is not set up yet. The owner adds the keys under Settings, Payments.')}</p>}
                        <Row label={__('Amount is')} htmlFor="pay-type">
                            <select id="pay-type" className={boxed} value={payment.type} onChange={(e) => form.setData('payment', { ...payment, type: e.target.value })}>
                                <option value="fixed">{__('Set by me')}</option>
                                <option value="choose">{__('Chosen by the sender, such as a gift')}</option>
                            </select>
                        </Row>
                        <div className="flex gap-2">
                            <Row label={payment.type === 'choose' ? __('Smallest amount') : __('Amount')} htmlFor="pay-amount" error={errors['payment.amount']}>
                                <Input id="pay-amount" type="number" required min="1" step="0.01" value={payment.amount} onChange={(e) => form.setData('payment', { ...payment, amount: e.target.value })} />
                            </Row>
                            <Row label={__('Currency')} htmlFor="pay-currency">
                                <select id="pay-currency" className={boxed} value={payment.currency} onChange={(e) => form.setData('payment', { ...payment, currency: e.target.value })}>
                                    {currencies.map((code) => <option key={code}>{code}</option>)}
                                </select>
                            </Row>
                        </div>
                        <Row label={__('What the payment is for')} htmlFor="pay-description" help={__('Shown on PayPal.')}>
                            <Input id="pay-description" maxLength={127} value={payment.description ?? ''} onChange={(e) => form.setData('payment', { ...payment, description: e.target.value })} />
                        </Row>
                        <p className="text-muted-foreground text-sm">{__('With a payment, people are told and the sender answered only once the money arrives.')}</p>
                    </>
                )}
            </Section>
            <Toggle label={__('Open')} help={__('Off takes the form off the site; its entries are kept.')} checked={form.data.open} onChange={(open) => form.setData('open', open)} />
        </form>
    );
}
