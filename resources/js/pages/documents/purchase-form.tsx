import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Image as ImageIcon, Plus, Trash2 } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import purchases from '@/routes/purchases';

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
    unit_cost: string;
    batch_number: string;
    expiry_date: string;
};

type Props = {
    suppliers: Option[];
    warehouses: Option[];
    products: ProductOption[];
    currency: string;
    taxRate: number;
    canReceive: boolean;
};

const blankLine: Line = {
    product_id: '',
    quantity: '1',
    unit_cost: '',
    batch_number: '',
    expiry_date: '',
};

export default function PurchaseForm({
    suppliers,
    warehouses,
    products,
    currency,
    taxRate,
    canReceive,
}: Props) {
    const { data, setData, post, processing, errors } = useForm({
        supplier_id: '',
        warehouse_id: warehouses[0] ? String(warehouses[0].value) : '',
        purchase_date: new Date().toISOString().slice(0, 10),
        note: '',
        receive_now: canReceive,
        paid_total: '',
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

    const subtotal = data.items.reduce(
        (sum, line) =>
            sum + (Number(line.quantity) || 0) * (Number(line.unit_cost) || 0),
        0,
    );
    const tax = subtotal * taxRate;
    const grand = subtotal + tax;

    const money = (v: number) =>
        currency +
        new Intl.NumberFormat(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        }).format(v);

    const productFor = (id: string) =>
        products.find((p) => String(p.value) === id);

    return (
        <>
            <Head title="New purchase" />

            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    post(purchases.store().url);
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
                        <Link href={purchases.index()}>
                            <ArrowLeft className="size-4" />
                            All purchases
                        </Link>
                    </Button>
                    <h1 className="text-2xl font-semibold tracking-tight">
                        New purchase
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Receiving this purchase adds the goods to stock and
                        posts the matching journal entry.
                    </p>
                </div>

                <section className="grid gap-4 rounded-xl border p-5 sm:grid-cols-3">
                    <div className="grid gap-2">
                        <Label htmlFor="supplier">Supplier *</Label>
                        <Select
                            value={data.supplier_id || undefined}
                            onValueChange={(v) => setData('supplier_id', v)}
                        >
                            <SelectTrigger id="supplier">
                                <SelectValue placeholder="Choose supplier" />
                            </SelectTrigger>
                            <SelectContent>
                                {suppliers.map((s) => (
                                    <SelectItem
                                        key={s.value}
                                        value={String(s.value)}
                                    >
                                        {s.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={errors.supplier_id} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="warehouse">Receive into *</Label>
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
                        <Label htmlFor="date">Date *</Label>
                        <Input
                            id="date"
                            type="date"
                            value={data.purchase_date}
                            onChange={(e) =>
                                setData('purchase_date', e.target.value)
                            }
                        />
                        <InputError message={errors.purchase_date} />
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
                            const isBatch = product?.tracking === 'batch';

                            return (
                                <div
                                    key={i}
                                    className="grid gap-3 p-4 sm:grid-cols-12"
                                >
                                    <div className="grid gap-1.5 sm:col-span-4">
                                        <Label className="text-xs">
                                            Product
                                        </Label>
                                        <Select
                                            value={line.product_id || undefined}
                                            onValueChange={(v) =>
                                                setLine(i, {
                                                    product_id: v,
                                                    unit_cost:
                                                        line.unit_cost ||
                                                        String(
                                                            productFor(v)
                                                                ?.cost ?? '',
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
                                        <InputError
                                            message={
                                                errors[
                                                    `items.${i}.product_id` as keyof typeof errors
                                                ] as string | undefined
                                            }
                                        />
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
                                            Unit cost
                                        </Label>
                                        <Input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            value={line.unit_cost}
                                            onChange={(e) =>
                                                setLine(i, {
                                                    unit_cost: e.target.value,
                                                })
                                            }
                                        />
                                    </div>

                                    {isBatch ? (
                                        <>
                                            <div className="grid gap-1.5 sm:col-span-2">
                                                <Label className="text-xs">
                                                    Batch no.
                                                </Label>
                                                <Input
                                                    value={line.batch_number}
                                                    onChange={(e) =>
                                                        setLine(i, {
                                                            batch_number:
                                                                e.target.value,
                                                        })
                                                    }
                                                />
                                            </div>
                                            <div className="grid gap-1.5 sm:col-span-1">
                                                <Label className="text-xs">
                                                    Expiry
                                                </Label>
                                                <Input
                                                    type="date"
                                                    value={line.expiry_date}
                                                    onChange={(e) =>
                                                        setLine(i, {
                                                            expiry_date:
                                                                e.target.value,
                                                        })
                                                    }
                                                />
                                            </div>
                                        </>
                                    ) : (
                                        <div className="flex items-end sm:col-span-3">
                                            <p className="text-sm font-medium tabular-nums">
                                                {money(
                                                    (Number(line.quantity) ||
                                                        0) *
                                                        (Number(
                                                            line.unit_cost,
                                                        ) || 0),
                                                )}
                                            </p>
                                        </div>
                                    )}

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
                            <Label htmlFor="note">Note</Label>
                            <Input
                                id="note"
                                value={data.note}
                                onChange={(e) =>
                                    setData('note', e.target.value)
                                }
                                placeholder="Optional reference or comment"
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
                                Anything left unpaid shows as outstanding to
                                this supplier.
                            </p>
                            <InputError message={errors.paid_total} />
                        </div>

                        {canReceive && (
                            <div className="flex items-start gap-3 rounded-lg border p-3">
                                <Checkbox
                                    id="receive"
                                    checked={data.receive_now}
                                    onCheckedChange={(c) =>
                                        setData('receive_now', c === true)
                                    }
                                />
                                <div>
                                    <Label
                                        htmlFor="receive"
                                        className="font-medium"
                                    >
                                        Receive stock immediately
                                    </Label>
                                    <p className="text-xs text-muted-foreground">
                                        Adds the goods to the warehouse and
                                        posts the journal entry now. Leave
                                        unticked to save it as an order.
                                    </p>
                                </div>
                            </div>
                        )}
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
                            {data.receive_now
                                ? 'Create & receive'
                                : 'Save as order'}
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
