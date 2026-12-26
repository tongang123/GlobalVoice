<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $rawEmail = trim((string) config('translation.admin_email', 'admin@example.com'));
        $email = strtolower($rawEmail !== '' ? $rawEmail : 'admin@example.com');

        $rawPassword = (string) config('translation.admin_password', 'password123');
        $password = $rawPassword !== '' ? $rawPassword : 'password123';

        $admin = User::firstOrNew(['email' => $email]);
        if (! $admin->exists) {
            $admin->name = 'Admin';
            $admin->password = Hash::make($password);
        }
        $admin->role = 'admin';
        $admin->save();
    }
}
