import { Head, Link, useForm } from '@inertiajs/react';
import {
    Book,
    Boxes,
    Building2,
    Check,
    Globe,
    Image as ImageIcon,
    Lock,
    Receipt,
    X,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useMemo } from 'react';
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

type Field = {
    label: string;
    type: 'text' | 'textarea' | 'number' | 'boolean' | 'select' | 'image';
    default: string | number | boolean | null;
    required: boolean;
    options: { value: string | number | null; label: string }[];
    help: string | null;
    width: 'full' | 'half';
};

type Props = {
    group: string;
    definition: {
        label: string;
        description: string;
        icon: string;
        fields: Record<string, Field>;
    };
    values: Record<string, string | number | boolean | null>;
    tabs: { key: string; label: string; icon: string; href: string }[];
    updateUrl: string;
    canEdit: boolean;
};

/**
 * Uploads travel beside the plain values: Inertia needs the File at the top
 * level of the payload for it to switch to multipart.
 */
type FormShape = {
    values: Record<string, string | number | boolean | null>;
    files: Record<string, File | null>;
    removals: Record<string, boolean>;
};

const icons: Record<string, LucideIcon> = {
    building: Building2,
    globe: Globe,
    boxes: Boxes,
    receipt: Receipt,
    book: Book,
};

export default function ApplicationSettings({
    group,
    definition,
    values,
    tabs,
    updateUrl,
    canEdit,
}: Props) {
    const {
        data,
        setData,
        post,
        transform,
        processing,
        errors,
        isDirty,
        recentlySuccessful,
    } = useForm<FormShape>({
        values: { ...values },
        files: {},
        removals: {},
    });

    const set = (key: string, value: string | number | boolean | null) =>
        setData('values', { ...data.values, [key]: value });

    const fields = Object.entries(definition.fields);

    return (
        <>
            <Head title={`${definition.label} settings`} />

            <div className="flex flex-col gap-6 p-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">
                        Settings
                    </h1>
                    <p className="mt-1 max-w-3xl text-sm text-muted-foreground">
                        How the business runs. These apply to everyone, not just
                        your account.
                    </p>
                </div>

                <div className="grid gap-6 lg:grid-cols-[13rem_1fr]">
                    {/* Group navigation — the only one, no duplicate in a shell */}
                    <nav
                        className="flex gap-1 overflow-x-auto lg:flex-col lg:overflow-visible"
                        aria-label="Settings sections"
                    >
                        {tabs.map((tab) => {
                            const Icon = icons[tab.icon] ?? Building2;
                            const active = tab.key === group;

                            return (
                                <Link
                                    key={tab.key}
                                    href={tab.href}
                                    className={`flex shrink-0 items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium transition-colors ${
                                        active
                                            ? 'bg-muted text-foreground'
                                            : 'text-muted-foreground hover:bg-muted/50 hover:text-foreground'
                                    }`}
                                >
                                    <Icon className="size-4" />
                                    {tab.label}
                                </Link>
                            );
                        })}
                    </nav>

                    <section className="min-w-0 rounded-xl border">
                        <header className="border-b px-6 py-4">
                            <h2 className="font-semibold">
                                {definition.label}
                            </h2>
                            <p className="mt-0.5 text-sm text-muted-foreground">
                                {definition.description}
                            </p>
                        </header>

                        {!canEdit && (
                            <div className="flex items-start gap-2.5 border-b bg-amber-50 px-6 py-3 text-sm text-amber-800 dark:bg-amber-950/30 dark:text-amber-200">
                                <Lock className="mt-px size-4 shrink-0" />
                                <p>
                                    You can view these but not change them.
                                    Editing needs the{' '}
                                    <code className="font-mono text-xs">
                                        settings.manage
                                    </code>{' '}
                                    permission.
                                </p>
                            </div>
                        )}

                        <form
                            onSubmit={(e) => {
                                e.preventDefault();

                                // PHP will not parse a multipart body on PUT,
                                // so uploads go as POST with method spoofing.
                                transform((payload) => {
                                    const flat: Record<string, unknown> = {
                                        values: payload.values,
                                        _method: 'put',
                                    };

                                    for (const [k, file] of Object.entries(
                                        payload.files,
                                    )) {
                                        if (file) {
                                            flat[k] = file;
                                        }
                                    }

                                    for (const [k, removed] of Object.entries(
                                        payload.removals,
                                    )) {
                                        if (removed) {
                                            flat['remove_' + k] = true;
                                        }
                                    }

                                    return flat;
                                });

                                post(updateUrl, { preserveScroll: true });
                            }}
                        >
                            <div className="grid gap-5 p-6 md:grid-cols-2">
                                {fields.map(([key, field]) => (
                                    <div
                                        key={key}
                                        className={`grid gap-2 ${field.width === 'full' ? 'md:col-span-2' : ''}`}
                                    >
                                        {field.type === 'image' ? (
                                            <LogoField
                                                label={field.label}
                                                help={field.help}
                                                disabled={!canEdit}
                                                dark={key.endsWith('_dark')}
                                                current={
                                                    typeof data.values[key] ===
                                                    'string'
                                                        ? (data.values[
                                                              key
                                                          ] as string)
                                                        : null
                                                }
                                                file={data.files[key] ?? null}
                                                removed={
                                                    data.removals[key] === true
                                                }
                                                onPick={(f) => {
                                                    setData('files', {
                                                        ...data.files,
                                                        [key]: f,
                                                    });
                                                    setData('removals', {
                                                        ...data.removals,
                                                        [key]: false,
                                                    });
                                                }}
                                                onRemove={() => {
                                                    setData('files', {
                                                        ...data.files,
                                                        [key]: null,
                                                    });
                                                    setData('removals', {
                                                        ...data.removals,
                                                        [key]: true,
                                                    });
                                                }}
                                            />
                                        ) : field.type === 'boolean' ? (
                                            <div className="flex items-start gap-3 rounded-lg border p-3.5">
                                                <Checkbox
                                                    id={key}
                                                    disabled={!canEdit}
                                                    checked={
                                                        data.values[key] ===
                                                        true
                                                    }
                                                    onCheckedChange={(c) =>
                                                        set(key, c === true)
                                                    }
                                                />
                                                <div>
                                                    <Label
                                                        htmlFor={key}
                                                        className="font-medium"
                                                    >
                                                        {field.label}
                                                    </Label>
                                                    {field.help && (
                                                        <p className="mt-1 text-xs leading-relaxed text-muted-foreground">
                                                            {field.help}
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                        ) : (
                                            <>
                                                <Label htmlFor={key}>
                                                    {field.label}
                                                    {field.required && (
                                                        <span className="text-destructive">
                                                            *
                                                        </span>
                                                    )}
                                                </Label>

                                                {field.type === 'select' ? (
                                                    <Select
                                                        disabled={!canEdit}
                                                        value={
                                                            data.values[key] !=
                                                            null
                                                                ? String(
                                                                      data
                                                                          .values[
                                                                          key
                                                                      ],
                                                                  )
                                                                : undefined
                                                        }
                                                        onValueChange={(v) =>
                                                            set(key, v)
                                                        }
                                                    >
                                                        <SelectTrigger id={key}>
                                                            <SelectValue
                                                                placeholder={`Choose ${field.label.toLowerCase()}`}
                                                            />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            {field.options.map(
                                                                (opt) => (
                                                                    <SelectItem
                                                                        key={String(
                                                                            opt.value,
                                                                        )}
                                                                        value={String(
                                                                            opt.value,
                                                                        )}
                                                                    >
                                                                        {
                                                                            opt.label
                                                                        }
                                                                    </SelectItem>
                                                                ),
                                                            )}
                                                        </SelectContent>
                                                    </Select>
                                                ) : field.type ===
                                                  'textarea' ? (
                                                    <textarea
                                                        id={key}
                                                        rows={3}
                                                        disabled={!canEdit}
                                                        value={String(
                                                            data.values[key] ??
                                                                '',
                                                        )}
                                                        onChange={(e) =>
                                                            set(
                                                                key,
                                                                e.target.value,
                                                            )
                                                        }
                                                        className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-colors placeholder:text-muted-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50 md:text-sm"
                                                    />
                                                ) : (
                                                    <Input
                                                        id={key}
                                                        type={
                                                            field.type ===
                                                            'number'
                                                                ? 'number'
                                                                : 'text'
                                                        }
                                                        step={
                                                            field.type ===
                                                            'number'
                                                                ? 'any'
                                                                : undefined
                                                        }
                                                        disabled={!canEdit}
                                                        value={String(
                                                            data.values[key] ??
                                                                '',
                                                        )}
                                                        onChange={(e) =>
                                                            set(
                                                                key,
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                )}

                                                {field.help && (
                                                    <p className="text-xs leading-relaxed text-muted-foreground">
                                                        {field.help}
                                                    </p>
                                                )}
                                            </>
                                        )}

                                        <InputError
                                            message={
                                                errors[
                                                    `values.${key}` as keyof typeof errors
                                                ] as string | undefined
                                            }
                                        />
                                    </div>
                                ))}
                            </div>

                            {canEdit && (
                                <footer className="flex items-center gap-3 border-t px-6 py-4">
                                    <Button
                                        type="submit"
                                        disabled={processing || !isDirty}
                                    >
                                        {processing && <Spinner />}
                                        Save changes
                                    </Button>

                                    {recentlySuccessful && (
                                        <p className="flex items-center gap-1.5 text-sm text-emerald-600 dark:text-emerald-400">
                                            <Check className="size-4" />
                                            Saved
                                        </p>
                                    )}

                                    {isDirty && !processing && (
                                        <p className="text-sm text-muted-foreground">
                                            Unsaved changes
                                        </p>
                                    )}
                                </footer>
                            )}
                        </form>
                    </section>
                </div>
            </div>
        </>
    );
}

/**
 * Logo picker that previews on the background the logo is actually for, so a
 * white mark meant for dark mode is not shown invisibly on white.
 */
function LogoField({
    label,
    help,
    disabled,
    dark,
    current,
    file,
    removed,
    onPick,
    onRemove,
}: {
    label: string;
    help: string | null;
    disabled: boolean;
    dark: boolean;
    current: string | null;
    file: File | null;
    removed: boolean;
    onPick: (file: File | null) => void;
    onRemove: () => void;
}) {
    const preview = useMemo(
        () => (file ? URL.createObjectURL(file) : null),
        [file],
    );

    useEffect(() => {
        if (preview === null) {
            return;
        }

        return () => URL.revokeObjectURL(preview);
    }, [preview]);

    const shown = preview ?? (removed ? null : current);

    return (
        <div className="grid gap-2">
            <Label>{label}</Label>

            <div
                className={`flex h-24 items-center justify-center rounded-lg border px-4 ${
                    dark ? 'bg-slate-900' : 'bg-white'
                }`}
            >
                {shown ? (
                    <img
                        src={shown}
                        alt=""
                        className="max-h-16 max-w-full object-contain"
                    />
                ) : (
                    <span
                        className={`flex items-center gap-2 text-xs ${dark ? 'text-white/40' : 'text-muted-foreground'}`}
                    >
                        <ImageIcon className="size-4" />
                        No logo set
                    </span>
                )}
            </div>

            <Input
                type="file"
                accept="image/jpeg,image/png,image/webp,image/gif,image/svg+xml"
                disabled={disabled}
                onChange={(e) => onPick(e.target.files?.[0] ?? null)}
                className="file:mr-3 file:rounded file:border-0 file:bg-muted file:px-2 file:py-1 file:text-xs"
            />

            {shown && !disabled && (
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="justify-self-start text-destructive"
                    onClick={onRemove}
                >
                    <X className="size-3.5" />
                    Remove
                </Button>
            )}

            {help && (
                <p className="text-xs leading-relaxed text-muted-foreground">
                    {help}
                </p>
            )}
        </div>
    );
}
