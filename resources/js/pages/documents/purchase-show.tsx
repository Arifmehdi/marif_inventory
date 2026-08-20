import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, PackageCheck, Trash2, Wallet } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import payments from '@/routes/payments';
import purchases from '@/routes/purchases';

type Props = {
    currency: string;
    purchase: {
        id: number;
        reference: string;
        status: string;
        date: string;
        supplier: string;
        warehouse: string;
        created_by: string;
        note: string | null;
        subtotal: string;
        tax_total: string;
        grand_total: string;
        paid_total: string;
        due: string;
        items: {
            product: string;
            quantity: string;
            unit_cost: string;
            line_total: string;
            batch_number: string | null;
            expiry_date: string | null;
        }[];
        payments: {
            reference: string;
            date: string;
            method: string;
            amount: string;
        }[];
    };
    can: { receive: boolean; pay: boolean; delete: boolean };
};

export default function PurchaseShow({ currency, purchase, can }: Props) {
    const [paying, setPaying] = useState(false);
    const [confirming, setConfirming] = useState(false);

    const outstanding = Number(purchase.due.replace(/,/g, '')) > 0;

    return (
        <>
            <Head title={purchase.reference} />

            <div className="flex flex-col gap-6 p-4">
                <div>
                    <Button
                        variant="ghost"
                        size="sm"
                        className="mb-3 -ml-2 text-muted-foreground"
                        asChild
                    >
                        <Link href={purchases.index()}>
                            <ArrowLeft className="size-4" />
                            All purchases
                        </Link>
                    </Button>

                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <div className="flex items-center gap-2.5">
                                <h1 className="text-2xl font-semibold tracking-tight">
                                    {purchase.reference}
                                </h1>
                                <Badge
                                    variant={
                                        purchase.status === 'received'
                                            ? 'secondary'
                                            : 'outline'
                                    }
                                    className="capitalize"
                                >
                                    {purchase.status}
                                </Badge>
                            </div>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {purchase.supplier} · {purchase.date}
                            </p>
                        </div>

                        <div className="flex flex-wrap gap-2">
                            {can.receive && purchase.status !== 'received' && (
                                <Button
                                    onClick={() =>
                                        router.post(
                                            purchases.receive(purchase.id).url,
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <PackageCheck className="size-4" />
                                    Receive stock
                                </Button>
                            )}
                            {can.pay && outstanding && (
                                <Button
                                    variant="outline"
                                    onClick={() => setPaying(true)}
                                >
                                    <Wallet className="size-4" />
                                    Record payment
                                </Button>
                            )}
                            {can.delete && (
                                <Button
                                    variant="outline"
                                    onClick={() => setConfirming(true)}
                                >
                                    <Trash2 className="size-4 text-destructive" />
                                </Button>
                            )}
                        </div>
                    </div>
                </div>

                <section className="grid gap-4 rounded-xl border p-5 sm:grid-cols-4">
                    <Meta label="Supplier" value={purchase.supplier} />
                    <Meta label="Warehouse" value={purchase.warehouse} />
                    <Meta label="Date" value={purchase.date} />
                    <Meta label="Created by" value={purchase.created_by} />
                    {purchase.note && (
                        <div className="sm:col-span-4">
                            <Meta label="Note" value={purchase.note} />
                        </div>
                    )}
                </section>

                <section className="overflow-hidden rounded-xl border">
                    <header className="border-b px-5 py-3.5">
                        <h2 className="text-sm font-semibold">Items</h2>
                    </header>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-xs tracking-wide text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-3 text-left font-medium">
                                        Product
                                    </th>
                                    <th className="px-4 py-3 text-left font-medium">
                                        Batch
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Quantity
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Unit cost
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Total
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {purchase.items.map((item, i) => (
                                    <tr key={i}>
                                        <td className="px-4 py-3 font-medium">
                                            {item.product}
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {item.batch_number ? (
                                                <>
                                                    {item.batch_number}
                                                    {item.expiry_date && (
                                                        <span className="block text-xs">
                                                            exp{' '}
                                                            {item.expiry_date}
                                                        </span>
                                                    )}
                                                </>
                                            ) : (
                                                '—'
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-right tabular-nums">
                                            {item.quantity}
                                        </td>
                                        <td className="px-4 py-3 text-right tabular-nums">
                                            {currency}
                                            {item.unit_cost}
                                        </td>
                                        <td className="px-4 py-3 text-right tabular-nums">
                                            {currency}
                                            {item.line_total}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                <div className="grid gap-4 lg:grid-cols-2">
                    <section className="rounded-xl border">
                        <header className="border-b px-5 py-3.5">
                            <h2 className="text-sm font-semibold">Payments</h2>
                        </header>
                        {purchase.payments.length === 0 ? (
                            <p className="px-5 py-8 text-center text-sm text-muted-foreground">
                                Nothing paid yet.
                            </p>
                        ) : (
                            <ul className="divide-y">
                                {purchase.payments.map((p) => (
                                    <li
                                        key={p.reference}
                                        className="flex items-center justify-between px-5 py-3"
                                    >
                                        <div>
                                            <p className="text-sm font-medium">
                                                {p.reference}
                                            </p>
                                            <p className="text-xs text-muted-foreground capitalize">
                                                {p.date} · {p.method}
                                            </p>
                                        </div>
                                        <p className="text-sm font-semibold tabular-nums">
                                            {currency}
                                            {p.amount}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <section className="rounded-xl border p-5">
                        <h2 className="mb-4 text-sm font-semibold">Totals</h2>
                        <dl className="grid gap-2 text-sm">
                            <Row
                                label="Subtotal"
                                value={currency + purchase.subtotal}
                            />
                            <Row
                                label="Tax"
                                value={currency + purchase.tax_total}
                            />
                            <div className="mt-1 flex justify-between border-t pt-3 text-base font-semibold">
                                <dt>Total</dt>
                                <dd className="tabular-nums">
                                    {currency}
                                    {purchase.grand_total}
                                </dd>
                            </div>
                            <Row
                                label="Paid"
                                value={currency + purchase.paid_total}
                            />
                            <div className="flex justify-between font-medium">
                                <dt
                                    className={
                                        outstanding
                                            ? 'text-amber-600 dark:text-amber-400'
                                            : ''
                                    }
                                >
                                    Outstanding
                                </dt>
                                <dd
                                    className={`tabular-nums ${outstanding ? 'text-amber-600 dark:text-amber-400' : ''}`}
                                >
                                    {currency}
                                    {purchase.due}
                                </dd>
                            </div>
                        </dl>
                    </section>
                </div>
            </div>

            <PaymentDialog
                open={paying}
                onClose={() => setPaying(false)}
                payableType="purchase"
                payableId={purchase.id}
                due={purchase.due}
                currency={currency}
            />

            <Dialog
                open={confirming}
                onOpenChange={(open) => !open && setConfirming(false)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete {purchase.reference}?</DialogTitle>
                        <DialogDescription>
                            Any stock this purchase brought in will be taken
                            back out and its journal entries removed.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setConfirming(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            variant="destructive"
                            onClick={() =>
                                router.delete(
                                    purchases.destroy(purchase.id).url,
                                )
                            }
                        >
                            Delete purchase
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function Meta({ label, value }: { label: string; value: string }) {
    return (
        <div>
            <p className="text-xs tracking-wide text-muted-foreground uppercase">
                {label}
            </p>
            <p className="mt-0.5 text-sm font-medium">{value}</p>
        </div>
    );
}

function Row({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex justify-between">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="tabular-nums">{value}</dd>
        </div>
    );
}

export function PaymentDialog({
    open,
    onClose,
    payableType,
    payableId,
    due,
    currency,
}: {
    open: boolean;
    onClose: () => void;
    payableType: 'sale' | 'purchase';
    payableId: number;
    due: string;
    currency: string;
}) {
    const { data, setData, post, processing, errors } = useForm({
        payable_type: payableType,
        payable_id: payableId,
        amount: due.replace(/,/g, ''),
        method: 'cash',
        paid_at: new Date().toISOString().slice(0, 10),
    });

    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Record payment</DialogTitle>
                    <DialogDescription>
                        {currency}
                        {due} is still outstanding. This posts the cash side to
                        the ledger.
                    </DialogDescription>
                </DialogHeader>

                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        post(payments.store().url, {
                            preserveScroll: true,
                            onSuccess: onClose,
                        });
                    }}
                    className="grid gap-4"
                >
                    <div className="grid gap-2">
                        <Label htmlFor="amount">Amount</Label>
                        <Input
                            id="amount"
                            type="number"
                            step="0.01"
                            min="0.01"
                            value={data.amount}
                            onChange={(e) => setData('amount', e.target.value)}
                        />
                        <InputError message={errors.amount} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="method">Method</Label>
                        <Select
                            value={data.method}
                            onValueChange={(v) => setData('method', v)}
                        >
                            <SelectTrigger id="method">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="cash">Cash</SelectItem>
                                <SelectItem value="bank">
                                    Bank transfer
                                </SelectItem>
                                <SelectItem value="card">Card</SelectItem>
                                <SelectItem value="mobile">
                                    Mobile money
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="paid_at">Date</Label>
                        <Input
                            id="paid_at"
                            type="date"
                            value={data.paid_at}
                            onChange={(e) => setData('paid_at', e.target.value)}
                        />
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            Record payment
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
