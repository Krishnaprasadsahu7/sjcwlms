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

    /** Only dept admins and the super admin choose the certificate template. */
    private function canChooseTemplate(): bool
    {
        $course = $this->course();

        return $course ? $this->user()->can('assignFaculty', $course) : $this->user()->can('create', Course::class);
    }

    protected function prepareForValidation(): void
    {
        if (! $this->canChooseTemplate()) {
            // Faculty edits never change the template; the field is silently ignored.
            $this->request->remove('template_id');
        }
    }

    public function rules(): array
    {
        $rules = [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'watch_percent' => ['nullable', 'integer', 'between:0,100'],
            'cover' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ];

        // Only the super admin picks a department, and only when creating.
        if ($this->user()->isSuperAdmin() && ! $this->course()) {
            $rules['department_id'] = ['required', Rule::exists('departments', 'id')->where('active', true)];
        }

        if ($this->canChooseTemplate()) {
            $course = $this->course();
            $departmentId = $course?->department_id
                ?? ($this->user()->isSuperAdmin() ? (int) $this->input('department_id') : $this->user()->department_id);
            $current = $course?->template_id;
            // Any non-archived template of the course's department; the current choice stays valid if archived later.
            $rules['template_id'] = ['nullable', 'integer', Rule::exists('certificate_templates', 'id')
                ->where('department_id', $departmentId)
                ->where(fn ($q) => $q->where(fn ($q) => $q->where('is_archived', false)->when($current, fn ($q) => $q->orWhere('id', $current))))];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'starts_on.required' => 'Choose the date the course starts.',
            'ends_on.required' => 'Choose the date the course ends.',
            'ends_on.after_or_equal' => "The end date can't be before the start date.",
            'template_id.exists' => "Choose a template of this course's department that is not archived.",
        ];
    }
}
