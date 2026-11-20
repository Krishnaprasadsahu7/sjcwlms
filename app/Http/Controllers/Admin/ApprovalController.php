<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\AccountApproved;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ApprovalController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        return view('admin.approvals.index', [
            'pending' => User::with('department')->where('status', UserStatus::Pending->value)->orderBy('created_at')->get(),
        ]);
    }

    public function approve(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        abort_unless($user->status === UserStatus::Pending, 404);

        $user->forceFill(['status' => UserStatus::Active])->save();
        Audit::log('signup.approved', $user, ['email' => $user->email]);
        $user->notify(new AccountApproved);

        return back()->with('status', 'Account approved.');
    }

    public function reject(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        abort_unless($user->status === UserStatus::Pending, 404);

        $email = $user->email;
        $user->delete();
        Audit::log('signup.rejected', null, ['email' => $email]);

        return back()->with('status', 'Sign-up rejected.');
    }
}
