import { useState } from 'react';
import { __ } from '@/lib/words';

/** Files dragged from the computer onto anything inside are taken as an upload. */
export function DropZone({ take, children }: { take: (files: File[]) => void; children: React.ReactNode }) {
    const [over, setOver] = useState(false);
    const files = (e: React.DragEvent) => e.dataTransfer.types.includes('Files');

    return (
        <div className="relative"
            onDragOver={(e) => { if (files(e)) { e.preventDefault(); setOver(true); } }}
            onDragLeave={(e) => { if (!e.currentTarget.contains(e.relatedTarget as Node)) setOver(false); }}
            onDrop={(e) => {
                if (!files(e)) return;
                e.preventDefault();
                setOver(false);
                take(Array.from(e.dataTransfer.files));
            }}>
            {children}
            {over && <div className="border-primary bg-background/90 pointer-events-none absolute inset-0 z-20 flex min-h-32 items-center justify-center rounded-lg border-2 border-dashed font-medium">{__('Drop the files here to upload them')}</div>}
        </div>
    );
}
