<?php

namespace App\Http\Controllers;

use App\Services\PublicCatalogue;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The public home page: the course catalogue. Search and filter are plain query-string GETs. */
class HomeController extends Controller
{
    public function __invoke(Request $request, PublicCatalogue $catalogue): View
    {
        // Not validated with a redirect: a bad value on a public page is simply ignored or cut.
        $text = fn (string $key): string => is_string($value = $request->query($key)) ? mb_substr(trim($value), 0, 100) : '';
        $q = $text('q');
        $department = $text('department');

        return view('welcome', [
            'q' => $q,
            'departmentCode' => $department,
            'stats' => $catalogue->stats(),
            'justAdded' => $catalogue->justAdded(),
            'departments' => $catalogue->departments(),
            'courses' => $catalogue->courses($q, $department)
                ->appends(array_filter(['q' => $q, 'department' => $department], fn (string $v) => $v !== ''))
                ->fragment('courses'),
        ]);
    }
}
