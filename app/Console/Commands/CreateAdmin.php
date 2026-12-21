<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * First-run setup: creates the first super admin (or promotes an existing account) without seeding.
 * The password is never printed, logged or audited.
 */
class CreateAdmin extends Command
{
    protected $signature = 'lms:create-admin
        {--name= : Full name of the new super admin}
        {--email= : Sign-in email (lower-cased)}
        {--password= : At least 12 characters with upper and lower case letters and a digit}
        {--promote : Make an existing account with this email an active super admin}';

    protected $description = 'Create the first super admin, or promote an existing account with --promote';

    public function handle(): int
    {
        // A new account is asked for in form order (name, email, password); a promotion starts from the email.
        $name = null;
        if (! $this->option('promote') && ($name = $this->value('name', 'Name')) === null) {
            return self::FAILURE;
        }

        $email = $this->value('email', 'Email');
        if ($email === null) {
            return self::FAILURE;
        }
        $email = strtolower(trim($email));
        if (! $this->valid(['email' => $email], ['email' => ['required', 'email', 'max:255']])) {
            return self::FAILURE;
        }

        $existing = User::where('email', $email)->first();
        // Students (pending sign-ups included) are never promoted: staff and learner accounts stay separate.
        if ($existing?->role === Role::Student) {
            $this->error('This is a student account. Use a different email for the super admin.');

            return self::FAILURE;
        }
        if ($existing && ! $this->option('promote')) {
            $this->error('An account with this email already exists. Use --promote to make it a super admin.');

            return self::FAILURE;
        }

        return $existing ? $this->promote($existing) : $this->create($email, $name);
    }

    private function create(string $email, ?string $name): int
    {
        $name ??= $this->value('name', 'Name');
        if ($name === null) {
            return self::FAILURE;
        }
        $name = trim($name);
        if (! $this->valid(['name' => $name], ['name' => ['required', 'string', 'max:255']])) {
            return self::FAILURE;
        }

        $password = $this->password($email, 'Password', required: true);
        if ($password === false) {
            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($name, $email, $password) {
            $user = new User([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'role' => Role::SuperAdmin,
                'status' => UserStatus::Active,
                'department_id' => null,
            ]);
            $user->email_verified_at = now();
            $user->save();
            Audit::log('admin.created_cli', $user, ['email' => $user->email]);

            return $user;
        });

        $this->info("Super admin {$user->email} created. Sign in at ".rtrim((string) config('app.url'), '/').'/login.');

        return self::SUCCESS;
    }

    private function promote(User $user): int
    {
        $password = $this->password($user->email, 'New password (leave blank to keep)', required: false);
        if ($password === false) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($user, $password) {
            $from = ['role' => $user->role->value, 'status' => $user->status->value, 'department_id' => $user->department_id];

            $user->fill(['role' => Role::SuperAdmin, 'status' => UserStatus::Active, 'department_id' => null]);
            $user->email_verified_at ??= now();
            if ($password !== null) {
                $user->password = $password;
            }
            $user->save();

            // Course assignments belong to the old department and role, as in StaffController::update.
            $courseIds = $user->assignedCourses()->pluck('courses.id')->all();
            if ($courseIds) {
                $user->assignedCourses()->detach();
            }

            Audit::log('admin.promoted_cli', $user, [
                'email' => $user->email,
                'from_role' => $from['role'],
                'from_status' => $from['status'],
                'from_department_id' => $from['department_id'],
                'course_ids_removed' => $courseIds,
                'password_changed' => $password !== null,
            ]);
        });

        $this->info("{$user->email} is now an active super admin.");

        return self::SUCCESS;
    }

    /** An option's value, else asked for when interactive; null (after an error) when it can't be had. */
    private function value(string $option, string $question): ?string
    {
        $value = $this->option($option);
        if (is_string($value) && $value !== '') {
            return $value;
        }
        if (! $this->input->isInteractive()) {
            $this->error("--{$option} is required when running without interaction.");

            return null;
        }

        return (string) $this->ask($question);
    }

    /**
     * The validated password; null means "keep" (only when not required); false means refused.
     */
    private function password(string $email, string $question, bool $required): string|false|null
    {
        $password = $this->option('password');
        if (! is_string($password) || $password === '') {
            if (! $this->input->isInteractive()) {
                if (! $required) {
                    return null;
                }
                $this->error('--password is required when running without interaction.');

                return false;
            }

            $password = (string) $this->secret($question);
            if ($password === '' && ! $required) {
                return null;
            }
            if ($password !== (string) $this->secret('Confirm password')) {
                $this->error('The passwords do not match.');

                return false;
            }
        }

        $local = Str::before($email, '@');
        $rules = ['password' => [
            'required',
            Password::min(12)->letters()->mixedCase()->numbers(),
            function (string $attribute, string $value, \Closure $fail) use ($local) {
                if (strcasecmp($value, 'password') === 0) {
                    $fail('The sample password is not allowed.');
                } elseif (mb_strlen($local) >= 3 && str_contains(strtolower($value), strtolower($local))) {
                    $fail('The password must not contain the email address name.');
                }
            },
        ]];

        return $this->valid(['password' => $password], $rules) ? $password : false;
    }

    /** Prints each validation message (never the value) and says whether the data passed. */
    private function valid(array $data, array $rules): bool
    {
        $validator = Validator::make($data, $rules);
        foreach ($validator->errors()->all() as $message) {
            $this->error($message);
        }

        return $validator->passes();
    }
}
