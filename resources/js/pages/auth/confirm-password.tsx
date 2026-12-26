import { Head, useForm } from '@inertiajs/react';
import { Row } from '@/components/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';

export default function ConfirmPassword() {
    const form = useForm({ password: '' });

    return (
        <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post('/admin/user/confirm-password'); }}>
            <Head title={__('Confirm your password')} />
            <Row label={__('Password')} htmlFor="password" error={form.errors.password}>
                <Input id="password" type="password" autoComplete="current-password" required autoFocus value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
            </Row>
            <Button type="submit" disabled={form.processing}>{__('Confirm')}</Button>
        </form>
    );
}
