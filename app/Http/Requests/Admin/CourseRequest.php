<?php

namespace App\Http\Requests\Admin;

use App\Models\Course;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CourseRequest extends FormRequest
{
    private function course(): ?Course
    {
        $c = $this->route('course');

        return $c instanceof Course ? $c : null;
    }

    public function authorize(): bool
    {
        $course = $this->course();

        return $course ? $this->user()->can('update', $course) : $this->user()->can('create', Course::class);
    }

    public function rules(): array
    {
        $rules = [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'watch_percent' => ['nullable', 'integer', 'between:0,100'],
            'cover' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ];

        // Only the super admin picks a department, and only when creating.
        if ($this->user()->isSuperAdmin() && ! $this->course()) {
            $rules['department_id'] = ['required', Rule::exists('departments', 'id')->where('active', true)];
        }

        return $rules;
    }
}
