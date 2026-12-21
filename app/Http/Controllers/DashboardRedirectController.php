<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** GET /dashboard: students go to their area, staff to the admin area. */
class DashboardRedirectController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        return redirect($request->user()->role === Role::Student ? '/student' : '/admin');
    }
}
