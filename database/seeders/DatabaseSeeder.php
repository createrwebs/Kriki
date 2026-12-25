<?php

namespace Database\Seeders;

use App\Entitlement\PlanAssigner;
use App\Enums\UserStatus;
use App\Models\AccessRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AccessControlSeeder::class,
            EntitlementSeeder::class,
            LanguageSeeder::class,
        ]);

        // An owner account is created only when its login is given in the
        // environment; the web installer is the normal way to make one.
        $email = (string) env('SEED_OWNER_EMAIL', '');
        $password = (string) env('SEED_OWNER_PASSWORD', '');
        if ($email !== '' && $password !== '') {
            $this->ensureOwner($email, 'Admin', 'admin', $password);
        }
    }

    private function ensureOwner(string $email, string $name, string $username, string $password): User
    {
        $role = AccessRole::query()->where('slug', 'owner')->firstOrFail();
        $user = User::query()->firstOrNew(['email' => $email]);
        $creating = ! $user->exists;

        if (blank($user->public_id)) {
            $user->public_id = (string) Str::ulid();
        }

        $usernameTaken = User::query()
            ->where('username', $username)
            ->when($user->exists, fn ($query) => $query->whereKeyNot($user->id))
            ->exists();

        $user->fill([
            'name' => $name,
            'username' => $usernameTaken ? Str::slug($username.'-owner') : $username,
            'access_role_id' => $role->id,
            'status' => UserStatus::Active,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ]);

        if ($creating || blank($user->getRawOriginal('password'))) {
            $user->password = $password;
        }

        $user->save();

        app(PlanAssigner::class)->assignBySlug($user->fresh(), 'agency');

        return $user->fresh();
    }
}
