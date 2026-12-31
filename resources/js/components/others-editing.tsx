import { useEffect, useState } from 'react';
import { api } from '@/lib/api';
import { __ } from '@/lib/words';

/** Says who else has this open, so that one does not save over the other. */
export function OthersEditing({ at }: { at: string }) {
    const [others, setOthers] = useState<string[]>([]);
    const path = at.split('?')[0];

    useEffect(() => {
        // Only something already saved can be open twice.
        if (!/\/\d+(\/(edit|builder))?$/.test(path)) return;

        const say = (gone = false) => api<{ others: string[] }>('/admin/editing', { method: 'POST', body: JSON.stringify({ at: path, gone }), headers: { 'Content-Type': 'application/json' } })
            .then((data) => setOthers(data.others)).catch(() => {});
        say();
        const timer = setInterval(() => say(), 20000);

        return () => { clearInterval(timer); say(true); };
    }, [path]);

    if (others.length === 0) return null;

    return <p role="status" className="border-destructive bg-background text-destructive w-full rounded-md border p-2 text-sm">{__(':names also has this open. Whoever saves last replaces what the other saved.', { names: others.join(', ') })}</p>;
}
