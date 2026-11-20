<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StudentImportRequest;
use App\Services\StudentImporter;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StudentImportController extends Controller
{
    public function form(Request $request): View
    {
        $this->guard($request);

        return view('admin.students.import', ['result' => null]);
    }

    public function import(StudentImportRequest $request, StudentImporter $importer): View
    {
        $file = $request->file('file');
        $result = $importer->import($file->getRealPath());
        Audit::log('students.imported', null, [
            'created' => $result->created,
            'skipped_count' => count($result->skipped),
            'filename' => $file->getClientOriginalName(),
        ]);

        return view('admin.students.import', ['result' => $result]);
    }

    public function template(Request $request): BinaryFileResponse
    {
        $this->guard($request);

        return response()->download(resource_path('templates/students-import-template.xlsx'), 'students-import-template.xlsx');
    }

    private function guard(Request $request): void
    {
        abort_unless($request->user()->isSuperAdmin() && Settings::get('bulk_upload_enabled'), 403);
    }
}
