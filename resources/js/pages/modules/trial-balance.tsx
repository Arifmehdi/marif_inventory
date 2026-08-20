import { Head } from '@inertiajs/react';
import { CheckCircle2, ShieldAlert } from 'lucide-react';

type Props = {
    currency: string;
    rows: {
        code: string;
        name: string;
        type: string;
        debit: string;
        credit: string;
    }[];
    totals: { debit: string; credit: string; balanced: boolean };
    result: {
        income: string;
        expense: string;
        net: string;
        profitable: boolean;
    };
};

export default function TrialBalance({
    currency,
    rows,
    totals,
    result,
}: Props) {
    return (
        <>
            <Head title="Trial balance" />

            <div className="flex flex-col gap-6 p-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">
                        Trial balance
                    </h1>
                    <p className="mt-1 max-w-3xl text-sm text-muted-foreground">
                        Every account with activity, and the totals on each
                        side. In a correctly kept set of books the two columns
                        agree exactly.
                    </p>
                </div>

                <div className="grid gap-4 sm:grid-cols-3">
                    <div className="rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">
                            Total income
                        </p>
                        <p className="mt-1 text-xl font-semibold tabular-nums">
                            {currency}
                            {result.income}
                        </p>
                    </div>
                    <div className="rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">
                            Total expenses
                        </p>
                        <p className="mt-1 text-xl font-semibold tabular-nums">
                            {currency}
                            {result.expense}
                        </p>
                    </div>
                    <div className="rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">
                            {result.profitable ? 'Net profit' : 'Net loss'}
                        </p>
                        <p
                            className={`mt-1 text-xl font-semibold tabular-nums ${
                                result.profitable
                                    ? 'text-emerald-600 dark:text-emerald-400'
                                    : 'text-rose-600 dark:text-rose-400'
                            }`}
                        >
                            {currency}
                            {result.net}
                        </p>
                    </div>
                </div>

                <section className="overflow-hidden rounded-xl border">
                    <header className="flex items-center justify-between gap-3 border-b px-5 py-3.5">
                        <h2 className="text-sm font-semibold">
                            Account balances
                        </h2>
                        {totals.balanced ? (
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
                            <thead className="bg-muted/50 text-xs tracking-wide text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-3 text-left font-medium">
                                        Code
                                    </th>
                                    <th className="px-4 py-3 text-left font-medium">
                                        Account
                                    </th>
                                    <th className="px-4 py-3 text-left font-medium">
                                        Type
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Debit
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Credit
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {rows.map((row) => (
                                    <tr
                                        key={row.code}
                                        className="hover:bg-muted/30"
                                    >
                                        <td className="px-4 py-2.5 font-mono text-xs text-muted-foreground">
                                            {row.code}
                                        </td>
                                        <td className="px-4 py-2.5 font-medium">
                                            {row.name}
                                        </td>
                                        <td className="px-4 py-2.5 text-muted-foreground capitalize">
                                            {row.type}
                                        </td>
                                        <td className="px-4 py-2.5 text-right tabular-nums">
                                            {row.debit ? (
                                                <>
                                                    {currency}
                                                    {row.debit}
                                                </>
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    —
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-4 py-2.5 text-right tabular-nums">
                                            {row.credit ? (
                                                <>
                                                    {currency}
                                                    {row.credit}
                                                </>
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    —
                                                </span>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot className="border-t-2 bg-muted/30">
                                <tr className="font-semibold">
                                    <td className="px-4 py-3" colSpan={3}>
                                        Total
                                    </td>
                                    <td className="px-4 py-3 text-right tabular-nums">
                                        {currency}
                                        {totals.debit}
                                    </td>
                                    <td className="px-4 py-3 text-right tabular-nums">
                                        {currency}
                                        {totals.credit}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </section>
            </div>
        </>
    );
}
