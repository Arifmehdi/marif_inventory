import { Head, Link, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    Image as ImageIcon,
    Plus,
    Trash2,
} from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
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
import sales from '@/routes/sales';

type Option = { value: number; label: string };
type ProductOption = Option & {
    price: number;
    cost: number;
    tracking: string;
    on_hand: number;
    image: string | null;
};

type Line = {
    product_id: string;
    quantity: string;
    unit_price: string;
};

type Props = {
    customers: Option[];
    warehouses: Option[];
    products: ProductOption[];
    currency: string;
    taxRate: number;
};

const blankLine: Line = { product_id: '', quantity: '1', unit_price: '' };

export default function SaleForm({
    customers,
    warehouses,
    products,
    currency,
    taxRate,
}: Props) {
    const { data, setData, post, processing, errors } = useForm({
        customer_id: '',
        warehouse_id: warehouses[0] ? String(warehouses[0].value) : '',
        sale_date: new Date().toISOString().slice(0, 10),
        channel: 'invoice',
        discount_total: '',
        paid_total: '',
        note: '',
        items: [{ ...blankLine }] as Line[],
    });

    const setLine = (index: number, patch: Partial<Line>) => {
        setData(
            'items',
            data.items.map((line, i) =>
                i === index ? { ...line, ...patch } : line,
            ),
        );
    };

    const addLine = () => setData('items', [...data.items, { ...blankLine }]);
    const removeLine = (index: number) =>
        setData(
            'items',
            data.items.filter((_, i) => i !== index),
        );

    const productFor = (id: string) =>
        products.find((p) => String(p.value) === id);

    const subtotal = data.items.reduce(
        (sum, line) =>
            sum + (Number(line.quantity) || 0) * (Number(line.unit_price) || 0),
        0,
    );
    const discount = Math.min(Number(data.discount_total) || 0, subtotal);
    const tax = (subtotal - discount) * taxRate;
    const grand = subtotal - discount + tax;

    const money = (v: number) =>
        currency +
        new Intl.NumberFormat(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        }).format(v);

    return (
        <>
            <Head title="New sale" />

            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    post(sales.store().url);
                }}
                className="flex flex-col gap-6 p-4"
            >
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
                    <h1 className="text-2xl font-semibold tracking-tight">
                        New sale
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Completing this sale issues the stock and posts both the
                        revenue and the cost of goods sold.
                    </p>
                </div>

                <section className="grid gap-4 rounded-xl border p-5 sm:grid-cols-4">
                    <div className="grid gap-2">
                        <Label htmlFor="customer">Customer</Label>
                        <Select
                            value={data.customer_id || undefined}
                            onValueChange={(v) => setData('customer_id', v)}
                        >
                            <SelectTrigger id="customer">
                                <SelectValue placeholder="Walk-in customer" />
                            </SelectTrigger>
                            <SelectContent>
                                {customers.map((c) => (
                                    <SelectItem
                                        key={c.value}
                                        value={String(c.value)}
                                    >
                                        {c.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="warehouse">Sell from *</Label>
                        <Select
                            value={data.warehouse_id || undefined}
                            onValueChange={(v) => setData('warehouse_id', v)}
                        >
                            <SelectTrigger id="warehouse">
                                <SelectValue placeholder="Choose warehouse" />
                            </SelectTrigger>
                            <SelectContent>
                                {warehouses.map((w) => (
                                    <SelectItem
                                        key={w.value}
                                        value={String(w.value)}
                                    >
                                        {w.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={errors.warehouse_id} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="channel">Channel *</Label>
                        <Select
                            value={data.channel}
                            onValueChange={(v) => setData('channel', v)}
                        >
                            <SelectTrigger id="channel">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="invoice">Invoice</SelectItem>
                                <SelectItem value="pos">
                                    Counter (POS)
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="date">Date *</Label>
                        <Input
                            id="date"
                            type="date"
                            value={data.sale_date}
                            onChange={(e) =>
                                setData('sale_date', e.target.value)
                            }
                        />
                        <InputError message={errors.sale_date} />
                    </div>
                </section>

                <section className="rounded-xl border">
                    <header className="flex items-center justify-between border-b px-5 py-3.5">
                        <h2 className="text-sm font-semibold">Items</h2>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={addLine}
                        >
                            <Plus className="size-3.5" />
                            Add line
                        </Button>
                    </header>

                    <div className="divide-y">
                        {data.items.map((line, i) => {
                            const product = productFor(line.product_id);
                            const wanted = Number(line.quantity) || 0;
                            const short =
                                product !== undefined &&
                                wanted > product.on_hand;

                            return (
                                <div
                                    key={i}
                                    className="grid gap-3 p-4 sm:grid-cols-12"
                                >
                                    <div className="grid gap-1.5 sm:col-span-5">
                                        <Label className="text-xs">
                                            Product
                                        </Label>
                                        <Select
                                            value={line.product_id || undefined}
                                            onValueChange={(v) =>
                                                setLine(i, {
                                                    product_id: v,
                                                    unit_price:
                                                        line.unit_price ||
                                                        String(
                                                            productFor(v)
                                                                ?.price ?? '',
                                                        ),
                                                })
                                            }
                                        >
                                            <SelectTrigger>
                                                <SelectValue placeholder="Choose product" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {products.map((p) => (
                                                    <SelectItem
                                                        key={p.value}
                                                        value={String(p.value)}
                                                    >
                                                        <span className="flex items-center gap-2">
                                                            <ProductThumb
                                                                src={p.image}
                                                            />
                                                            {p.label}
                                                        </span>
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        {product && (
                                            <p
                                                className={`flex items-center gap-1 text-xs ${short ? 'text-amber-600 dark:text-amber-400' : 'text-muted-foreground'}`}
                                            >
                                                {short && (
                                                    <AlertTriangle className="size-3" />
                                                )}
                                                {product.on_hand} in stock
                                                {short && ' — not enough'}
                                            </p>
                                        )}
                                    </div>

                                    <div className="grid gap-1.5 sm:col-span-2">
                                        <Label className="text-xs">
                                            Quantity
                                        </Label>
                                        <Input
                                            type="number"
                                            step="any"
                                            min="0"
                                            value={line.quantity}
                                            onChange={(e) =>
                                                setLine(i, {
                                                    quantity: e.target.value,
                                                })
                                            }
                                        />
                                    </div>

                                    <div className="grid gap-1.5 sm:col-span-2">
                                        <Label className="text-xs">
                                            Unit price
                                        </Label>
                                        <Input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            value={line.unit_price}
                                            onChange={(e) =>
                                                setLine(i, {
                                                    unit_price: e.target.value,
                                                })
                                            }
                                        />
                                    </div>

                                    <div className="flex items-end sm:col-span-2">
                                        <p className="text-sm font-medium tabular-nums">
                                            {money(
                                                wanted *
                                                    (Number(line.unit_price) ||
                                                        0),
                                            )}
                                        </p>
                                    </div>

                                    <div className="flex items-end justify-end sm:col-span-1">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            disabled={data.items.length === 1}
                                            onClick={() => removeLine(i)}
                                            aria-label="Remove line"
                                        >
                                            <Trash2 className="size-4 text-destructive" />
                                        </Button>
                                    </div>
                                </div>
                            );
                        })}
                    </div>

                    <div className="border-t px-5 py-3">
                        <InputError message={errors.items} />
                    </div>
                </section>

                <div className="grid gap-4 lg:grid-cols-2">
                    <section className="grid gap-4 rounded-xl border p-5">
                        <div className="grid gap-2">
                            <Label htmlFor="discount">Discount</Label>
                            <Input
                                id="discount"
                                type="number"
                                step="0.01"
                                min="0"
                                value={data.discount_total}
                                onChange={(e) =>
                                    setData('discount_total', e.target.value)
                                }
                                placeholder="0.00"
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="paid">Paid now</Label>
                            <Input
                                id="paid"
                                type="number"
                                step="0.01"
                                min="0"
                                value={data.paid_total}
                                onChange={(e) =>
                                    setData('paid_total', e.target.value)
                                }
                                placeholder="0.00"
                            />
                            <p className="text-xs text-muted-foreground">
                                Anything unpaid becomes a receivable against
                                this customer.
                            </p>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="note">Note</Label>
                            <Input
                                id="note"
                                value={data.note}
                                onChange={(e) =>
                                    setData('note', e.target.value)
                                }
                            />
                        </div>
                    </section>

                    <section className="rounded-xl border p-5">
                        <h2 className="mb-4 text-sm font-semibold">Totals</h2>
                        <dl className="grid gap-2 text-sm">
                            <div className="flex justify-between">
                                <dt className="text-muted-foreground">
                                    Subtotal
                                </dt>
                                <dd className="tabular-nums">
                                    {money(subtotal)}
                                </dd>
                            </div>
                            <div className="flex justify-between">
                                <dt className="text-muted-foreground">
                                    Discount
                                </dt>
                                <dd className="tabular-nums">
                                    −{money(discount)}
                                </dd>
                            </div>
                            <div className="flex justify-between">
                                <dt className="text-muted-foreground">
                                    Tax ({Math.round(taxRate * 100)}%)
                                </dt>
                                <dd className="tabular-nums">{money(tax)}</dd>
                            </div>
                            <div className="mt-2 flex justify-between border-t pt-3 text-base font-semibold">
                                <dt>Total</dt>
                                <dd className="tabular-nums">{money(grand)}</dd>
                            </div>
                        </dl>

                        <Button
                            type="submit"
                            size="lg"
                            className="mt-6 w-full"
                            disabled={processing || subtotal <= 0}
                        >
                            {processing && <Spinner />}
                            Complete sale
                        </Button>
                    </section>
                </div>
            </form>
        </>
    );
}

/** Small square thumbnail with a neutral placeholder when there is no photo. */
function ProductThumb({ src }: { src: string | null }) {
    return (
        <span className="flex size-7 shrink-0 items-center justify-center overflow-hidden rounded border bg-muted/40">
            {src ? (
                <img src={src} alt="" className="size-full object-cover" />
            ) : (
                <ImageIcon className="size-3.5 text-muted-foreground/40" />
            )}
        </span>
    );
}
