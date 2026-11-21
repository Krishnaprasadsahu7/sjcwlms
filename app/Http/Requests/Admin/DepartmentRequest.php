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
        if (! $this->department()) {
            // A new department has no templates yet.
            $this->request->remove('default_template_id');
        }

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

        if ($department = $this->department()) {
            $current = $department->default_template_id;
            // Non-archived templates of this department; the current default stays valid if archived later.
            $rules['default_template_id'] = ['sometimes', 'nullable', 'integer', Rule::exists('certificate_templates', 'id')
                ->where('department_id', $department->id)
                ->where(fn ($q) => $q->where(fn ($q) => $q->where('is_archived', false)->when($current, fn ($q) => $q->orWhere('id', $current))))];
        }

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

    public function messages(): array
    {
        return ['default_template_id.exists' => 'Choose a template of this department that is not archived.'];
    }
}
