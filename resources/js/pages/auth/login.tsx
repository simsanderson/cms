import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Row, Toggle } from '@/components/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useProof } from '@/lib/captcha';
import { __ } from '@/lib/words';
import type { Shared } from '@/types';

export default function Login() {
    const { canRegister, memberNumbers } = usePage<Shared>().props;
    const proof = useProof();
    const form = useForm({ email: '', password: '', remember: false });

    return (
        <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.transform((data) => ({ ...data, ...proof })); form.post('/admin/login', { onError: () => form.reset('password') }); }}>
            <Head title={__('Sign in')} />
            <h1 className="text-xl font-bold">{__('Sign in')}</h1>
            <Row label={memberNumbers ? __('Email or member number') : __('Email')} htmlFor="email" error={form.errors.email}>
                <Input id="email" type={memberNumbers ? 'text' : 'email'} autoComplete="username" required autoFocus value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
            </Row>
            <Row label={__('Password')} htmlFor="password" error={form.errors.password}>
                <Input id="password" type="password" autoComplete="current-password" required value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
            </Row>
            <Toggle label={__('Remember me')} checked={form.data.remember} onChange={(value) => form.setData('remember', value)} />
            <Button type="submit" disabled={form.processing || proof === null}>{__('Sign in')}</Button>
            <Link href="/admin/forgot-password" className="text-primary text-center text-sm">{__('Forgot your password?')}</Link>
            {canRegister && <a href="/register" className="text-primary text-center text-sm">{__('Create account')}</a>}
        </form>
    );
}
