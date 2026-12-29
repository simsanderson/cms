import { __ } from '@/lib/words';

// The same shape the server keeps: see app/Blocks/Blocks.php.
export type BlockField = { name: string; type: string; label: string; options?: Record<string, string>; default?: string; fields?: BlockField[] };
export type BlockType = { key: string; label: string; group: string; fields: BlockField[]; slots: string[] };
export type Device = 'desktop' | 'tablet' | 'phone';
export type BlockStyle = Partial<Record<Device, Record<string, string>>>;
export type Block = { id: string; type: string; props: Record<string, any>; style: BlockStyle; slots?: Record<string, Block[]> };

export const MAX_DEPTH = 4;

export const newId = () => Array.from(crypto.getRandomValues(new Uint8Array(10)), (n) => (n % 36).toString(36)).join('');

const emptyProps = (fields: BlockField[]) => Object.fromEntries(fields.map((f) => [f.name, f.type === 'items' ? [] : f.default ?? '']));

export const newItem = emptyProps;

export function newBlock(type: BlockType): Block {
    return {
        id: newId(), type: type.key, props: emptyProps(type.fields), style: {},
        ...(type.slots.length ? { slots: Object.fromEntries(type.slots.map((slot) => [slot, []])) } : {}),
    };
}

/** A copy with names of its own, so it is not taken for the one it came from. */
export function copyBlock(block: Block): Block {
    return {
        ...structuredClone(block), id: newId(),
        ...(block.slots ? { slots: Object.fromEntries(Object.entries(block.slots).map(([slot, inside]) => [slot, inside.map(copyBlock)])) } : {}),
    };
}

/** A columns block shows only as many places as it was given columns. */
export const shownSlots = (type: BlockType, props: Record<string, any>) =>
    type.key === 'columns' ? type.slots.slice(0, Number(props.count) || 2) : type.slots;

export type Wording = { path: string; label: string; value: string; rich: boolean };

/** Every piece of wording, in page order, by the same paths the server uses. */
export function wording(blocks: Block[], types: BlockType[]): Wording[] {
    const found: Wording[] = [];
    const isWords = (f: BlockField) => ['text', 'textarea', 'rich'].includes(f.type);

    for (const block of blocks) {
        const type = types.find((t) => t.key === block.type);
        if (!type) continue;

        for (const field of type.fields) {
            if (field.type === 'items') {
                (block.props[field.name] ?? []).forEach((item: Record<string, string>, i: number) => {
                    for (const sub of field.fields!.filter(isWords)) {
                        if (item[sub.name]) found.push({ path: `${block.id}.${field.name}.${i}.${sub.name}`, label: `${type.label}, ${sub.label} ${i + 1}`, value: item[sub.name], rich: sub.type === 'rich' });
                    }
                });
            } else if (isWords(field) && block.props[field.name]) {
                found.push({ path: `${block.id}.${field.name}`, label: `${type.label}, ${field.label}`, value: block.props[field.name], rich: field.type === 'rich' });
            }
        }

        for (const slot of type.slots) found.push(...wording(block.slots?.[slot] ?? [], types));
    }

    return found;
}

export const devices = (): [Device, string][] => [['desktop', __('Computer')], ['tablet', __('Tablet')], ['phone', __('Phone')]];

/** What can be set for each screen size, as words for people. */
export function styleChoices(type: string): { name: string; label: string; options: [string, string][] }[] {
    return [
        { name: 'space', label: __('Space above and below'), options: [['none', __('None')], ['small', __('Small')], ['medium', __('Medium')], ['large', __('Large')], ['huge', __('Extra large')]] },
        { name: 'align', label: __('Alignment'), options: [['start', __('Start')], ['center', __('Centre')], ['end', __('End')]] },
        { name: 'background', label: __('Background'), options: [['none', __('None')], ['panel', __('Panel')], ['tint', __('Shaded')], ['accent', __('Accent colour')], ['dark', __('Dark')]] },
        { name: 'width', label: __('Width'), options: [['content', __('Reading width')], ['wide', __('Wide')], ['full', __('Edge to edge')]] },
        ...(type === 'columns' ? [{ name: 'columns', label: __('Columns side by side'), options: [['1', '1'], ['2', '2'], ['3', '3'], ['4', '4']] as [string, string][] }] : []),
        { name: 'hide', label: __('Visibility'), options: [['no', __('Shown')], ['yes', __('Hidden')]] },
    ];
}

/** The class names the public page gives a block, so a preview matches it. */
export function classNames(style: BlockStyle): string {
    const short: Record<string, string> = { space: 's', align: 'a', background: 'bg', width: 'w', columns: 'c', hide: 'h' };

    return (['desktop', 'tablet', 'phone'] as Device[]).flatMap((device) => Object.entries(style?.[device] ?? {})
        .filter(([name, value]) => short[name] && value)
        .map(([name, value]) => ({ desktop: '', tablet: 't-', phone: 'p-' })[device] + short[name] + '-' + value)).join(' ');
}
