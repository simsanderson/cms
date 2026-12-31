import { closestCenter, DndContext, type DragEndEvent, KeyboardSensor, PointerSensor, useSensor, useSensors } from '@dnd-kit/core';
import { arrayMove, SortableContext, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { Bookmark, ChevronDown, ChevronRight, ChevronUp, Copy, GripVertical, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { BlockFields, type FormChoice, StyleFields } from '@/components/block-fields';
import { KeepModal, type Saved } from '@/components/library';
import { Confirm, Modal } from '@/components/modal';
import { Button } from '@/components/ui/button';
import { type Block, type BlockType, copyBlock, MAX_DEPTH, newBlock, shownSlots, wording } from '@/lib/blocks';
import { dragWords } from '@/lib/dnd';
import { __ } from '@/lib/words';

type Shared = { types: BlockType[]; forms: FormChoice[]; saved: Saved[] };

// How many places deep a block reaches, itself included.
const tall = (block: Block): number => 1 + Math.max(0, ...Object.values(block.slots ?? {}).flat().map(tall));

export function AddBlock({ types, saved, depth, onAdd }: { types: BlockType[]; saved: Saved[]; depth: number; onAdd: (block: Block) => void }) {
    const [open, setOpen] = useState(false);
    // At the deepest place, nothing that holds more blocks.
    const offered = types.filter((type) => depth < MAX_DEPTH || type.slots.length === 0);
    const kept = saved.filter((one) => one.kind === 'block' && one.blocks[0] && depth + tall(one.blocks[0]) - 1 <= MAX_DEPTH);

    return (
        <div>
            <Button type="button" variant="outline" size="sm" onClick={() => setOpen(true)}><Plus />{__('Add a block')}</Button>
            <Modal open={open} wide onClose={() => setOpen(false)} title={__('Add a block')}>
                {kept.length > 0 && (
                    <div className="grid gap-2">
                        <h3 className="text-sm font-medium">{__('Saved blocks')}</h3>
                        <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            {kept.map((one) => <Button key={one.id} type="button" variant="outline" className="h-auto py-3 whitespace-normal" onClick={() => { onAdd(copyBlock(one.blocks[0])); setOpen(false); }}>{one.name}</Button>)}
                        </div>
                    </div>
                )}
                {[...new Set(offered.map((type) => type.group))].map((group) => (
                    <div key={group} className="grid gap-2">
                        <h3 className="text-sm font-medium">{group}</h3>
                        <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            {offered.filter((type) => type.group === group).map((type) => (
                                <Button key={type.key} type="button" variant="outline" className="h-auto py-3 whitespace-normal"
                                    onClick={() => { onAdd(newBlock(type)); setOpen(false); }}>{type.label}</Button>
                            ))}
                        </div>
                    </div>
                ))}
            </Modal>
        </div>
    );
}

function Item({ block, depth, first, last, onChange, onMove, onCopy, onRemove, ...shared }: Shared & {
    block: Block; depth: number; first: boolean; last: boolean;
    onChange: (block: Block) => void; onMove: (by: number) => void; onCopy: () => void; onRemove: () => void;
}) {
    const type = shared.types.find((t) => t.key === block.type);
    const { attributes, listeners, setNodeRef, setActivatorNodeRef, transform, transition } = useSortable({ id: block.id });
    const [open, setOpen] = useState(false);
    const [styling, setStyling] = useState(false);
    const [removing, setRemoving] = useState(false);
    const [keeping, setKeeping] = useState(false);
    if (!type) return null;
    const hint = wording([{ ...block, slots: {} }], shared.types)[0]?.value.replace(/<[^>]*>/g, ' ').slice(0, 60);
    const icon = (label: string, Icon: React.ComponentType, action: () => void, disabled = false) => (
        <Button type="button" variant="ghost" size="icon" className="size-8" title={label} aria-label={label} disabled={disabled} onClick={action}><Icon /></Button>
    );

    return (
        <li ref={setNodeRef} style={{ transform: CSS.Translate.toString(transform), transition }} className="bg-card min-w-0 rounded-lg border">
            <div className="flex items-center gap-1 p-1">
                <button type="button" ref={setActivatorNodeRef} {...attributes} {...listeners} aria-label={__('Drag to move')} className="text-muted-foreground cursor-grab touch-none p-1"><GripVertical className="size-4" /></button>
                <button type="button" className="flex min-w-0 flex-1 items-center gap-2 text-start text-sm" aria-expanded={open} onClick={() => setOpen(!open)}>
                    {open ? <ChevronDown className="size-4 shrink-0" /> : <ChevronRight className="size-4 shrink-0 rtl:rotate-180" />}
                    <span className="font-medium whitespace-nowrap">{type.label}</span>
                    <span className="text-muted-foreground truncate">{hint}</span>
                </button>
                {icon(__('Move up'), ChevronUp, () => onMove(-1), first)}
                {icon(__('Move down'), ChevronDown, () => onMove(1), last)}
                {icon(__('Duplicate'), Copy, onCopy)}
                {icon(__('Keep this block'), Bookmark, () => setKeeping(true))}
                {icon(__('Remove'), Trash2, () => setRemoving(true))}
            </div>
            {open && (
                <div className="grid gap-3 border-t p-3">
                    <BlockFields fields={type.fields} props={block.props} forms={shared.forms} id={block.id} onChange={(props) => onChange({ ...block, props })} />
                    {shownSlots(type, block.props).map((slot, i) => (
                        <div key={slot} className="grid gap-2 rounded-md border border-dashed p-2">
                            {type.slots.length > 1 && <span className="text-muted-foreground text-sm">{__('Column :number', { number: i + 1 })}</span>}
                            <BlockList {...shared} depth={depth + 1} blocks={block.slots?.[slot] ?? []}
                                onChange={(inside) => onChange({ ...block, slots: { ...block.slots, [slot]: inside } })} />
                        </div>
                    ))}
                    <div><Button type="button" variant="ghost" size="sm" aria-expanded={styling} onClick={() => setStyling(!styling)}>{styling ? <ChevronDown /> : <ChevronRight className="rtl:rotate-180" />}{__('Spacing and style')}</Button></div>
                    {styling && <StyleFields type={block.type} style={block.style} id={block.id} onChange={(style) => onChange({ ...block, style })} />}
                </div>
            )}
            <Confirm open={removing} danger title={__('Remove')} question={__('Remove this block and what is in it? Nothing is kept until you save.')} onClose={() => setRemoving(false)} onYes={onRemove} />
            {keeping && <KeepModal kind="block" blocks={[block]} onClose={() => setKeeping(false)} />}
        </li>
    );
}

export function BlockList({ blocks, onChange, depth = 1, ...shared }: Shared & { blocks: Block[]; onChange: (blocks: Block[]) => void; depth?: number }) {
    const sensors = useSensors(useSensor(PointerSensor, { activationConstraint: { distance: 5 } }), useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }));
    const at = (id: unknown) => blocks.findIndex((block) => block.id === id);
    const dropped = ({ active, over }: DragEndEvent) => {
        if (over && active.id !== over.id) onChange(arrayMove(blocks, at(active.id), at(over.id)));
    };

    return (
        <div className="grid min-w-0 gap-2">
            <DndContext sensors={sensors} collisionDetection={closestCenter} onDragEnd={dropped} accessibility={dragWords()}>
                <SortableContext items={blocks.map((block) => block.id)} strategy={verticalListSortingStrategy}>
                    <ul className="grid min-w-0 gap-2">
                        {blocks.map((block, i) => (
                            <Item key={block.id} {...shared} block={block} depth={depth} first={i === 0} last={i === blocks.length - 1}
                                onChange={(next) => onChange(blocks.map((one) => (one.id === block.id ? next : one)))}
                                onMove={(by) => onChange(arrayMove(blocks, i, i + by))}
                                onCopy={() => onChange([...blocks.slice(0, i + 1), copyBlock(block), ...blocks.slice(i + 1)])}
                                onRemove={() => onChange(blocks.filter((one) => one.id !== block.id))} />
                        ))}
                    </ul>
                </SortableContext>
            </DndContext>
            <AddBlock types={shared.types} saved={shared.saved} depth={depth} onAdd={(block) => onChange([...blocks, block])} />
        </div>
    );
}
