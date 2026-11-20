<?php

namespace App\Http\Requests\Admin;

use App\Models\Department;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DepartmentRequest extends FormRequest
{
    private function department(): ?Department
    {
        $d = $this->route('department');

        return $d instanceof Department ? $d : null;
    }

    public function authorize(): bool
    {
        $user = $this->user();
        $department = $this->department();

        return $department ? $user->can('update', $department) : $user->can('create', Department::class);
    }

    protected function prepareForValidation(): void
    {
        if (! $this->user()->isSuperAdmin()) {
            // Name, code and active are super-admin only; silently ignored.
            $this->request->remove('name');
            $this->request->remove('code');
            $this->request->remove('active');

            return;
        }

        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
        // Default to active only on create; on update an absent field leaves it untouched.
        if ($this->has('active')) {
            $this->merge(['active' => $this->boolean('active')]);
        } elseif (! $this->department()) {
            $this->merge(['active' => true]);
        }
    }

    public function rules(): array
    {
        $rules = [
            'default_watch_percent' => ['sometimes', 'integer', 'between:0,100'],
            'default_pass_percent' => ['sometimes', 'integer', 'between:1,100'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ];

        if ($this->user()->isSuperAdmin()) {
            $rules['name'] = ['required', 'string', 'max:120'];
            $rules['code'] = [
                'required', 'regex:/^[A-Za-z0-9]{2,10}$/',
                Rule::unique('departments', 'code')->ignore($this->department()?->id),
            ];
            $rules['active'] = ['boolean'];
        }

        return $rules;
    }
}
