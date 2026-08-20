import { Form, Head, Link, router } from '@inertiajs/react';
import { Pencil, Plus, Trash2, UserCog } from 'lucide-react';
import { useMemo, useState } from 'react';
import InputError from '@/components/input-error';
import { LiveSearch } from '@/components/live-search';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { usePermissions } from '@/hooks/use-permissions';
import users from '@/routes/admin/users';

type UserRow = {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    roles: string[];
    created_at: string | null;
};

type Paginated<T> = {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    from: number | null;
    to: number | null;
    total: number;
};

type Props = {
    users: Paginated<UserRow>;
    roles: string[];
    filters: { search?: string; role?: string };
};

const roleTone: Record<string, string> = {
    Admin: 'bg-indigo-500/10 text-indigo-600 dark:text-indigo-400',
    Manager: 'bg-sky-500/10 text-sky-600 dark:text-sky-400',
    Accountant: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
    Storekeeper: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
    Sales: 'bg-rose-500/10 text-rose-600 dark:text-rose-400',
    Auditor: 'bg-slate-500/10 text-slate-600 dark:text-slate-400',
};

export default function UsersIndex({ users: page, roles, filters }: Props) {
    const { can } = usePermissions();
    const [editing, setEditing] = useState<UserRow | null>(null);
    const [creating, setCreating] = useState(false);
    const [confirming, setConfirming] = useState<UserRow | null>(null);

    const canManage = can('users.manage');
    const roleFilter = filters.role ?? 'all';

    /** Role dropdown only — the search box drives itself. */
    const applyRole = (role: string) => {
        router.get(
            users.index().url,
            {
                search: filters.search || undefined,
                role: role === 'all' ? undefined : role,
            },
            { preserveState: true, replace: true },
        );
    };

    const summary = useMemo(() => {
        if (page.total === 0) {
            return 'No users match this filter';
        }

        return `Showing ${page.from}–${page.to} of ${page.total}`;
    }, [page]);

    return (
        <>
            <Head title="Users" />

            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Users
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Staff accounts and the access level each one has.
                        </p>
                    </div>

                    {canManage && (
                        <Button onClick={() => setCreating(true)}>
                            <Plus className="size-4" />
                            Add user
                        </Button>
                    )}
                </div>

                {/* Filters */}
                <div className="flex flex-wrap gap-3">
                    <LiveSearch
                        value={filters.search ?? ''}
                        placeholder="Search name or email"
                        params={{ role: filters.role }}
                        only={['users', 'filters']}
                        className="flex-1 sm:max-w-xs"
                    />

                    <Select value={roleFilter} onValueChange={applyRole}>
                        <SelectTrigger className="w-48">
                            <SelectValue placeholder="All roles" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All roles</SelectItem>
                            {roles.map((role) => (
                                <SelectItem key={role} value={role}>
                                    {role}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                {/* Table */}
                <div className="overflow-hidden rounded-xl border">
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left text-xs tracking-wide text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-3 font-medium">
                                        Name
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Role
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Status
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Added
                                    </th>
                                    <th className="w-24 px-4 py-3" />
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {page.data.map((user) => (
                                    <tr
                                        key={user.id}
                                        className="hover:bg-muted/30"
                                    >
                                        <td className="px-4 py-3">
                                            <div className="font-medium">
                                                {user.name}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {user.email}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3">
                                            {user.roles.map((role) => (
                                                <span
                                                    key={role}
                                                    className={`inline-flex rounded-md px-2 py-1 text-xs font-medium ${roleTone[role] ?? 'bg-muted text-muted-foreground'}`}
                                                >
                                                    {role}
                                                </span>
                                            ))}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                variant={
                                                    user.is_active
                                                        ? 'secondary'
                                                        : 'outline'
                                                }
                                            >
                                                {user.is_active
                                                    ? 'Active'
                                                    : 'Deactivated'}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {user.created_at ?? '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            {canManage && (
                                                <div className="flex justify-end gap-1">
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        onClick={() =>
                                                            setEditing(user)
                                                        }
                                                        aria-label={`Edit ${user.name}`}
                                                    >
                                                        <Pencil className="size-4" />
                                                    </Button>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        onClick={() =>
                                                            setConfirming(user)
                                                        }
                                                        aria-label={`Delete ${user.name}`}
                                                    >
                                                        <Trash2 className="size-4 text-destructive" />
                                                    </Button>
                                                </div>
                                            )}
                                        </td>
                                    </tr>
                                ))}

                                {page.data.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={5}
                                            className="px-4 py-16 text-center"
                                        >
                                            <UserCog className="mx-auto size-8 text-muted-foreground/40" />
                                            <p className="mt-3 text-sm text-muted-foreground">
                                                No users match this filter.
                                            </p>
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm text-muted-foreground">{summary}</p>
                    <div className="flex gap-1">
                        {page.links.map((link, i) => (
                            <Button
                                key={i}
                                variant={link.active ? 'default' : 'outline'}
                                size="sm"
                                disabled={!link.url}
                                asChild={!!link.url}
                            >
                                {link.url ? (
                                    <Link
                                        href={link.url}
                                        preserveState
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
                                    />
                                ) : (
                                    <span
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
                                    />
                                )}
                            </Button>
                        ))}
                    </div>
                </div>
            </div>

            {/* Create / edit dialog */}
            <UserDialog
                key={editing?.id ?? 'new'}
                open={creating || editing !== null}
                user={editing}
                roles={roles}
                onClose={() => {
                    setCreating(false);
                    setEditing(null);
                }}
            />

            {/* Delete confirmation */}
            <Dialog
                open={confirming !== null}
                onOpenChange={(open) => !open && setConfirming(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete {confirming?.name}?</DialogTitle>
                        <DialogDescription>
                            This removes the account permanently. Deactivate the
                            user instead if you need to keep their history
                            linked to past documents.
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
                                    users.destroy(confirming.id).url,
                                    {
                                        preserveScroll: true,
                                        onFinish: () => setConfirming(null),
                                    },
                                );
                            }}
                        >
                            Delete user
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function UserDialog({
    open,
    user,
    roles,
    onClose,
}: {
    open: boolean;
    user: UserRow | null;
    roles: string[];
    onClose: () => void;
}) {
    const isEdit = user !== null;
    const [role, setRole] = useState(user?.roles[0] ?? roles[0] ?? '');
    const [isActive, setIsActive] = useState(user?.is_active ?? true);

    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        {isEdit ? `Edit ${user.name}` : 'Add user'}
                    </DialogTitle>
                    <DialogDescription>
                        {isEdit
                            ? 'Update the account details and access level.'
                            : 'Create a staff account and choose what it can reach.'}
                    </DialogDescription>
                </DialogHeader>

                <Form
                    {...(isEdit
                        ? users.update.form(user.id)
                        : users.store.form())}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">Full name</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    defaultValue={user?.name}
                                    required
                                    autoFocus
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">Email address</Label>
                                <Input
                                    id="email"
                                    name="email"
                                    type="email"
                                    defaultValue={user?.email}
                                    required
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">
                                    Password
                                    {isEdit && (
                                        <span className="font-normal text-muted-foreground">
                                            {' '}
                                            — leave blank to keep current
                                        </span>
                                    )}
                                </Label>
                                <Input
                                    id="password"
                                    name="password"
                                    type="password"
                                    autoComplete="new-password"
                                    required={!isEdit}
                                    placeholder="At least 8 characters"
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="role">Role</Label>
                                <input type="hidden" name="role" value={role} />
                                <Select value={role} onValueChange={setRole}>
                                    <SelectTrigger id="role">
                                        <SelectValue placeholder="Choose a role" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {roles.map((r) => (
                                            <SelectItem key={r} value={r}>
                                                {r}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.role} />
                            </div>

                            <div className="flex items-center gap-3 rounded-lg border p-3">
                                <input
                                    type="hidden"
                                    name="is_active"
                                    value={isActive ? 1 : 0}
                                />
                                <Checkbox
                                    id="is_active"
                                    checked={isActive}
                                    onCheckedChange={(checked) =>
                                        setIsActive(checked === true)
                                    }
                                />
                                <div>
                                    <Label
                                        htmlFor="is_active"
                                        className="font-medium"
                                    >
                                        Account is active
                                    </Label>
                                    <p className="text-xs text-muted-foreground">
                                        Deactivated users keep their records but
                                        cannot sign in.
                                    </p>
                                </div>
                            </div>
                            <InputError message={errors.is_active} />

                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={onClose}
                                >
                                    Cancel
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    {isEdit ? 'Save changes' : 'Create user'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

UsersIndex.layout = {
    breadcrumbs: [{ title: 'Users', href: users.index() }],
};
