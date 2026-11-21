<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Department;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogueController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate([
            'department' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $courses = Course::catalogue()
            ->with('department')
            ->withCount('lessons')
            ->when($data['department'] ?? null, fn ($q, $id) => $q->where('department_id', $id))
            ->when($data['q'] ?? null, fn ($q, $term) => $q->where('title', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->orderBy('title')
            ->paginate(12)
            ->withQueryString();

        $enrollments = $request->user()->enrollments()
            ->whereIn('course_id', $courses->pluck('id'))
            ->withCount(['progress as completed_count' => fn ($q) => $q->whereNotNull('completed_at')])
            ->get()->keyBy('course_id');

        return view('student.catalogue.index', [
            'courses' => $courses,
            'enrollments' => $enrollments,
            'departments' => Department::where('active', true)->orderBy('name')->get(),
        ]);
    }
}
