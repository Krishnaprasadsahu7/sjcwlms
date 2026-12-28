<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class QuestionImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The lesson quiz upload has no {course} in its URL.
        return $this->user()->can('update', $this->route('course') ?? $this->route('lesson')->course);
    }

    public function rules(): array
    {
        return ['file' => ['required', 'file', 'max:5120', 'extensions:xlsx,csv']];
    }
}
