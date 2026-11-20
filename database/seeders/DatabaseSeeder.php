<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Department;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Database\Seeder;

/** Manual/test-only dataset: run with `php artisan migrate:fresh --seed`. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Settings::set('college_name', 'College LMS');
        Settings::set('signup_enabled', true);
        Settings::set('allowed_email_domains', ['college.test']);

        $this->user('admin@college.test', 'Super Admin', Role::SuperAdmin, null);

        $departments = [
            'PHAR' => ['Pharmacology', 'pharm'],
            'ANAT' => ['Anatomy', 'anat'],
        ];
        $first = null;
        foreach ($departments as $code => [$name, $slug]) {
            $dept = Department::firstOrCreate(['code' => $code], ['name' => $name, 'active' => true]);
            $first ??= $dept;
            $this->user("{$slug}.admin@college.test", "{$name} Admin", Role::DeptAdmin, $dept);
            $this->user("{$slug}.faculty@college.test", "{$name} Faculty", Role::Faculty, $dept);
        }

        for ($i = 1; $i <= 10; $i++) {
            $n = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            User::firstOrCreate(['email' => "student{$n}@college.test"], [
                'name' => "Student {$n}",
                'password' => 'password',
                'email_verified_at' => now(),
                'role' => Role::Student,
                'status' => UserStatus::Active,
                'department_id' => $first->id,
                'roll_number' => "R{$n}",
            ]);
        }
    }

    private function user(string $email, string $name, Role $role, ?Department $dept): User
    {
        return User::firstOrCreate(['email' => $email], [
            'name' => $name,
            'password' => 'password',
            'email_verified_at' => now(),
            'role' => $role,
            'status' => UserStatus::Active,
            'department_id' => $dept?->id,
        ]);
    }
}
