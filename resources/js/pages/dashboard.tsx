import { Head, usePage } from '@inertiajs/react';
import { CheckCircle2, ShieldAlert } from 'lucide-react';
import { ListPanel } from '@/components/dashboard/list-panel';
import type { ListRow } from '@/components/dashboard/list-panel';
import { StatCard } from '@/components/dashboard/stat-card';
import type { StatCardData } from '@/components/dashboard/stat-card';
import { TrendChart } from '@/components/dashboard/trend-chart';
import type { TrendPoint } from '@/components/dashboard/trend-chart';
import { Badge } from '@/components/ui/badge';
import { Skeleton } from '@/components/ui/skeleton';
import { dashboard } from '@/routes';

type TrialBalance = {
    rows: { type: string; debit: string; credit: string }[];
    totalDebit: string;
    totalCredit: string;
    balanced: boolean;
};

type DashboardData = {
    role: string;
    headline: string;
    currency: string;
    windowDays: number;
    cards: StatCardData[];
    salesTrend: TrendPoint[] | null;
    lists: Record<string, ListRow[]>;
    trialBalance?: TrialBalance;
};

type Props = {
    dashboard?: DashboardData;
};

export default function Dashboard({ dashboard: data }: Props) {
    const { auth } = usePage().props;
    const firstName = auth?.user?.name?.split(' ')[0] ?? 'there';

    if (!data) {
        return (
            <>
                <Head title="Dashboard" />
                <div className="grid gap-4 p-4 md:grid-cols-2 xl:grid-cols-4">
                    {Array.from({ length: 4 }).map((_, i) => (
                        <Skeleton key={i} className="h-32 rounded-xl" />
                    ))}
                    <Skeleton className="h-72 rounded-xl md:col-span-2 xl:col-span-4" />
                </div>
            </>
        );
    }

    return (
        <>
            <Head title="Dashboard" />

            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div className="flex items-center gap-2.5">
                            <h1 className="text-2xl font-semibold tracking-tight">
                                Welcome back, {firstName}
                            </h1>
                            <Badge variant="secondary">{data.role}</Badge>
                        </div>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {data.headline}
                        </p>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        Figures cover the last {data.windowDays} days
                    </p>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {data.cards.map((card) => (
                        <StatCard
                            key={card.key}
                            card={card}
                            currency={data.currency}
                        />
                    ))}
                </div>

                {data.salesTrend && (
                    <TrendChart
                        series={data.salesTrend}
                        currency={data.currency}
                        title="Sales"
                        subtitle={`Daily totals over the last ${data.windowDays} days`}
                    />
                )}

                {data.trialBalance && (
                    <TrialBalancePanel
                        data={data.trialBalance}
                        currency={data.currency}
                    />
                )}

                <div className="grid gap-4 lg:grid-cols-2">
                    {Object.entries(data.lists).map(([title, rows]) => (
                        <ListPanel
                            key={title}
                            title={title}
                            rows={rows}
                            currency={data.currency}
                        />
                    ))}
                </div>
            </div>
        </>
    );
}

function TrialBalancePanel({
    data,
    currency,
}: {
    data: TrialBalance;
    currency: string;
}) {
    return (
        <section className="rounded-xl border">
            <header className="flex items-center justify-between gap-3 border-b px-5 py-3.5">
                <h2 className="text-sm font-semibold">Trial balance</h2>
                {data.balanced ? (
                    <span className="flex items-center gap-1.5 text-xs font-medium text-emerald-600 dark:text-emerald-400">
                        <CheckCircle2 className="size-3.5" />
                        Debits equal credits
                    </span>
                ) : (
                    <span className="flex items-center gap-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">
                        <ShieldAlert className="size-3.5" />
                        Out of balance
                    </span>
                )}
            </header>

            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead className="text-left text-xs tracking-wide text-muted-foreground uppercase">
                        <tr>
                            <th className="px-5 py-2.5 font-medium">
                                Account type
                            </th>
                            <th className="px-5 py-2.5 text-right font-medium">
                                Debit
                            </th>
                            <th className="px-5 py-2.5 text-right font-medium">
                                Credit
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {data.rows.map((row) => (
                            <tr key={row.type}>
                                <td className="px-5 py-2.5">{row.type}</td>
                                <td className="px-5 py-2.5 text-right tabular-nums">
                                    {currency}
                                    {row.debit}
                                </td>
                                <td className="px-5 py-2.5 text-right tabular-nums">
                                    {currency}
                                    {row.credit}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                    <tfoot className="border-t-2">
                        <tr className="font-semibold">
                            <td className="px-5 py-2.5">Total</td>
                            <td className="px-5 py-2.5 text-right tabular-nums">
                                {currency}
                                {data.totalDebit}
                            </td>
                            <td className="px-5 py-2.5 text-right tabular-nums">
                                {currency}
                                {data.totalCredit}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
};
