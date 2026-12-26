import { Head, Link, useForm } from '@inertiajs/react';
import { Row } from '@/components/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';

export default function ForgotPassword() {
    const form = useForm({ email: '' });

    return (
        <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post('/admin/forgot-password'); }}>
            <Head title={__('Reset your password')} />
            <h1 className="text-xl font-bold">{__('Reset your password')}</h1>
            <Row label={__('Email')} htmlFor="email" error={form.errors.email}>
                <Input id="email" type="email" autoComplete="username" required autoFocus value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
            </Row>
            <Button type="submit" disabled={form.processing}>{__('Email me a link')}</Button>
            <Link href="/admin/login" className="text-primary text-center text-sm">{__('Back to sign in')}</Link>
        </form>
    );
}
