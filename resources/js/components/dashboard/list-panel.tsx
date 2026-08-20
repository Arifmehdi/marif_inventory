import { Image as ImageIcon, Inbox } from 'lucide-react';

export type ListRow = {
    label: string;
    meta: string;
    value: string;
    tone?: 'neutral' | 'positive' | 'negative' | 'warning';
    /** Thumbnail URL, present on product- and category-based rows. */
    image?: string | null;
};

const valueTone: Record<NonNullable<ListRow['tone']>, string> = {
    neutral: 'text-foreground',
    positive: 'text-emerald-600 dark:text-emerald-400',
    negative: 'text-rose-600 dark:text-rose-400',
    warning: 'text-amber-600 dark:text-amber-400',
};

export function ListPanel({
    title,
    rows,
    currency,
}: {
    title: string;
    rows: ListRow[];
    currency: string;
}) {
    // Only reserve the thumbnail column when this list actually carries them,
    // so text-only panels are not left with an empty gutter.
    const hasImages = rows.some((row) => row.image !== undefined);

    return (
        <section className="flex flex-col rounded-xl border">
            <header className="border-b px-5 py-3.5">
                <h2 className="text-sm font-semibold">{title}</h2>
            </header>

            {rows.length === 0 ? (
                <div className="flex flex-1 flex-col items-center justify-center px-5 py-10 text-center">
                    <Inbox className="size-7 text-muted-foreground/40" />
                    <p className="mt-2 text-sm text-muted-foreground">
                        Nothing to show yet.
                    </p>
                </div>
            ) : (
                <ul className="divide-y">
                    {rows.map((row, i) => (
                        <li
                            key={`${row.label}-${i}`}
                            className="flex items-center justify-between gap-4 px-5 py-3"
                        >
                            <div className="flex min-w-0 items-center gap-3">
                                {hasImages &&
                                    (row.image ? (
                                        <img
                                            src={row.image}
                                            alt=""
                                            loading="lazy"
                                            className="size-9 shrink-0 rounded-md border object-cover"
                                        />
                                    ) : (
                                        <span className="flex size-9 shrink-0 items-center justify-center rounded-md border border-dashed bg-muted/30">
                                            <ImageIcon className="size-4 text-muted-foreground/40" />
                                        </span>
                                    ))}

                                <div className="min-w-0">
                                    <p className="truncate text-sm font-medium">
                                        {row.label}
                                    </p>
                                    <p className="truncate text-xs text-muted-foreground">
                                        {row.meta}
                                    </p>
                                </div>
                            </div>

                            <p
                                className={`shrink-0 text-sm font-semibold tabular-nums ${valueTone[row.tone ?? 'neutral']}`}
                            >
                                {/* Money rows arrive pre-formatted; counts and
                                    day offsets already carry their own suffix. */}
                                {/^[\d,]+\.\d{2}$/.test(row.value)
                                    ? currency + row.value
                                    : row.value}
                            </p>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
