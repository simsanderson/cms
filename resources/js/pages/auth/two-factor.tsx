import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Row } from '@/components/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';

export default function TwoFactor() {
    const [backup, setBackup] = useState(false);
    const form = useForm({ code: '', recovery_code: '' });
    const name = backup ? 'recovery_code' : 'code';

    return (
        <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post('/admin/two-factor-challenge'); }}>
            <Head title={__('Two-step sign-in')} />
            <h1 className="text-xl font-bold">{__('Two-step sign-in')}</h1>
            <Row label={backup ? __('Backup code') : __('Code from your authenticator app')} htmlFor="code" error={form.errors.code || form.errors.recovery_code}>
                <Input key={name} id="code" autoFocus required autoComplete="one-time-code" inputMode={backup ? 'text' : 'numeric'}
                    value={form.data[name]} onChange={(e) => form.setData(name, e.target.value)} />
            </Row>
            <Button type="submit" disabled={form.processing}>{__('Sign in')}</Button>
            <button type="button" className="text-primary text-sm" onClick={() => { form.reset(); setBackup(!backup); }}>
                {backup ? __('Use a code from your app') : __('Use a backup code')}
            </button>
        </form>
    );
}
