import { Form, Head, Link, router } from '@inertiajs/react';
import { Lock, Pencil, Plus, ShieldCheck, Trash2, Users } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import { Spinner } from '@/components/ui/spinner';
import { usePermissions } from '@/hooks/use-permissions';
import roles from '@/routes/admin/roles';

type RoleRow = {
    id: number;
    name: string;
    description: string;
    permissions_count: number;
    users_count: number;
    is_protected: boolean;
};

type Props = {
    roles: RoleRow[];
    totalPermissions: number;
};

export default function RolesIndex({ roles: rows, totalPermissions }: Props) {
    const { can } = usePermissions();
    const [creating, setCreating] = useState(false);
    const [confirming, setConfirming] = useState<RoleRow | null>(null);

    const canManage = can('roles.manage');

    return (
        <>
            <Head title="Roles & permissions" />

            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Roles &amp; permissions
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {totalPermissions} permissions across the system.
                            Each user holds exactly one role.
                        </p>
                    </div>

                    {canManage && (
                        <Button onClick={() => setCreating(true)}>
                            <Plus className="size-4" />
                            New role
                        </Button>
                    )}
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {rows.map((role) => {
                        const coverage = Math.round(
                            (role.permissions_count / totalPermissions) * 100,
                        );

                        return (
                            <div
                                key={role.id}
                                className="flex flex-col rounded-xl border p-5"
                            >
                                <div className="flex items-start justify-between gap-3">
                                    <div className="flex items-center gap-2.5">
                                        <span className="flex size-9 items-center justify-center rounded-lg bg-primary/10">
                                            <ShieldCheck className="size-4.5 text-primary" />
                                        </span>
                                        <div>
                                            <h2 className="leading-tight font-semibold">
                                                {role.name}
                                            </h2>
                                            <p className="flex items-center gap-1 text-xs text-muted-foreground">
                                                <Users className="size-3" />
                                                {role.users_count}{' '}
                                                {role.users_count === 1
                                                    ? 'user'
                                                    : 'users'}
                                            </p>
                                        </div>
                                    </div>

                                    {role.is_protected && (
                                        <Badge
                                            variant="outline"
                                            className="gap-1"
                                        >
                                            <Lock className="size-3" />
                                            Built-in
                                        </Badge>
                                    )}
                                </div>

                                <p className="mt-3 flex-1 text-sm leading-relaxed text-muted-foreground">
                                    {role.description}
                                </p>

                                <div className="mt-4">
                                    <div className="mb-1.5 flex justify-between text-xs text-muted-foreground">
                                        <span>
                                            {role.permissions_count} of{' '}
                                            {totalPermissions} permissions
                                        </span>
                                        <span>{coverage}%</span>
                                    </div>
                                    <div className="h-1.5 overflow-hidden rounded-full bg-muted">
                                        <div
                                            className="h-full rounded-full bg-primary transition-all"
                                            style={{ width: `${coverage}%` }}
                                        />
                                    </div>
                                </div>

                                {canManage && (
                                    <div className="mt-4 flex gap-2">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            className="flex-1"
                                            asChild
                                        >
                                            <Link href={roles.edit(role.id)}>
                                                <Pencil className="size-3.5" />
                                                {role.name === 'Admin'
                                                    ? 'View'
                                                    : 'Edit'}
                                            </Link>
                                        </Button>
                                        {!role.is_protected && (
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    setConfirming(role)
                                                }
                                                aria-label={`Delete ${role.name}`}
                                            >
                                                <Trash2 className="size-3.5 text-destructive" />
                                            </Button>
                                        )}
                                    </div>
                                )}
                            </div>
                        );
                    })}
                </div>
            </div>

            {/* New role */}
            <Dialog
                open={creating}
                onOpenChange={(open) => !open && setCreating(false)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>New role</DialogTitle>
                        <DialogDescription>
                            Create the role first, then choose its permissions
                            on the next screen.
                        </DialogDescription>
                    </DialogHeader>

                    <Form
                        {...roles.store.form()}
                        options={{ preserveScroll: true }}
                        onSuccess={() => setCreating(false)}
                        className="grid gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="name">Role name</Label>
                                    <Input
                                        id="name"
                                        name="name"
                                        required
                                        autoFocus
                                        placeholder="e.g. Warehouse Supervisor"
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <DialogFooter>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setCreating(false)}
                                    >
                                        Cancel
                                    </Button>
                                    <Button type="submit" disabled={processing}>
                                        {processing && <Spinner />}
                                        Create role
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>

            {/* Delete confirmation */}
            <Dialog
                open={confirming !== null}
                onOpenChange={(open) => !open && setConfirming(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete {confirming?.name}?</DialogTitle>
                        <DialogDescription>
                            This cannot be undone. Roles that still have users
                            assigned cannot be deleted.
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
                                if (!confirming) {
                                    return;
                                }

                                router.delete(
                                    roles.destroy(confirming.id).url,
                                    {
                                        preserveScroll: true,
                                        onFinish: () => setConfirming(null),
                                    },
                                );
                            }}
                        >
                            Delete role
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

RolesIndex.layout = {
    breadcrumbs: [{ title: 'Roles & permissions', href: roles.index() }],
};
