import type { DndContextProps } from '@dnd-kit/core';
import { __ } from '@/lib/words';

/** What screen readers hear while something is dragged, in the person's language. */
export function dragWords(): NonNullable<DndContextProps['accessibility']> {
    return {
        screenReaderInstructions: { draggable: __('Press space to pick the item up, the arrow keys to move it, space to drop it and escape to cancel.') },
        announcements: {
            onDragStart: () => __('Picked up.'),
            onDragOver: () => __('Moved.'),
            onDragEnd: () => __('Dropped.'),
            onDragCancel: () => __('Moving cancelled.'),
        },
    };
}
