<?php

namespace App\Http\Requests\Admin;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StaffRequest extends FormRequest
{
    private function target(): ?User
    {
        $u = $this->route('user');

        return $u instanceof User ? $u : null;
    }

    public function authorize(): bool
    {
        $target = $this->target();

        // Role/department authorization is re-checked by the controller on validated data.
        return $target ? $this->user()->can('manageStaff', $target) : $this->user()->can('viewStaff', User::class);
    }

    protected function prepareForValidation(): void
    {
        // A dept admin defaults to their own department; any other value is rejected with 403 by the controller.
        if (! $this->user()->isSuperAdmin() && ! $this->filled('department_id')) {
            $this->merge(['department_id' => $this->user()->department_id]);
        }
        if (is_string($this->input('email'))) {
            $this->merge(['email' => strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->target()?->id)],
            'role' => ['required', Rule::enum(Role::class)->only([Role::SuperAdmin, Role::DeptAdmin, Role::Faculty])],
            'department_id' => ['nullable', 'required_unless:role,super_admin', 'integer', 'exists:departments,id'],
        ];
    }
}
