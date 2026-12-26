import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/words';

declare global {
    interface Window {
        cmsPush?: { state(): Promise<string>; turnOn(): void; turnOff(): void };
    }
}

/** Whether this device gets notifications is something only the browser knows, so it is asked here. */
export function DeviceNotifications() {
    const [state, setState] = useState('');

    useEffect(() => {
        const refresh = () => window.cmsPush?.state().then(setState);
        const changed = () => { refresh(); router.reload({ only: ['devices'] }); };
        refresh();
        window.addEventListener('cms-push-changed', changed);

        return () => window.removeEventListener('cms-push-changed', changed);
    }, []);

    return (
        <div className="grid justify-items-start gap-3">
            {state === 'on' && <p className="font-medium">{__('Notifications are on for this device.')}</p>}
            {state === 'off' && <p>{__('Notifications are off for this device.')}</p>}
            {state === 'blocked' && <p>{__('Notifications are blocked for this site. Allow them in your browser settings for this site.')}</p>}
            {state === 'unsupported' && <p>{__('This browser cannot receive notifications.')}</p>}
            {state === 'off' && <Button onClick={() => window.cmsPush?.turnOn()}>{__('Turn on for this device')}</Button>}
            {state === 'on' && <Button variant="outline" onClick={() => window.cmsPush?.turnOff()}>{__('Turn off for this device')}</Button>}
        </div>
    );
}
