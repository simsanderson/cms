import { router } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Confirm, Modal } from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { type Block, copyBlock } from '@/lib/blocks';
import { __ } from '@/lib/words';

export type Saved = { id: number; name: string; kind: 'block' | 'page'; blocks: Block[] };
export type Library = { replace?: boolean; saved: Saved[]; layouts: { name: string; description: string; blocks: Block[] }[] };

const stay = { preserveScroll: true, preserveState: true };

/** Blocks kept for later and pages ready to fill in. What is chosen is a copy. */
export function LibraryModal({ library, onClose, onAdd }: { library: Library; onClose: () => void; onAdd: (blocks: Block[], whole: boolean) => void }) {
    const [removing, setRemoving] = useState<Saved | null>(null);
    // A whole layout takes the place of a header or footer; a single block only joins it.
    const add = (blocks: Block[], whole: boolean) => { onAdd(blocks.map(copyBlock), whole); onClose(); };
    const groups: [string, Saved[]][] = [
        [__('Saved blocks'), library.saved.filter((one) => one.kind === 'block')],
        [__('Saved page layouts'), library.saved.filter((one) => one.kind === 'page')],
    ];

    return (
        <Modal open wide onClose={onClose} title={__('Saved blocks and layouts')} description={library.replace ? __('A layout takes the place of what is there, and Undo brings it back. A saved block is added to the end.') : __('What you choose is added to the end of the page.')}>
            <div className="grid gap-4">
                <div className="grid gap-2">
                    <h3 className="text-sm font-medium">{__('Ready-made page layouts')}</h3>
                    <div className="grid gap-2 sm:grid-cols-2">
                        {library.layouts.map((layout) => (
                            <Button key={layout.name} type="button" variant="outline" className="h-auto flex-col items-start py-3 text-start whitespace-normal" onClick={() => add(layout.blocks, true)}>
                                <span className="font-medium">{layout.name}</span>
                                <span className="text-muted-foreground text-xs font-normal">{layout.description}</span>
                            </Button>
                        ))}
                    </div>
                </div>
                {groups.filter(([, list]) => list.length).map(([name, list]) => (
                    <div key={name} className="grid gap-2">
                        <h3 className="text-sm font-medium">{name}</h3>
                        <ul className="grid gap-2 sm:grid-cols-2">
                            {list.map((one) => (
                                <li key={one.id} className="flex gap-1">
                                    <Button type="button" variant="outline" className="h-auto min-w-0 flex-1 justify-start py-3 whitespace-normal" onClick={() => add(one.blocks, one.kind === 'page')}>{one.name}</Button>
                                    <Button type="button" variant="ghost" size="icon" className="self-center" title={__('Delete')} aria-label={`${__('Delete')}: ${one.name}`} onClick={() => setRemoving(one)}><Trash2 /></Button>
                                </li>
                            ))}
                        </ul>
                    </div>
                ))}
            </div>
            <Confirm open={removing !== null} danger title={__('Delete')} question={__('Delete “:name”? Pages that already use it keep their copy.', { name: removing?.name ?? '' })}
                onClose={() => setRemoving(null)} onYes={() => router.delete(`/admin/blocks/saved/${removing!.id}`, stay)} />
        </Modal>
    );
}

/** Asks for a name and keeps the block, or the whole page. */
export function KeepModal({ kind, blocks, onClose }: { kind: 'block' | 'page'; blocks: Block[]; onClose: () => void }) {
    const [name, setName] = useState('');
    const [problem, setProblem] = useState('');
    const keep = (event: React.FormEvent) => {
        event.preventDefault();
        // The window may sit inside the page's own form.
        event.stopPropagation();
        router.post('/admin/blocks/saved', { name, kind, blocks: blocks as any }, { ...stay, onSuccess: onClose, onError: (errors) => setProblem(Object.values(errors)[0]) });
    };

    return (
        <Modal open onClose={onClose} title={kind === 'block' ? __('Keep this block') : __('Keep this page as a layout')}>
            <form onSubmit={keep} className="grid gap-4">
                <Input value={name} required maxLength={100} autoFocus aria-label={__('Name')} placeholder={__('Name')} onChange={(e) => setName(e.target.value)} />
                {problem && <p role="alert" className="text-destructive text-sm">{problem}</p>}
                <div className="flex justify-end"><Button type="submit">{__('Save')}</Button></div>
            </form>
        </Modal>
    );
}
