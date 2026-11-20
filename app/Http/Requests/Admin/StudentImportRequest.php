<?php

namespace App\Http\Requests\Admin;

use App\Support\Settings;
use Illuminate\Foundation\Http\FormRequest;

class StudentImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isSuperAdmin() && (bool) Settings::get('bulk_upload_enabled');
    }

    public function rules(): array
    {
        return ['file' => ['required', 'file', 'max:5120', 'extensions:xlsx,csv']];
    }
}
