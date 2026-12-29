import { DndContext, KeyboardSensor, PointerSensor, closestCenter, useSensor, useSensors, type DragEndEvent } from '@dnd-kit/core';
import { SortableContext, arrayMove, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { GripVertical, Trash2 } from 'lucide-react';
import { boxed, Toggle } from '@/components/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dragWords } from '@/lib/dnd';
import { __ } from '@/lib/words';

export type FieldRow = { key: string; label: string; type: string; required: boolean; options: string[]; price?: number | string; width?: string };

function Question({ field, onChange, onRemove, only, priced }: { field: FieldRow; onChange: (field: FieldRow) => void; onRemove: () => void; only: boolean; priced: boolean }) {
    const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({ id: field.key, attributes: { roleDescription: __('sortable') } });
    const types = { text: __('Short answer'), email: __('Email'), tel: __('Phone number'), textarea: __('Long answer'), select: __('List to choose from'), checkbox: __('Tick box'), file: __('File to send'), number: __('Number'), heading: __('Heading') };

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
                {field.type !== 'heading' && (
                    <>
                        <select className={boxed + ' !w-auto'} aria-label={__('Width')} value={field.width ?? 'full'} onChange={(e) => onChange({ ...field, width: e.target.value })}>
                            <option value="full">{__('Full width')}</option>
                            <option value="half">{__('Half')}</option>
                            <option value="third">{__('A third')}</option>
                        </select>
                        <Toggle label={__('Must be filled in')} checked={field.required} onChange={(required) => onChange({ ...field, required })} />
                    </>
                )}
                {priced && field.type === 'number' && (
                    <Input className="w-32" type="number" min={0} step="0.01" aria-label={__('Price for each')} placeholder={__('Price for each')} value={field.price ?? ''} onChange={(e) => onChange({ ...field, price: e.target.value })} />
                )}
            </div>
            {field.type === 'select' && (
                <textarea className={boxed} rows={3} aria-label={__('Choices, one on each line')} placeholder={__('Choices, one on each line')}
                    value={field.options.join('\n')} onChange={(e) => onChange({ ...field, options: e.target.value.split('\n') })} />
            )}
        </li>
    );
}

/** The questions a site writes itself, dragged into order. */
export function QuestionList({ fields, onChange, least = 0, most = 50, priced = false }: { fields: FieldRow[]; onChange: (fields: FieldRow[]) => void; least?: number; most?: number; priced?: boolean }) {
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 4 } }),
        useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
    );

    const drop = ({ active, over }: DragEndEvent) => {
        if (!over || active.id === over.id) return;
        const at = (key: unknown) => fields.findIndex((field) => field.key === key);
        onChange(arrayMove(fields, at(active.id), at(over.id)));
    };

    return (
        <>
            <DndContext accessibility={dragWords()} sensors={sensors} collisionDetection={closestCenter} onDragEnd={drop}>
                <SortableContext items={fields.map((field) => field.key)} strategy={verticalListSortingStrategy}>
                    <ul className="grid gap-2">
                        {fields.map((field) => (
                            <Question key={field.key} field={field} only={fields.length <= least} priced={priced}
                                onChange={(changed) => onChange(fields.map((other) => (other.key === field.key ? changed : other)))}
                                onRemove={() => onChange(fields.filter((other) => other.key !== field.key))} />
                        ))}
                    </ul>
                </SortableContext>
            </DndContext>
            <div>
                <Button type="button" variant="outline" disabled={fields.length >= most}
                    onClick={() => onChange([...fields, { key: 'q' + Date.now().toString(36), label: '', type: 'text', required: false, options: [] }])}>
                    {__('Add question')}
                </Button>
            </div>
        </>
    );
}
