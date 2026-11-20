<?php

namespace App\Enums;

enum Role: string
{
    case SuperAdmin = 'super_admin';
    case DeptAdmin = 'dept_admin';
    case Faculty = 'faculty';
    case Student = 'student';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::DeptAdmin => 'Department Admin',
            self::Faculty => 'Faculty',
            self::Student => 'Student',
        };
    }
}
