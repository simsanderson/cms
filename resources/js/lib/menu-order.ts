type Entry = { key: string; depth: number };

/** The first link cannot sit under anything. */
export function tidy<T extends Entry>(list: T[]): T[] {
    return list.map((item, index) => (index === 0 && item.depth ? { ...item, depth: 0 } : item));
}

/** Moves a link to where another is; a top link takes its submenu with it. */
export function move<T extends Entry>(list: T[], activeKey: string, overKey: string): T[] {
    const from = list.findIndex((item) => item.key === activeKey);
    const to = list.findIndex((item) => item.key === overKey);
    let size = 1;

    while (!list[from].depth && list[from + size]?.depth) size++;

    // Dropped on its own submenu: nothing moves.
    if (to >= from && to < from + size) return list;

    const block = list.slice(from, from + size);
    const rest = [...list.slice(0, from), ...list.slice(from + size)];
    const down = to > from;
    let at = rest.findIndex((item) => item.key === overKey);

    if (block[0].depth) {
        at += down ? 1 : 0;
    } else {
        // A top link lands between groups, never inside another's submenu.
        while (rest[at].depth) at--;
        if (down) do at++; while (rest[at]?.depth);
    }

    return [...rest.slice(0, at), ...block, ...rest.slice(at)];
}
