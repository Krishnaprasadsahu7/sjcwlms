<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

class StudentImporter
{
    public function import(string $path): ImportResult
    {
        $result = new ImportResult;
        $rows = IOFactory::load($path)->getActiveSheet()->toArray(null, false, true, false);

        $headerMap = [];
        foreach (($rows[0] ?? []) as $i => $h) {
            $key = strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h)));
            if ($key !== '' && ! isset($headerMap[$key])) {
                $headerMap[$key] = $i;
            }
        }

        $seenRolls = [];
        $seenEmails = [];
        foreach ($rows as $index => $raw) {
            if ($index === 0) {
                continue;
            }
            $rowNumber = $index + 1;
            $cell = fn (string $k): string => isset($headerMap[$k]) ? $this->clean($raw[$headerMap[$k]] ?? '') : '';
            $name = $cell('name');
            $roll = $cell('roll_number');
            $email = strtolower($cell('email'));
            $phone = $cell('phone');
            $code = strtoupper($cell('department_code'));

            if ($name === '' && $roll === '' && $email === '' && $phone === '' && $code === '') {
                continue;
            }

            $reason = null;
            $department = null;
            if ($name === '') {
                $reason = 'Missing name';
            } elseif ($roll === '') {
                $reason = 'Missing roll number';
            } elseif (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
                $reason = 'Invalid email';
            } elseif (isset($seenRolls[strtolower($roll)]) || User::where('roll_number', $roll)->exists()) {
                $reason = 'Duplicate roll number';
            } elseif (isset($seenEmails[$email]) || User::where('email', $email)->exists()) {
                $reason = 'Duplicate email';
            } elseif ($code !== '' && ! ($department = Department::where('code', $code)->first())) {
                $reason = 'Unknown department code';
            }

            if ($reason !== null) {
                $result->skipped[] = ['row' => $rowNumber, 'reason' => $reason];

                continue;
            }

            $user = new User;
            $user->fill([
                'name' => mb_substr($name, 0, 120),
                'email' => $email,
                'roll_number' => $roll,
                'phone' => $phone !== '' ? $phone : null,
                'role' => Role::Student,
                'status' => UserStatus::Active,
                'department_id' => $department?->id,
                'password' => Str::random(40),
            ]);
            $user->save();
            try {
                Password::sendResetLink(['email' => $user->email]);
            } catch (\Throwable $e) {
                report($e);
                $result->emailFailed[] = ['row' => $rowNumber, 'email' => $user->email];
            }

            $seenRolls[strtolower($roll)] = true;
            $seenEmails[$email] = true;
            $result->created++;
        }

        return $result;
    }

    private function clean(mixed $v): string
    {
        if (is_float($v) && floor($v) === $v) {
            $v = (int) $v;
        }

        return trim((string) $v);
    }
}
