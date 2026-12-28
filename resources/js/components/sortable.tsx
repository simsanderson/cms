import { DndContext, KeyboardSensor, PointerSensor, closestCenter, useSensor, useSensors } from '@dnd-kit/core';
import { SortableContext, arrayMove, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { router } from '@inertiajs/react';
import { GripVertical } from 'lucide-react';
import { useState } from 'react';
import { dragWords } from '@/lib/dnd';
import { cn } from '@/lib/utils';
import { __ } from '@/lib/words';

/** A list put in order by dragging its handle, with the mouse, a finger or the keyboard. */
export function Sortable({ ids, onMove, children, className }: { ids: string[]; onMove: (from: number, to: number) => void; children: (at: number) => React.ReactNode; className?: string }) {
    const sensors = useSensors(useSensor(PointerSensor), useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }));

    return (
        <DndContext accessibility={dragWords()} sensors={sensors} collisionDetection={closestCenter}
            onDragEnd={({ active, over }) => over && active.id !== over.id && onMove(ids.indexOf(String(active.id)), ids.indexOf(String(over.id)))}>
            <SortableContext items={ids} strategy={verticalListSortingStrategy}>
                <ol className="grid gap-2">{ids.map((id, at) => <Row key={id} id={id} className={className}>{children(at)}</Row>)}</ol>
            </SortableContext>
        </DndContext>
    );
}

function Row({ id, children, className }: { id: string; children: React.ReactNode; className?: string }) {
    const { attributes, listeners, setNodeRef, setActivatorNodeRef, transform, transition, isDragging } = useSortable({ id, attributes: { roleDescription: __('sortable') } });

    return (
        <li ref={setNodeRef} style={{ transform: CSS.Translate.toString(transform), transition }} className={cn('bg-card flex items-start gap-1 rounded-md border p-2', isDragging && 'relative z-10 shadow-lg', className)}>
            <button type="button" ref={setActivatorNodeRef} {...attributes} {...listeners} aria-label={__('Drag to move')} title={__('Drag to move')} className="text-muted-foreground cursor-grab touch-none p-1.5"><GripVertical className="size-4" /></button>
            <div className="min-w-0 flex-1">{children}</div>
        </li>
    );
}

/** For a list kept on the server: it moves at once, and the new order is sent to be kept. */
export function useKeptOrder<T extends { id: number }>(items: T[], url: string): [T[], (from: number, to: number) => void] {
    const [moved, setMoved] = useState<{ of: T[]; to: T[] } | null>(null);
    // Once the server has answered with its own list, that one is shown.
    const shown = moved?.of === items ? moved.to : items;

    return [shown, (from, to) => {
        const next = arrayMove(shown, from, to);
        setMoved({ of: items, to: next });
        router.post(url, { ids: next.map((one) => one.id) }, { preserveScroll: true, preserveState: true, onError: () => setMoved(null) });
    }];
}
