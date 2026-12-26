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
type Props = {
    title: string; id: number | null;
    record: { name: string; slug: string; fields: FieldRow[]; button: string; thanks: string; notify: number[]; open: boolean };
    people: { id: number; name: string }[];
};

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

export default function FormEditor({ title, id, record, people }: Props) {
    const form = useForm(record);
    const errors = form.errors as Record<string, string>;
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 4 } }),
        useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
    );
    const setFields = (fields: FieldRow[]) => form.setData('fields', fields);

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
            <Toggle label={__('Open')} help={__('Off takes the form off the site; its entries are kept.')} checked={form.data.open} onChange={(open) => form.setData('open', open)} />
        </form>
    );
}
