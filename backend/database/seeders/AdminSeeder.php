<?php

namespace Database\Seeders;

use App\Models\User;
use Hash;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
      public function run(): void
    {
        $email = env('SEED_ADMIN_EMAIL');
        $password = env('SEED_ADMIN_PASSWORD');

        if (!$email || !$password) {
            throw new \RuntimeException(
                'Admin email and password are required in .env'
            );
        }

        $existingUser = User::where('email', $email)->first();

        if ($existingUser) {
            if ($existingUser->role !== 'admin') {
                throw new \RuntimeException(
                    'This email already belongs to a non-admin user.'
                );
            }

            $existingUser->password = Hash::make($password);
            $existingUser->save();
            return;
        }

        $admin = new User();

        $admin->first_name = 'System';
        $admin->last_name = 'Admin';
        $admin->email = $email;
        $admin->password = Hash::make($password);

        $admin->role = 'admin';
        $admin->status = 'active';

        $admin->gender = 'male';
        $admin->date_of_birth = '2000-01-01';
        $admin->timezone = 'Asia/Amman';

        $admin->email_verified_at = now();

        $admin->save();
    }
}
