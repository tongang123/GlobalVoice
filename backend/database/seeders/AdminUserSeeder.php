<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('ADMIN_EMAIL', 'admin@example.com');
        $password = env('ADMIN_PASSWORD', 'password123');

        $admin = User::firstOrNew(['email' => $email]);
        if (! $admin->exists) {
            $admin->name = 'Admin';
            $admin->password = Hash::make($password);
        }
        $admin->role = 'admin';
        $admin->save();
    }
}
