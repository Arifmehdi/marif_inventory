import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Lock, ShieldCheck } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import roles from '@/routes/admin/roles';

type Props = {
    role: {
        id: number;
        name: string;
        description: string;
        is_protected: boolean;
        is_admin: boolean;
    };
    /** module name -> { permission name: human label } */
    catalog: Record<string, Record<string, string>>;
    assigned: string[];
};

export default function RoleEdit({ role, catalog, assigned }: Props) {
    const { data, setData, put, processing, errors, isDirty } = useForm({
        name: role.name,
        permissions: assigned,
    });

    const locked = role.is_admin;

    const toggle = (permission: string, on: boolean) => {
        setData(
            'permissions',
            on
                ? [...data.permissions, permission]
                : data.permissions.filter((p) => p !== permission),
        );
    };

    const toggleModule = (module: string, on: boolean) => {
        const names = Object.keys(catalog[module]);
        setData(
            'permissions',
            on
                ? [...new Set([...data.permissions, ...names])]
                : data.permissions.filter((p) => !names.includes(p)),
        );
    };

    return (
        <>
            <Head title={`${role.name} permissions`} />

            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    put(roles.update(role.id).url, { preserveScroll: true });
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
                        <Link href={roles.index()}>
                            <ArrowLeft className="size-4" />
                            All roles
                        </Link>
                    </Button>

                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="flex items-center gap-3">
                            <span className="flex size-11 items-center justify-center rounded-xl bg-primary/10">
                                <ShieldCheck className="size-5.5 text-primary" />
                            </span>
                            <div>
                                <h1 className="text-2xl font-semibold tracking-tight">
                                    {role.name}
                                </h1>
                                <p className="text-sm text-muted-foreground">
                                    {role.description}
                                </p>
                            </div>
                        </div>

                        {!locked && (
                            <Button
                                type="submit"
                                disabled={processing || !isDirty}
                            >
                                {processing && <Spinner />}
                                Save permissions
                            </Button>
                        )}
                    </div>
                </div>

                {locked && (
                    <div className="flex items-start gap-2.5 rounded-lg border border-amber-500/20 bg-amber-50 px-3.5 py-3 text-sm text-amber-800 dark:bg-amber-950/30 dark:text-amber-200">
                        <Lock className="mt-px size-4 shrink-0" />
                        <p>
                            The Admin role always holds every permission,
                            including any added in future updates. It cannot be
                            edited — this guarantees there is always a way back
                            into the system.
                        </p>
                    </div>
                )}

                {!role.is_protected && (
                    <div className="grid max-w-sm gap-2">
                        <Label htmlFor="name">Role name</Label>
                        <Input
                            id="name"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                        />
                        <InputError message={errors.name} />
                    </div>
                )}

                <InputError message={errors.permissions} />

                <div className="grid gap-4 lg:grid-cols-2">
                    {Object.entries(catalog).map(([module, permissions]) => {
                        const names = Object.keys(permissions);
                        const selected = names.filter((n) =>
                            data.permissions.includes(n),
                        ).length;
                        const allOn = selected === names.length;

                        return (
                            <section
                                key={module}
                                className="rounded-xl border p-5"
                            >
                                <header className="mb-4 flex items-center justify-between gap-3 border-b pb-3">
                                    <div>
                                        <h2 className="font-semibold">
                                            {module}
                                        </h2>
                                        <p className="text-xs text-muted-foreground">
                                            {selected} of {names.length}{' '}
                                            selected
                                        </p>
                                    </div>
                                    {!locked && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                toggleModule(module, !allOn)
                                            }
                                        >
                                            {allOn ? 'Clear' : 'Select all'}
                                        </Button>
                                    )}
                                </header>

                                <ul className="grid gap-3">
                                    {Object.entries(permissions).map(
                                        ([name, label]) => (
                                            <li
                                                key={name}
                                                className="flex items-start gap-3"
                                            >
                                                <Checkbox
                                                    id={name}
                                                    checked={data.permissions.includes(
                                                        name,
                                                    )}
                                                    disabled={locked}
                                                    onCheckedChange={(c) =>
                                                        toggle(name, c === true)
                                                    }
                                                    className="mt-0.5"
                                                />
                                                <Label
                                                    htmlFor={name}
                                                    className="flex-1 font-normal"
                                                >
                                                    {label}
                                                    <span className="block font-mono text-[11px] text-muted-foreground">
                                                        {name}
                                                    </span>
                                                </Label>
                                            </li>
                                        ),
                                    )}
                                </ul>
                            </section>
                        );
                    })}
                </div>
            </form>
        </>
    );
}

RoleEdit.layout = {
    breadcrumbs: [{ title: 'Roles & permissions', href: roles.index() }],
};
