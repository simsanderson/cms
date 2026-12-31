import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Row } from '@/components/field';
import { Confirm } from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';

const Card = ({ children }: { children: React.ReactNode }) => <div className="bg-card grid gap-4 rounded-xl border p-5">{children}</div>;

type Order = {
    id: number; status: string; statusLabel: string; test: boolean; paypal: boolean; date: string;
    name: string; email: string; phone: string | null; address: string[];
    items: { id: number; label: string; sku: string | null; quantity: number; total: string }[];
    moneyBack: string | null; shipping: { name: string; price: string } | null; tax: { name: string; price: string } | null; discount: { name: string; price: string } | null; total: string; refunded: string | null; refundable: string; physical: boolean; tracking: string; link: string;
};

export default function OrderScreen({ title, order }: { title: string; order: Order }) {
    const [tracking, setTracking] = useState(order.tracking);
    const [asking, setAsking] = useState<'cancel' | 'delete' | 'refund' | null>(null);
    const [amount, setAmount] = useState(order.refundable);
    useEffect(() => setAmount(order.refundable), [order.refundable]);
    const errors = usePage().props.errors as Record<string, string> | undefined;
    const at = `/admin/orders/${order.id}`;
    const paid = order.status === 'paid' || order.status === 'sent' || order.status === 'held';

    return (
        <div className="grid max-w-3xl gap-4">
            <Head title={title} />
            <div className="bg-background sticky top-0 z-10 -mx-1 flex flex-wrap items-center gap-2 border-b px-1 py-2">
                <h1 className="me-auto text-2xl font-bold">{title}</h1>
                <Button asChild variant="ghost"><Link href="/admin/orders">{__('All orders')}</Link></Button>
                <Button asChild variant="outline"><a href={order.link} target="_blank" rel="noopener">{__('What the buyer sees')}</a></Button>
            </div>
            <Card>
                <div className="grid gap-1">
                    <p className="font-medium">{order.statusLabel}{order.test && ` · ${__('Test')}`}</p>
                    <p className="text-muted-foreground text-sm">{order.date}</p>
                </div>
            </Card>
            <Card>
                <ul className="divide-y">
                    {order.items.map((item) => (
                        <li key={item.id} className="flex justify-between gap-4 py-2">
                            <span>{item.quantity} × {item.label}{item.sku && <span className="text-muted-foreground text-sm"> · {item.sku}</span>}</span>
                            <span>{item.total}</span>
                        </li>
                    ))}
                    {order.discount && <li className="flex justify-between gap-4 py-2"><span>{order.discount.name}</span><span>{order.discount.price}</span></li>}
                    {order.shipping && <li className="flex justify-between gap-4 py-2"><span>{order.shipping.name}</span><span>{order.shipping.price}</span></li>}
                    {order.tax && <li className="flex justify-between gap-4 py-2"><span>{order.tax.name}</span><span>{order.tax.price}</span></li>}
                    <li className="flex justify-between gap-4 py-2 font-bold"><span>{__('Total')}</span><span>{order.total}</span></li>
                </ul>
            </Card>
            {order.moneyBack && <p className="text-destructive text-sm font-medium">{order.moneyBack === 'all' ? __('PayPal gave the money back') : __('PayPal gave part of the money back')}{order.refunded && ` · ${order.refunded}`}</p>}
            {Number(order.refundable) > 0 && (
                <Card>
                    <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); setAsking('refund'); }}>
                        <Row label={__('Money to send back')} htmlFor="refund" help={__('Up to :amount. It goes back through PayPal. Sending all of it cancels the order.', { amount: order.refundable })} error={errors?.amount}>
                            <Input id="refund" className="max-w-40" inputMode="decimal" required value={amount} onChange={(e) => setAmount(e.target.value.trim())} />
                        </Row>
                        <div><Button type="submit" variant="outline">{__('Refund')}</Button></div>
                    </form>
                </Card>
            )}
            <Card>
                <div className="grid gap-1 text-sm">
                    <p className="font-medium">{order.name}</p>
                    <p><a className="underline" href={`mailto:${order.email}`}>{order.email}</a></p>
                    {order.phone && <p>{order.phone}</p>}
                    {order.address.map((line, i) => <p key={i}>{line}</p>)}
                </div>
            </Card>
            {(order.status === 'paid' || order.status === 'sent') && order.physical && (
                <Card>
                    <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); router.post(`${at}/send`, { tracking }, { preserveScroll: true }); }}>
                        <Row label={__('Tracking number')} htmlFor="tracking" help={order.status === 'sent' ? __('A new or corrected number is sent to the buyer.') : __('Optional. It is sent to the buyer.')} error={errors?.tracking}>
                            <Input id="tracking" value={tracking} onChange={(e) => setTracking(e.target.value)} />
                        </Row>
                        <div><Button type="submit">{order.status === 'sent' ? __('Save') : __('Mark as sent')}</Button></div>
                    </form>
                </Card>
            )}
            <div className="flex flex-wrap gap-2">
                {order.paypal && order.status !== 'cancelled' && (
                    <Button variant="outline" onClick={() => router.post(`${at}/check`, {}, { preserveScroll: true })}>{__('Check with PayPal')}</Button>
                )}
                {order.status !== 'cancelled' && <Button variant="outline" className="text-destructive" onClick={() => setAsking('cancel')}>{__('Cancel order')}</Button>}
                {(order.status === 'waiting' || order.status === 'cancelled') && <Button variant="destructive" onClick={() => setAsking('delete')}>{__('Delete')}</Button>}
            </div>
            <Confirm open={asking === 'cancel'} title={__('Cancel order')} danger
                question={order.status === 'sent' ? __('This does not give the money back: use Refund for that. What was sent is not put back in stock. The buyer is told.') : paid ? __('This does not give the money back: use Refund for that. The stock is returned to the shop, and the buyer is told.') : __('The buyer can no longer pay for it.')}
                onClose={() => setAsking(null)} onYes={() => router.post(`${at}/cancel`, {}, { preserveScroll: true })} />
            <Confirm open={asking === 'refund'} title={__('Refund')} danger
                question={__('Send :amount back to :name through PayPal? This cannot be undone.', { amount, name: order.name })}
                onClose={() => setAsking(null)} onYes={() => { setAsking(null); router.post(`${at}/refund`, { amount }, { preserveScroll: true }); }} />
            <Confirm open={asking === 'delete'} title={__('Delete')} question={__('Delete this order for good?')} danger
                onClose={() => setAsking(null)} onYes={() => router.delete(at)} />
        </div>
    );
}
