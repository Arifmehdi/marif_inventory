<?php

namespace App\Support;

use Illuminate\Support\Facades\App;

/**
 * The seeded demo accounts, one per role.
 *
 * Both the seeder and the login screen read from here so the credentials
 * offered on screen can never drift from the ones actually created.
 */
class DemoAccounts
{
    /**
     * @return list<array{name: string, email: string, role: string, description: string}>
     */
    public static function all(): array
    {
        $domain = config('demo.domain');
        $descriptions = Permissions::descriptions();

        $roles = [
            Permissions::ADMIN => 'admin',
            Permissions::MANAGER => 'manager',
            Permissions::ACCOUNTANT => 'accountant',
            Permissions::STOREKEEPER => 'storekeeper',
            Permissions::SALES => 'sales',
            Permissions::AUDITOR => 'auditor',
        ];

        $accounts = [];

        foreach ($roles as $role => $mailbox) {
            $accounts[] = [
                'name' => $role.' User',
                'email' => $mailbox.'@'.$domain,
                'role' => $role,
                'description' => $descriptions[$role] ?? '',
            ];
        }

        return $accounts;
    }

    /**
     * The account the login form is pre-filled with.
     *
     * @return array{name: string, email: string, role: string, description: string}
     */
    public static function default(): array
    {
        return self::all()[0];
    }

    public static function password(): string
    {
        return config('demo.password');
    }

    /**
     * Whether the login screen may show demo credentials.
     *
     * Production is excluded unconditionally, so a stray DEMO_LOGIN=true in a
     * deployed .env cannot expose seeded logins on a live site.
     */
    public static function enabled(): bool
    {
        if (App::environment('production')) {
            return false;
        }

        return (bool) config('demo.enabled');
    }
}
