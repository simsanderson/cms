import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/**
 * The browser's answer to the sum App\Services\Captcha set. Null while it is being worked out;
 * nothing to send where the site asks for none.
 */
export function useProof(): Record<string, string> | null {
    const { captcha } = usePage<{ captcha: string | null }>().props;
    const [proof, setProof] = useState<Record<string, string> | null>(null);

    useEffect(() => {
        let stopped = false;
        setProof(null);
        (async () => {
            if (!captcha) return setProof({});
            const encode = new TextEncoder();
            for (let n = 0; !stopped; n++) {
                const print = new Uint8Array(await crypto.subtle.digest('SHA-256', encode.encode(captcha + '.' + n)));
                if (print[0] === 0 && print[1] < 2) return setProof({ captcha, captcha_n: String(n) });
            }
        })();
        return () => {
            stopped = true;
        };
    }, [captcha]);

    return proof;
}
