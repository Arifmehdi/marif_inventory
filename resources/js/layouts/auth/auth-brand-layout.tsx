import { Link, usePage } from '@inertiajs/react';
import {
    BookOpenCheck,
    Boxes,
    ScanLine,
    ShieldCheck,
    Warehouse,
} from 'lucide-react';
import { AppearanceToggle } from '@/components/appearance-toggle';
import { BrandLogo, useHasLogo } from '@/components/brand-logo';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

const highlights = [
    {
        icon: Warehouse,
        title: 'Multi-warehouse stock',
        description:
            'Live quantities per location, with transfers that keep both sides in sync.',
    },
    {
        icon: ScanLine,
        title: 'Batch, expiry & serials',
        description:
            'Trace every unit from purchase to sale, and catch expiring stock early.',
    },
    {
        icon: BookOpenCheck,
        title: 'Double-entry books',
        description:
            'Every movement posts a journal entry, so your ledger always balances.',
    },
];

export default function AuthBrandLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    const { name } = usePage().props;
    const hasLogo = useHasLogo();

    return (
        <div className="grid min-h-svh lg:grid-cols-[1.05fr_1fr]">
            {/* Brand panel — decorative, hidden on small screens */}
            <div className="relative hidden overflow-hidden bg-slate-950 p-10 lg:flex lg:flex-col xl:p-14">
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-0"
                >
                    <div className="absolute -top-32 -left-24 size-[34rem] rounded-full bg-indigo-500/25 blur-3xl" />
                    <div className="absolute -right-32 -bottom-24 size-[30rem] rounded-full bg-emerald-400/20 blur-3xl" />
                    <div className="absolute inset-0 bg-[linear-gradient(to_right,rgba(255,255,255,0.05)_1px,transparent_1px),linear-gradient(to_bottom,rgba(255,255,255,0.05)_1px,transparent_1px)] [mask-image:radial-gradient(ellipse_at_center,black,transparent_75%)] bg-[size:56px_56px]" />
                </div>

                <Link
                    href={home()}
                    className="relative z-10 flex items-center gap-3 text-white"
                >
                    {hasLogo ? (
                        <BrandLogo
                            on="dark"
                            className="h-10 w-auto max-w-[13rem] object-contain"
                        />
                    ) : (
                        <span className="flex size-10 items-center justify-center rounded-xl bg-white/10 ring-1 ring-white/20 backdrop-blur">
                            <BrandLogo fallbackClassName="size-5 fill-current text-white" />
                        </span>
                    )}
                    {!hasLogo && (
                        <span className="text-lg font-semibold tracking-tight">
                            {name}
                        </span>
                    )}
                </Link>

                <div className="relative z-10 mt-auto mb-auto max-w-md py-12">
                    <span className="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-white/80 ring-1 ring-white/15">
                        <Boxes className="size-3.5" />
                        Inventory &amp; accounting, unified
                    </span>

                    <h2 className="mt-6 text-4xl leading-tight font-semibold tracking-tight text-balance text-white xl:text-5xl">
                        Know your stock. Trust your numbers.
                    </h2>
                    <p className="mt-4 text-base leading-relaxed text-pretty text-white/60">
                        One system for warehouses, purchasing, sales and the
                        general ledger — so counting stock and closing the books
                        stop being two separate jobs.
                    </p>

                    <ul className="mt-10 space-y-5">
                        {highlights.map((item) => (
                            <li key={item.title} className="flex gap-4">
                                <span className="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-lg bg-white/10 ring-1 ring-white/15">
                                    <item.icon className="size-4.5 text-white" />
                                </span>
                                <div>
                                    <p className="font-medium text-white">
                                        {item.title}
                                    </p>
                                    <p className="mt-0.5 text-sm leading-relaxed text-white/55">
                                        {item.description}
                                    </p>
                                </div>
                            </li>
                        ))}
                    </ul>
                </div>

                <p className="relative z-10 flex items-center gap-2 text-sm text-white/45">
                    <ShieldCheck className="size-4" />
                    Role-based access with a full audit trail on every entry.
                </p>
            </div>

            {/* Form panel */}
            <div className="flex flex-col bg-background px-6 py-10 sm:px-10">
                {/* The mobile logo and the theme switch share this row; on
                    desktop the logo is hidden and the switch stays right. */}
                <div className="flex items-center justify-between gap-2">
                    <Link
                        href={home()}
                        className="flex items-center gap-2.5 lg:hidden"
                    >
                        {hasLogo ? (
                            <BrandLogo className="h-9 w-auto max-w-[10rem] object-contain" />
                        ) : (
                            <>
                                <span className="flex size-9 items-center justify-center rounded-lg bg-primary/10">
                                    <BrandLogo fallbackClassName="size-4.5 fill-current text-primary" />
                                </span>
                                <span className="font-semibold tracking-tight">
                                    {name}
                                </span>
                            </>
                        )}
                    </Link>

                    <div className="ml-auto">
                        <AppearanceToggle />
                    </div>
                </div>

                <div className="mx-auto flex w-full max-w-sm flex-1 flex-col justify-center py-10">
                    <div className="mb-8 space-y-2">
                        <h1 className="text-2xl font-semibold tracking-tight text-balance">
                            {title}
                        </h1>
                        <p className="text-sm leading-relaxed text-pretty text-muted-foreground">
                            {description}
                        </p>
                    </div>

                    {children}
                </div>

                <p className="text-center text-xs text-muted-foreground">
                    &copy; {new Date().getFullYear()} {name}
                </p>
            </div>
        </div>
    );
}
