import { Form, Head } from '@inertiajs/react';
import { CheckCircle2, FlaskConical } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import PasskeyVerify from '@/components/passkey-verify';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type DemoAccount = {
    name: string;
    email: string;
    role: string;
    description: string;
};

type Props = {
    status?: string;
    canResetPassword: boolean;
    /** Only sent in local/demo builds — null everywhere else. */
    demo?: {
        password: string;
        accounts: DemoAccount[];
    } | null;
};

export default function Login({ status, canResetPassword, demo }: Props) {
    // Pre-filled from the seeded administrator when demo mode is on, so the
    // form can be submitted without typing anything.
    const [email, setEmail] = useState(demo?.accounts[0]?.email ?? '');
    const [password, setPassword] = useState(demo?.password ?? '');
    const [activeRole, setActiveRole] = useState(
        demo?.accounts[0]?.role ?? null,
    );

    const selectAccount = (account: DemoAccount) => {
        setEmail(account.email);
        setPassword(demo?.password ?? '');
        setActiveRole(account.role);
    };

    return (
        <>
            <Head title="Log in" />

            {status && (
                <div className="mb-6 flex items-start gap-2.5 rounded-lg border border-emerald-600/20 bg-emerald-50 px-3.5 py-3 text-sm font-medium text-emerald-700 dark:border-emerald-400/20 dark:bg-emerald-950/40 dark:text-emerald-300">
                    <CheckCircle2 className="mt-px size-4 shrink-0" />
                    {status}
                </div>
            )}

            <PasskeyVerify />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-5">
                            <div className="grid gap-2">
                                <Label htmlFor="email">Email address</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    name="email"
                                    required
                                    autoFocus
                                    tabIndex={1}
                                    autoComplete="email"
                                    placeholder="you@company.com"
                                    value={email}
                                    onChange={(e) => setEmail(e.target.value)}
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <div className="flex items-center">
                                    <Label htmlFor="password">Password</Label>
                                    {canResetPassword && (
                                        <TextLink
                                            href={request()}
                                            className="ml-auto text-sm"
                                            tabIndex={5}
                                        >
                                            Forgot password?
                                        </TextLink>
                                    )}
                                </div>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    tabIndex={2}
                                    autoComplete="current-password"
                                    placeholder="••••••••"
                                    value={password}
                                    onChange={(e) =>
                                        setPassword(e.target.value)
                                    }
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="flex items-center space-x-3">
                                <Checkbox
                                    id="remember"
                                    name="remember"
                                    tabIndex={3}
                                    defaultChecked
                                />
                                <Label
                                    htmlFor="remember"
                                    className="font-normal text-muted-foreground"
                                >
                                    Keep me signed in on this device
                                </Label>
                            </div>

                            <Button
                                type="submit"
                                size="lg"
                                className="mt-1 w-full"
                                tabIndex={4}
                                disabled={processing}
                                data-test="login-button"
                            >
                                {processing && <Spinner />}
                                Log in
                            </Button>
                        </div>

                        <div className="text-center text-sm text-muted-foreground">
                            Don&apos;t have an account?{' '}
                            <TextLink href={register()} tabIndex={5}>
                                Create one
                            </TextLink>
                        </div>
                    </>
                )}
            </Form>

            {demo && (
                <div className="mt-8 rounded-xl border border-dashed p-4">
                    <div className="flex items-center gap-2">
                        <FlaskConical className="size-4 text-muted-foreground" />
                        <p className="text-sm font-medium">Demo accounts</p>
                    </div>
                    <p className="mt-1 text-xs text-muted-foreground">
                        The form is filled with the administrator. Pick another
                        role to sign in as, then press Log in. Password for all
                        of them is{' '}
                        <code className="rounded bg-muted px-1 py-0.5 font-mono">
                            {demo.password}
                        </code>
                        .
                    </p>

                    <div className="mt-3 flex flex-wrap gap-1.5">
                        {demo.accounts.map((account) => (
                            <button
                                key={account.role}
                                type="button"
                                onClick={() => selectAccount(account)}
                                title={account.description}
                                className={`rounded-md border px-2.5 py-1 text-xs font-medium transition-colors ${
                                    activeRole === account.role
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'hover:bg-accent hover:text-accent-foreground'
                                }`}
                            >
                                {account.role}
                            </button>
                        ))}
                    </div>
                </div>
            )}
        </>
    );
}

Login.layout = {
    title: 'Sign in to your workspace',
    description:
        'Enter your credentials to reach your stock, invoices and ledger.',
};
