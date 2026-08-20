import { useMemo, useState } from 'react';

export type TrendPoint = {
    date: string;
    label: string;
    total: number;
};

/**
 * Daily sales as a plain bar chart.
 *
 * Drawn with divs rather than a charting library so the bundle stays small and
 * the bars inherit the theme's colours in both light and dark mode.
 */
export function TrendChart({
    series,
    currency,
    title,
    subtitle,
}: {
    series: TrendPoint[];
    currency: string;
    title: string;
    subtitle?: string;
}) {
    const [hovered, setHovered] = useState<number | null>(null);

    const { max, total, average } = useMemo(() => {
        const values = series.map((p) => p.total);
        const sum = values.reduce((a, b) => a + b, 0);

        return {
            max: Math.max(...values, 1),
            total: sum,
            average: values.length ? sum / values.length : 0,
        };
    }, [series]);

    const money = (v: number) =>
        currency +
        new Intl.NumberFormat(undefined, {
            maximumFractionDigits: 0,
        }).format(v);

    const active = hovered !== null ? series[hovered] : null;

    return (
        <section className="rounded-xl border p-5">
            <header className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="font-semibold">{title}</h2>
                    {subtitle && (
                        <p className="text-sm text-muted-foreground">
                            {subtitle}
                        </p>
                    )}
                </div>
                <div className="text-right">
                    <p className="text-xl font-semibold tabular-nums">
                        {active ? money(active.total) : money(total)}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        {active ? active.label : 'period total'}
                    </p>
                </div>
            </header>

            <div
                className="mt-6 flex h-40 items-end gap-1"
                onMouseLeave={() => setHovered(null)}
            >
                {series.map((point, i) => {
                    const height = Math.max((point.total / max) * 100, 1.5);

                    return (
                        <div
                            key={point.date}
                            className="group relative flex h-full flex-1 items-end"
                            onMouseEnter={() => setHovered(i)}
                        >
                            <div
                                className={`w-full rounded-t transition-colors ${
                                    hovered === i
                                        ? 'bg-primary'
                                        : 'bg-primary/35 group-hover:bg-primary/60'
                                }`}
                                style={{ height: `${height}%` }}
                                role="img"
                                aria-label={`${point.label}: ${money(point.total)}`}
                            />
                        </div>
                    );
                })}
            </div>

            <div className="mt-2 flex justify-between border-t pt-2 text-xs text-muted-foreground">
                <span>{series[0]?.label}</span>
                <span>daily average {money(average)}</span>
                <span>{series[series.length - 1]?.label}</span>
            </div>
        </section>
    );
}
