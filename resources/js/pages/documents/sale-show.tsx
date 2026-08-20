import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Trash2, Wallet } from 'lucide-react';
import { useState } from 'react';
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
import { PaymentDialog } from '@/pages/documents/purchase-show';
import sales from '@/routes/sales';

type Props = {
    currency: string;
    sale: {
        id: number;
        reference: string;
        status: string;
        channel: string;
        date: string;
        customer: string;
        warehouse: string;
        sold_by: string;
        note: string | null;
        subtotal: string;
        discount_total: string;
        tax_total: string;
        grand_total: string;
        paid_total: string;
        due: string;
        profit: string;
        items: {
            product: string;
            quantity: string;
            unit_price: string;
            unit_cost: string;
            line_total: string;
        }[];
        payments: {
            reference: string;
            date: string;
            method: string;
            amount: string;
        }[];
    };
    can: { pay: boolean; delete: boolean };
};

export default function SaleShow({ currency, sale, can }: Props) {
    const [paying, setPaying] = useState(false);
    const [confirming, setConfirming] = useState(false);

    const outstanding = Number(sale.due.replace(/,/g, '')) > 0;

    return (
        <>
            <Head title={sale.reference} />

            <div className="flex flex-col gap-6 p-4">
                <div>
                    <Button
                        variant="ghost"
                        size="sm"
                        className="mb-3 -ml-2 text-muted-foreground"
                        asChild
                    >
                        <Link href={sales.index()}>
                            <ArrowLeft className="size-4" />
                            All sales
                        </Link>
                    </Button>

                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <div className="flex items-center gap-2.5">
                                <h1 className="text-2xl font-semibold tracking-tight">
                                    {sale.reference}
                                </h1>
                                <Badge
                                    variant="secondary"
                                    className="capitalize"
                                >
                                    {sale.channel}
                                </Badge>
                            </div>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {sale.customer} · {sale.date}
                            </p>
                        </div>

                        <div className="flex flex-wrap gap-2">
                            {can.pay && outstanding && (
                                <Button onClick={() => setPaying(true)}>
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
                    <Meta label="Customer" value={sale.customer} />
                    <Meta label="Warehouse" value={sale.warehouse} />
                    <Meta label="Date" value={sale.date} />
                    <Meta label="Sold by" value={sale.sold_by} />
                    {sale.note && (
                        <div className="sm:col-span-4">
                            <Meta label="Note" value={sale.note} />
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
                                    <th className="px-4 py-3 text-right font-medium">
                                        Quantity
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Price
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Cost
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Total
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {sale.items.map((item, i) => (
                                    <tr key={i}>
                                        <td className="px-4 py-3 font-medium">
                                            {item.product}
                                        </td>
                                        <td className="px-4 py-3 text-right tabular-nums">
                                            {item.quantity}
                                        </td>
                                        <td className="px-4 py-3 text-right tabular-nums">
                                            {currency}
                                            {item.unit_price}
                                        </td>
                                        <td className="px-4 py-3 text-right text-muted-foreground tabular-nums">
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
                        {sale.payments.length === 0 ? (
                            <p className="px-5 py-8 text-center text-sm text-muted-foreground">
                                Nothing received yet.
                            </p>
                        ) : (
                            <ul className="divide-y">
                                {sale.payments.map((p) => (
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
                                value={currency + sale.subtotal}
                            />
                            <Row
                                label="Discount"
                                value={'−' + currency + sale.discount_total}
                            />
                            <Row
                                label="Tax"
                                value={currency + sale.tax_total}
                            />
                            <div className="mt-1 flex justify-between border-t pt-3 text-base font-semibold">
                                <dt>Total</dt>
                                <dd className="tabular-nums">
                                    {currency}
                                    {sale.grand_total}
                                </dd>
                            </div>
                            <Row
                                label="Paid"
                                value={currency + sale.paid_total}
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
                                    {sale.due}
                                </dd>
                            </div>
                            <div className="mt-2 flex justify-between border-t pt-3 font-medium text-emerald-600 dark:text-emerald-400">
                                <dt>Gross profit</dt>
                                <dd className="tabular-nums">
                                    {currency}
                                    {sale.profit}
                                </dd>
                            </div>
                        </dl>
                    </section>
                </div>
            </div>

            <PaymentDialog
                open={paying}
                onClose={() => setPaying(false)}
                payableType="sale"
                payableId={sale.id}
                due={sale.due}
                currency={currency}
            />

            <Dialog
                open={confirming}
                onOpenChange={(open) => !open && setConfirming(false)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete {sale.reference}?</DialogTitle>
                        <DialogDescription>
                            The stock sold will be returned to the warehouse and
                            the revenue and cost postings removed.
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
                                router.delete(sales.destroy(sale.id).url)
                            }
                        >
                            Delete sale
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
