<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\DemoAccounts;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoUserSeeder extends Seeder
{
    /**
     * One sign-in-ready account per role, so every access level can be
     * checked without hand-building users first.
     *
     * The account list lives in App\Support\DemoAccounts, which the login
     * screen also reads, so the credentials shown there always match these.
     */
    public function run(): void
    {
        $password = Hash::make(DemoAccounts::password());

        foreach (DemoAccounts::all() as $account) {
            $user = User::firstOrNew(['email' => $account['email']]);

            $user->forceFill([
                'name' => $account['name'],
                'password' => $password,
                'email_verified_at' => now(),
                'is_active' => true,
            ])->save();

            $user->syncRoles([$account['role']]);
        }
    }
}
