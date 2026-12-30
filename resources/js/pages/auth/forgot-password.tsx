import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Row } from '@/components/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useProof } from '@/lib/captcha';
import { __ } from '@/lib/words';

export default function ForgotPassword({ mailReady }: { mailReady: boolean }) {
    const { memberNumbers } = usePage<{ memberNumbers: boolean }>().props;
    const proof = useProof();
    const form = useForm({ email: '' });

    return (
        <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.transform((data) => ({ ...data, ...proof })); form.post('/admin/forgot-password'); }}>
            <Head title={__('Reset your password')} />
            <h1 className="text-xl font-bold">{__('Reset your password')}</h1>
            {!mailReady && <p className="text-destructive text-sm">{__('This site cannot send email yet, so no link will arrive. Ask the person who runs the site.')}</p>}
            <Row label={memberNumbers ? __('Email or member number') : __('Email')} htmlFor="email" error={form.errors.email}>
                <Input id="email" type={memberNumbers ? 'text' : 'email'} autoComplete="username" required autoFocus value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
            </Row>
            <Button type="submit" disabled={form.processing || proof === null}>{__('Email me a link')}</Button>
            <Link href="/admin/login" className="text-primary text-center text-sm">{__('Back to sign in')}</Link>
        </form>
    );
}
