import {
    AlertTriangle,
    Banknote,
    BookOpen,
    Boxes,
    Calculator,
    Clock,
    Receipt,
    Scale,
    ShoppingCart,
    TrendingDown,
    TrendingUp,
    Truck,
    Users,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

export type StatCardData = {
    key: string;
    label: string;
    value: number;
    format: 'money' | 'number';
    icon: string;
    delta: number | null;
    tone: 'neutral' | 'positive' | 'negative' | 'warning';
};

const icons: Record<string, LucideIcon> = {
    banknote: Banknote,
    trending: TrendingUp,
    boxes: Boxes,
    users: Users,
    receipt: Receipt,
    calculator: Calculator,
    wallet: Wallet,
    alert: AlertTriangle,
    clock: Clock,
    truck: Truck,
    cart: ShoppingCart,
    book: BookOpen,
    scale: Scale,
};

const tones: Record<StatCardData['tone'], string> = {
    neutral: 'bg-muted text-foreground',
    positive: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
    negative: 'bg-rose-500/10 text-rose-600 dark:text-rose-400',
    warning: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
};

export function formatValue(
    value: number,
    format: StatCardData['format'],
    currency: string,
): string {
    if (format === 'money') {
        return (
            currency +
            new Intl.NumberFormat(undefined, {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2,
            }).format(value)
        );
    }

    return new Intl.NumberFormat(undefined, {
        maximumFractionDigits: 0,
    }).format(value);
}

export function StatCard({
    card,
    currency,
}: {
    card: StatCardData;
    currency: string;
}) {
    const Icon = icons[card.icon] ?? Boxes;
    const DeltaIcon =
        card.delta !== null && card.delta < 0 ? TrendingDown : TrendingUp;

    return (
        <div className="rounded-xl border p-5">
            <div className="flex items-start justify-between gap-3">
                <p className="text-sm text-muted-foreground">{card.label}</p>
                <span
                    className={`flex size-8 shrink-0 items-center justify-center rounded-lg ${tones[card.tone]}`}
                >
                    <Icon className="size-4" />
                </span>
            </div>

            <p className="mt-3 text-2xl font-semibold tracking-tight tabular-nums">
                {formatValue(card.value, card.format, currency)}
            </p>

            {card.delta !== null && (
                <p
                    className={`mt-1.5 flex items-center gap-1 text-xs font-medium ${
                        card.delta < 0
                            ? 'text-rose-600 dark:text-rose-400'
                            : 'text-emerald-600 dark:text-emerald-400'
                    }`}
                >
                    <DeltaIcon className="size-3.5" />
                    {card.delta > 0 ? '+' : ''}
                    {card.delta}%
                    <span className="font-normal text-muted-foreground">
                        vs previous period
                    </span>
                </p>
            )}
        </div>
    );
}
