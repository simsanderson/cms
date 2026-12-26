import { Head, Link, useForm } from '@inertiajs/react';
import { Row, Toggle } from '@/components/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';

export default function Login() {
    const form = useForm({ email: '', password: '', remember: false });

    return (
        <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post('/admin/login', { onError: () => form.reset('password') }); }}>
            <Head title={__('Sign in')} />
            <h1 className="text-xl font-bold">{__('Sign in')}</h1>
            <Row label={__('Email')} htmlFor="email" error={form.errors.email}>
                <Input id="email" type="email" autoComplete="username" required autoFocus value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
            </Row>
            <Row label={__('Password')} htmlFor="password" error={form.errors.password}>
                <Input id="password" type="password" autoComplete="current-password" required value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
            </Row>
            <Toggle label={__('Remember me')} checked={form.data.remember} onChange={(value) => form.setData('remember', value)} />
            <Button type="submit" disabled={form.processing}>{__('Sign in')}</Button>
            <Link href="/admin/forgot-password" className="text-primary text-center text-sm">{__('Forgot your password?')}</Link>
        </form>
    );
}
