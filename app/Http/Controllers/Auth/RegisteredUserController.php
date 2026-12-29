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

        return view('auth.register', ['departments' => Department::active()->orderBy('name')->get()]);
    }

    /**
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(Settings::get('signup_enabled'), 404);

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
