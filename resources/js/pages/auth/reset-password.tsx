import { Head, useForm } from '@inertiajs/react';
import { Row } from '@/components/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';

export default function ResetPassword({ email, token }: { email: string; token: string }) {
    const form = useForm({ email, token, password: '', password_confirmation: '' });

    return (
        <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post('/admin/reset-password'); }}>
            <Head title={__('Choose a password')} />
            <h1 className="text-xl font-bold">{__('Choose a password')}</h1>
            <Row label={__('Email')} htmlFor="email" error={form.errors.email}>
                <Input id="email" type="email" autoComplete="username" required value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
            </Row>
            <Row label={__('New password')} htmlFor="password" help={__('12 characters or more.')} error={form.errors.password}>
                <Input id="password" type="password" autoComplete="new-password" required autoFocus value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
            </Row>
            <Row label={__('The same password again')} htmlFor="confirm">
                <Input id="confirm" type="password" autoComplete="new-password" required value={form.data.password_confirmation} onChange={(e) => form.setData('password_confirmation', e.target.value)} />
            </Row>
            <Button type="submit" disabled={form.processing}>{__('Save')}</Button>
        </form>
    );
}
