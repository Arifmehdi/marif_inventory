import { Head, Link, useForm } from '@inertiajs/react';
import {
    Book,
    Boxes,
    Building2,
    CheckCircle2,
    Circle,
    Globe,
    HardDrive,
    Link2,
    Receipt,
    Server,
    Trash2,
    TriangleAlert,
    XCircle,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

type Check = {
    key: string;
    label: string;
    status: 'ok' | 'warning' | 'fail' | 'info';
    detail: string;
    fix: string | null;
};

type Props = {
    storage: Check[];
    environment: Check[];
    tabs: { key: string; label: string; icon: string; href: string }[];
    linkExists: boolean;
};

const tabIcons: Record<string, LucideIcon> = {
    building: Building2,
    globe: Globe,
    boxes: Boxes,
    receipt: Receipt,
    book: Book,
    server: Server,
};

const statusIcon: Record<Check['status'], LucideIcon> = {
    ok: CheckCircle2,
    warning: TriangleAlert,
    fail: XCircle,
    info: Circle,
};

const statusTone: Record<Check['status'], string> = {
    ok: 'text-emerald-600 dark:text-emerald-400',
    warning: 'text-amber-600 dark:text-amber-400',
    fail: 'text-rose-600 dark:text-rose-400',
    info: 'text-muted-foreground',
};

export default function System({
    storage,
    environment,
    tabs,
    linkExists,
}: Props) {
    const failures = [...storage, ...environment].filter(
        (c) => c.status === 'fail',
    ).length;

    return (
        <>
            <Head title="System" />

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
                    <nav
                        className="flex gap-1 overflow-x-auto lg:flex-col lg:overflow-visible"
                        aria-label="Settings sections"
                    >
                        {tabs.map((tab) => {
                            const Icon = tabIcons[tab.icon] ?? Building2;
                            const active = tab.key === 'system';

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

                    <div className="grid min-w-0 gap-6">
                        <Summary failures={failures} />

                        <CheckList
                            title="Uploads &amp; storage"
                            description="Why an uploaded image might not appear. Each item is checked separately, since the browser reports every cause as the same broken image."
                            checks={storage}
                        />

                        <CheckList
                            title="Environment"
                            description="What this server provides, and what the application needs from it."
                            checks={environment}
                        />

                        <Actions linkExists={linkExists} />
                    </div>
                </div>
            </div>
        </>
    );
}

function Summary({ failures }: { failures: number }) {
    if (failures === 0) {
        return (
            <div className="flex items-start gap-2.5 rounded-xl border border-emerald-600/20 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-200">
                <CheckCircle2 className="mt-px size-4 shrink-0" />
                <p>
                    No problems found. If images still fail to load, the web
                    server is most likely refusing the request before it reaches
                    the application — check the rewrite rules for a blocked
                    <code className="mx-1 font-mono text-xs">/storage</code>
                    path.
                </p>
            </div>
        );
    }

    return (
        <div className="flex items-start gap-2.5 rounded-xl border border-rose-600/20 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:bg-rose-950/30 dark:text-rose-200">
            <XCircle className="mt-px size-4 shrink-0" />
            <p>
                {failures} problem{failures === 1 ? '' : 's'} found. Each is
                listed below with what to do about it.
            </p>
        </div>
    );
}

function CheckList({
    title,
    description,
    checks,
}: {
    title: string;
    description: string;
    checks: Check[];
}) {
    return (
        <section className="rounded-xl border">
            <header className="border-b px-6 py-4">
                <h2 className="font-semibold">{title}</h2>
                <p className="mt-0.5 text-sm text-muted-foreground">
                    {description}
                </p>
            </header>

            <ul className="divide-y">
                {checks.map((check) => {
                    const Icon = statusIcon[check.status];

                    return (
                        <li key={check.key} className="flex gap-3 px-6 py-3.5">
                            <Icon
                                className={`mt-0.5 size-4 shrink-0 ${statusTone[check.status]}`}
                            />

                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                                    <p className="text-sm font-medium">
                                        {check.label}
                                    </p>
                                    <p className="font-mono text-xs break-all text-muted-foreground">
                                        {check.detail}
                                    </p>
                                </div>

                                {check.fix && (
                                    <p className="mt-1.5 text-xs leading-relaxed text-amber-700 dark:text-amber-300">
                                        {check.fix}
                                    </p>
                                )}
                            </div>
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}

function Actions({ linkExists }: { linkExists: boolean }) {
    // Typed with the error key the server may return, so the failure
    // message can be surfaced rather than silently dropped.
    const link = useForm<{ system?: string }>({});
    const caches = useForm<{ system?: string }>({});

    return (
        <section className="rounded-xl border">
            <header className="border-b px-6 py-4">
                <h2 className="font-semibold">Maintenance</h2>
                <p className="mt-0.5 text-sm text-muted-foreground">
                    The two things that usually need doing after deploying to a
                    server without terminal access.
                </p>
            </header>

            <div className="divide-y">
                <div className="flex flex-wrap items-center justify-between gap-4 px-6 py-4">
                    <div className="min-w-0">
                        <p className="flex items-center gap-2 text-sm font-medium">
                            <Link2 className="size-4 text-muted-foreground" />
                            Storage link
                        </p>
                        <p className="mt-0.5 text-xs leading-relaxed text-muted-foreground">
                            {linkExists
                                ? 'Recreate the link between public/storage and the uploads folder. Safe to run again; no files are touched.'
                                : 'Uploaded images cannot be served until this link exists.'}
                        </p>
                        <InputError message={link.errors.system} />
                    </div>

                    <Button
                        variant="outline"
                        disabled={link.processing}
                        onClick={() =>
                            link.post('/settings/system/storage-link', {
                                preserveScroll: true,
                            })
                        }
                    >
                        {link.processing && <Spinner />}
                        <HardDrive className="size-4" />
                        {linkExists ? 'Recreate link' : 'Create storage link'}
                    </Button>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-4 px-6 py-4">
                    <div className="min-w-0">
                        <p className="flex items-center gap-2 text-sm font-medium">
                            <Trash2 className="size-4 text-muted-foreground" />
                            Clear caches
                        </p>
                        <p className="mt-0.5 text-xs leading-relaxed text-muted-foreground">
                            Drops the cached configuration, routes and views.
                            Run this after changing the environment file — stale
                            configuration is the usual reason a change appears
                            to have no effect.
                        </p>
                        <InputError message={caches.errors.system} />
                    </div>

                    <Button
                        variant="outline"
                        disabled={caches.processing}
                        onClick={() =>
                            caches.post('/settings/system/clear-caches', {
                                preserveScroll: true,
                            })
                        }
                    >
                        {caches.processing && <Spinner />}
                        <Trash2 className="size-4" />
                        Clear caches
                    </Button>
                </div>
            </div>
        </section>
    );
}
