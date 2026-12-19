<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (User::query()->where('role', 'admin')->exists()) {
            return;
        }

        $name = config('admin.name');
        $email = config('admin.email');
        $password = config('admin.password');

        if (! is_string($name) || blank($name) || ! is_string($email) || blank($email) || ! is_string($password) || blank($password)) {
            throw new RuntimeException('Configure ADMIN_NAME, ADMIN_EMAIL, and ADMIN_PASSWORD before seeding an admin user.');
        }

        if (User::query()->where('email', $email)->exists()) {
            throw new RuntimeException('The configured admin email already belongs to a non-admin user.');
        }

        $admin = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => 'admin',
        ]);

        $admin->forceFill(['email_verified_at' => now()])->save();
    }
}
