import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Eye,
    Image as ImageIcon,
    Inbox,
    Pencil,
    Plus,
    Trash2,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import InputError from '@/components/input-error';
import { LiveSearch } from '@/components/live-search';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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

type Column = {
    key: string;
    label: string;
    align: 'left' | 'right';
    type: 'text' | 'money' | 'number' | 'badge' | 'image';
};

type Field = {
    key: string;
    label: string;
    type:
        'text' | 'number' | 'money' | 'select' | 'date' | 'checkbox' | 'image';
    required: boolean;
    options: { value: string | number; label: string }[];
    help: string | null;
    placeholder: string | null;
    width: 'full' | 'half';
};

type Row = Record<string, unknown> & {
    id: number;
    _tone?: 'positive' | 'negative' | 'warning' | null;
    _form?: Record<string, unknown>;
    /** Documents link through to their own detail page. */
    _href?: string;
};

type Paginated = {
    data: Row[];
    links: { url: string | null; label: string; active: boolean }[];
    from: number | null;
    to: number | null;
    total: number;
};

type Props = {
    title: string;
    description: string;
    columns: Column[];
    rows: Paginated;
    summary: { label: string; value: string }[];
    filters: Record<string, string | number | null>;
    searchPlaceholder: string;
    currency: string;
    fields: Field[];
    routes: { store?: string; update?: string; destroy?: string };
    canManage: boolean;
    recordLabel: string;
    createUrl: string | null;
};

const rowTone: Record<string, string> = {
    positive: 'bg-emerald-500/[0.06]',
    negative: 'bg-rose-500/[0.07]',
    warning: 'bg-amber-500/[0.07]',
};

const badgeTone: Record<string, string> = {
    positive: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400',
    negative: 'bg-rose-500/10 text-rose-700 dark:text-rose-400',
    warning: 'bg-amber-500/10 text-amber-700 dark:text-amber-400',
};

/** Values a form field can hold, kept concrete for Inertia's useForm. */
type FieldValue = string | number | boolean | File | null;

/** Blank starting values, matched to each field's input type. */
function emptyValues(fields: Field[]): Record<string, FieldValue> {
    const values: Record<string, FieldValue> = {};

    for (const field of fields) {
        values[field.key] =
            field.type === 'checkbox'
                ? true
                : field.type === 'image'
                  ? null
                  : field.type === 'date'
                    ? new Date().toISOString().slice(0, 10)
                    : '';
    }

    values.remove_image = false;

    return values;
}

