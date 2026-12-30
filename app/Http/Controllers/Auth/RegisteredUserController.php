<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function create(): View
    {
        abort_unless(Settings::get('signup_enabled'), 404);

        return view('auth.register', [
            'departments' => Department::active()->orderBy('name')->get(),
            'emailDomains' => array_values(array_map('strtolower', (array) Settings::get('allowed_email_domains', []))),
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(Settings::get('signup_enabled'), 404);

        // The form asks only for the part before the @ (usually the roll number);
        // the college domain is fixed beside it. Build the full address here.
        if ($request->has('email_local')) {
            $local = trim((string) $request->input('email_local'));
            if (! preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9._-]{0,62}[A-Za-z0-9])?$/', $local)) {
                throw ValidationException::withMessages(['email' => 'Enter your roll number (letters, numbers, dot, dash or underscore; no spaces or @).']);
            }
            $allowed = array_map('strtolower', (array) Settings::get('allowed_email_domains', []));
            $domain = Str::lower(trim((string) $request->input('email_domain', '')));
            if ($domain === '' && count($allowed) === 1) {
                $domain = $allowed[0];
            }
            $request->merge(['email' => Str::lower($local).'@'.$domain]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'roll_number' => ['required', 'string', 'max:50', 'unique:users,roll_number'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'department_id' => ['nullable', Rule::exists('departments', 'id')->where('active', true)],
        ]);

        $domains = array_map('strtolower', (array) Settings::get('allowed_email_domains', []));
        $domain = Str::lower(Str::afterLast($data['email'], '@'));
        if ($domains && ! in_array($domain, $domains, true)) {
            throw ValidationException::withMessages(['email' => 'Please use your college email address.']);
        }

        $user = new User([
            'name' => $data['name'],
            'roll_number' => $data['roll_number'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'department_id' => $data['department_id'] ?? null,
        ]);
        $needsApproval = (bool) Settings::get('signup_requires_approval');
        $user->forceFill(['role' => Role::Student, 'status' => $needsApproval ? UserStatus::Pending : UserStatus::Active])->save();

        event(new Registered($user));

        return redirect('/login')->with('status', $needsApproval
            ? 'Thanks! Your account is awaiting approval.'
            : 'Your account is ready. You can log in now.');
    }
}
