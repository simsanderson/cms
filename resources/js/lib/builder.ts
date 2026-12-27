import type { Block, BlockType } from '@/lib/blocks';

// Between our saved shape and the editor's, so what is saved never depends on the editor.
export type Data = { content: Item[]; root: { props: Record<string, unknown> } };
export type Item = { type: string; props: Record<string, any> };

export function toEditor(blocks: Block[], types: BlockType[]): Item[] {
    return blocks.map((block) => {
        const type = types.find((t) => t.key === block.type)!;

        return {
            type: block.type,
            props: {
                ...block.props, id: block.id, _style: block.style ?? {},
                ...Object.fromEntries(type.slots.map((slot) => [slot, toEditor(block.slots?.[slot] ?? [], types)])),
            },
        };
    });
}

export function fromEditor(items: Item[], types: BlockType[]): Block[] {
    return items.map((item) => {
        const type = types.find((t) => t.key === item.type)!;
        const { id, _style, ...rest } = item.props;

        return {
            id: String(id), type: item.type, style: _style ?? {},
            props: Object.fromEntries(type.fields.map((field) => [field.name, rest[field.name]])),
            ...(type.slots.length ? { slots: Object.fromEntries(type.slots.map((slot) => [slot, fromEditor(rest[slot] ?? [], types)])) } : {}),
        };
    });
}