export default function ModuleList({
    title,
    description,
    columns,
    rows,
    summary,
    filters,
    searchPlaceholder,
    currency,
    fields,
    routes,
    canManage,
    recordLabel,
    createUrl,
}: Props) {
    const [editing, setEditing] = useState<Row | null>(null);
    const [creating, setCreating] = useState(false);
    const [confirming, setConfirming] = useState<Row | null>(null);

    const editable = canManage && fields.length > 0 && !!routes.store;
    const deletable = canManage && !!routes.destroy;

    return (
        <>
            <Head title={title} />

            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {title}
                        </h1>
                        <p className="mt-1 max-w-3xl text-sm text-muted-foreground">
                            {description}
                        </p>
                    </div>

                    {createUrl ? (
                        // Documents are built on their own page rather than in
                        // a dialog, because they have line items.
                        <Button asChild>
                            <Link href={createUrl}>
                                <Plus className="size-4" />
                                New {recordLabel}
                            </Link>
                        </Button>
                    ) : (
                        editable && (
                            <Button onClick={() => setCreating(true)}>
                                <Plus className="size-4" />
                                New {recordLabel}
                            </Button>
                        )
                    )}
                </div>

                {summary.length > 0 && (
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        {summary.map((tile) => (
                            <div
                                key={tile.label}
                                className="rounded-xl border p-4"
                            >
                                <p className="text-sm text-muted-foreground">
                                    {tile.label}
                                </p>
                                <p className="mt-1 text-xl font-semibold tabular-nums">
                                    {tile.value}
                                </p>
                            </div>
                        ))}
                    </div>
                )}

                <LiveSearch
                    value={String(filters.search ?? '')}
                    placeholder={searchPlaceholder}
                    params={{ ...filters, search: undefined }}
                />

                <div className="overflow-hidden rounded-xl border">
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-xs tracking-wide text-muted-foreground uppercase">
                                <tr>
                                    {columns.map((col) => (
                                        <th
                                            key={col.key}
                                            className={`px-4 py-3 font-medium ${col.align === 'right' ? 'text-right' : 'text-left'}`}
                                        >
                                            {col.label}
                                        </th>
                                    ))}
                                    {(editable ||
                                        deletable ||
                                        rows.data.some((r) => r._href)) && (
                                        <th className="w-24 px-4 py-3" />
                                    )}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {rows.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className={
                                            row._tone
                                                ? rowTone[row._tone]
                                                : 'hover:bg-muted/30'
                                        }
                                    >
                                        {columns.map((col) => (
                                            <td
                                                key={col.key}
                                                className={`px-4 py-3 ${
                                                    col.align === 'right'
                                                        ? 'text-right tabular-nums'
                                                        : ''
                                                }`}
                                            >
                                                <Cell
                                                    column={col}
                                                    row={row}
                                                    currency={currency}
                                                />
                                            </td>
                                        ))}
                                        {(editable ||
                                            deletable ||
                                            row._href) && (
                                            <td className="px-4 py-3">
                                                <div className="flex justify-end gap-1">
                                                    {row._href && (
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            asChild
                                                            aria-label="Open"
                                                        >
                                                            <Link
                                                                href={row._href}
                                                            >
                                                                <Eye className="size-4" />
                                                            </Link>
                                                        </Button>
                                                    )}
                                                    {editable && row._form && (
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            onClick={() =>
                                                                setEditing(row)
                                                            }
                                                            aria-label="Edit"
                                                        >
                                                            <Pencil className="size-4" />
                                                        </Button>
                                                    )}
                                                    {deletable && (
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            onClick={() =>
                                                                setConfirming(
                                                                    row,
                                                                )
                                                            }
                                                            aria-label="Delete"
                                                        >
                                                            <Trash2 className="size-4 text-destructive" />
                                                        </Button>
                                                    )}
                                                </div>
                                            </td>
                                        )}
                                    </tr>
                                ))}

                                {rows.data.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={columns.length + 1}
                                            className="px-4 py-16 text-center"
                                        >
                                            <Inbox className="mx-auto size-8 text-muted-foreground/40" />
                                            <p className="mt-3 text-sm text-muted-foreground">
                                                Nothing matches this filter.
                                            </p>
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm text-muted-foreground">
                        {rows.total === 0
                            ? 'No records'
                            : `Showing ${rows.from}–${rows.to} of ${rows.total}`}
                    </p>
                    <div className="flex flex-wrap gap-1">
                        {rows.links.map((link, i) => (
                            <Button
                                key={i}
                                variant={link.active ? 'default' : 'outline'}
                                size="sm"
                                disabled={!link.url}
                                asChild={!!link.url}
                            >
                                {link.url ? (
                                    <Link
                                        href={link.url}
                                        preserveState
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
                                    />
                                ) : (
                                    <span
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
                                    />
                                )}
                            </Button>
                        ))}
                    </div>
                </div>
            </div>

            {editable && (
                <RecordDialog
                    key={editing?.id ?? 'new'}
                    open={creating || editing !== null}
                    row={editing}
                    fields={fields}
                    routes={routes}
                    recordLabel={recordLabel}
                    onClose={() => {
                        setCreating(false);
                        setEditing(null);
                    }}
                />
            )}

            <Dialog
                open={confirming !== null}
                onOpenChange={(open) => !open && setConfirming(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete this {recordLabel}?</DialogTitle>
                        <DialogDescription>
                            This cannot be undone. Records that are already
                            referenced elsewhere are protected and will be
                            refused.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setConfirming(null)}
                        >
                            Cancel
                        </Button>
                        <Button
                            variant="destructive"
                            onClick={() => {
                                if (!confirming || !routes.destroy) {
                                    return;
                                }

                                router.delete(
                                    routes.destroy.replace(
                                        '__ID__',
                                        String(confirming.id),
                                    ),
                                    {
                                        preserveScroll: true,
                                        onFinish: () => setConfirming(null),
                                    },
                                );
                            }}
                        >
                            Delete
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function RecordDialog({
    open,
    row,
    fields,
    routes,
    recordLabel,
    onClose,
}: {
    open: boolean;
    row: Row | null;
    fields: Field[];
    routes: { store?: string; update?: string };
    recordLabel: string;
    onClose: () => void;
}) {
    const isEdit = row !== null;

    const { data, setData, post, transform, processing, errors } = useForm<
        Record<string, FieldValue>
    >(
        isEdit
            ? {
                  ...emptyValues(fields),
                  ...(row._form as Record<string, FieldValue>),
              }
            : emptyValues(fields),
    );

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        const options = { preserveScroll: true, onSuccess: onClose };

        if (isEdit && routes.update) {
            // PHP does not parse multipart bodies on PUT, so edits that can
            // carry a file are posted with method spoofing instead.
            transform((values) => ({ ...values, _method: 'put' }));
            post(routes.update.replace('__ID__', String(row.id)), options);
        } else if (routes.store) {
            post(routes.store, options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent className="sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>
                        {isEdit ? `Edit ${recordLabel}` : `New ${recordLabel}`}
                    </DialogTitle>
                    <DialogDescription>
                        {isEdit
                            ? `Update this ${recordLabel} and save your changes.`
                            : `Add a new ${recordLabel} to the system.`}
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                    {fields.map((field) => (
                        <div
                            key={field.key}
                            className={`grid gap-2 ${field.width === 'full' ? 'sm:col-span-2' : ''}`}
                        >
                            {field.type === 'image' ? (
                                <ImageField
                                    field={field}
                                    file={
                                        data[field.key] instanceof File
                                            ? (data[field.key] as File)
                                            : null
                                    }
                                    existing={
                                        (
                                            row?._form as
                                                | Record<string, unknown>
                                                | undefined
                                        )?._image as string | null | undefined
                                    }
                                    removed={data.remove_image === true}
                                    onPick={(file) => {
                                        setData(field.key, file);
                                        setData('remove_image', false);
                                    }}
                                    onRemove={() => {
                                        setData(field.key, null);
                                        setData('remove_image', true);
                                    }}
                                />
                            ) : field.type === 'checkbox' ? (
                                <div className="flex items-center gap-3 rounded-lg border p-3">
                                    <Checkbox
                                        id={field.key}
                                        checked={data[field.key] === true}
                                        onCheckedChange={(checked) =>
                                            setData(field.key, checked === true)
                                        }
                                    />
                                    <Label
                                        htmlFor={field.key}
                                        className="font-normal"
                                    >
                                        {field.label}
                                    </Label>
                                </div>
                            ) : (
                                <>
                                    <Label htmlFor={field.key}>
                                        {field.label}
                                        {field.required && (
                                            <span className="text-destructive">
                                                *
                                            </span>
                                        )}
                                    </Label>

                                    {field.type === 'select' ? (
                                        <Select
                                            value={
                                                data[field.key]
                                                    ? String(data[field.key])
                                                    : undefined
                                            }
                                            onValueChange={(value) =>
                                                setData(field.key, value)
                                            }
                                        >
                                            <SelectTrigger id={field.key}>
                                                <SelectValue
                                                    placeholder={`Choose ${field.label.toLowerCase()}`}
                                                />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {field.options.map((opt) => (
                                                    <SelectItem
                                                        key={String(opt.value)}
                                                        value={String(
                                                            opt.value,
                                                        )}
                                                    >
                                                        {opt.label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    ) : (
                                        <Input
                                            id={field.key}
                                            type={
                                                field.type === 'date'
                                                    ? 'date'
                                                    : field.type === 'number' ||
                                                        field.type === 'money'
                                                      ? 'number'
                                                      : 'text'
                                            }
                                            step={
                                                field.type === 'money'
                                                    ? '0.01'
                                                    : field.type === 'number'
                                                      ? 'any'
                                                      : undefined
                                            }
                                            value={String(
                                                data[field.key] ?? '',
                                            )}
                                            placeholder={
                                                field.placeholder ?? undefined
                                            }
                                            onChange={(e) =>
                                                setData(
                                                    field.key,
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    )}
                                </>
                            )}

                            {field.help && (
                                <p className="text-xs text-muted-foreground">
                                    {field.help}
                                </p>
                            )}
                            <InputError
                                message={
                                    errors[field.key] as string | undefined
                                }
                            />
                        </div>
                    ))}

                    <div className="sm:col-span-2">
                        <InputError
                            message={errors.record as string | undefined}
                        />
                    </div>

                    <DialogFooter className="sm:col-span-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            {isEdit ? 'Save changes' : `Create ${recordLabel}`}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function Cell({
    column,
    row,
    currency,
}: {
    column: Column;
    row: Row;
    currency: string;
}) {
    const value = row[column.key];
    const empty = value === null || value === undefined || value === '';

    // An image column keeps its slot even when empty, so rows stay aligned.
    if (column.type === 'image' && empty) {
        return (
            <div className="flex size-10 items-center justify-center rounded-md border border-dashed bg-muted/30">
                <ImageIcon className="size-4 text-muted-foreground/40" />
            </div>
        );
    }

    if (empty) {
        return <span className="text-muted-foreground">—</span>;
    }

    if (column.type === 'image') {
        return (
            <div className="flex size-10 items-center justify-center overflow-hidden rounded-md border bg-muted/40">
                <img
                    src={String(value)}
                    alt=""
                    loading="lazy"
                    className="size-full object-cover"
                />
            </div>
        );
    }

    if (column.type === 'badge') {
        return (
            <span
                className={`inline-flex rounded-md px-2 py-0.5 text-xs font-medium capitalize ${
                    row._tone
                        ? badgeTone[row._tone]
                        : 'bg-muted text-muted-foreground'
                }`}
            >
                {String(value)}
            </span>
        );
    }

    if (column.type === 'money' && String(value) !== '—') {
        return (
            <span>
                {currency}
                {String(value)}
            </span>
        );
    }

    return <span>{String(value)}</span>;
}

/**
 * Photo picker with a live preview.
 *
 * Shows whatever is currently stored until a new file is chosen, then swaps to
 * a local object URL so the user sees exactly what they picked before saving.
 */
function ImageField({
    field,
    file,
    existing,
    removed,
    onPick,
    onRemove,
}: {
    field: Field;
    file: File | null;
    existing?: string | null;
    removed: boolean;
    onPick: (file: File | null) => void;
    onRemove: () => void;
}) {
    // Derived rather than held in state: the preview is a pure function of the
    // chosen file, so there is nothing to synchronise.
    const preview = useMemo(
        () => (file ? URL.createObjectURL(file) : null),
        [file],
    );

    // Object URLs have to be revoked or the blob stays in memory for the life
    // of the page.
    useEffect(() => {
        if (preview === null) {
            return;
        }

        return () => URL.revokeObjectURL(preview);
    }, [preview]);

    const shown = preview ?? (removed ? null : (existing ?? null));

    return (
        <div className="grid gap-2">
            <Label htmlFor={field.key}>{field.label}</Label>

            <div className="flex items-start gap-4">
                <div className="flex size-24 shrink-0 items-center justify-center overflow-hidden rounded-lg border bg-muted/40">
                    {shown ? (
                        <img
                            src={shown}
                            alt=""
                            className="size-full object-cover"
                        />
                    ) : (
                        <ImageIcon className="size-7 text-muted-foreground/40" />
                    )}
                </div>

                <div className="grid flex-1 gap-2">
                    <Input
                        id={field.key}
                        type="file"
                        accept="image/jpeg,image/png,image/webp,image/gif"
                        onChange={(e) => onPick(e.target.files?.[0] ?? null)}
                        className="file:mr-3 file:rounded file:border-0 file:bg-muted file:px-2 file:py-1 file:text-xs"
                    />

                    {shown && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="justify-self-start text-destructive"
                            onClick={onRemove}
                        >
                            <X className="size-3.5" />
                            Remove photo
                        </Button>
                    )}
                </div>
            </div>
        </div>
    );
}
