<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\View\View;

class UserControllerGet extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', User::class);

        $supervisors = User::supervisorsUsers()
            ->select('id', 'full_name')
            ->orderBy('full_name')
            ->get();

        $agents = User::where('role', 'agent')
            ->select('id', 'full_name')
            ->orderBy('full_name')
            ->get();

        $teams = User::orderBy('created_at', 'desc')
            ->paginate(5);

        return view('admin.team', compact(
            'supervisors',
            'teams',
            'agents'
        ));
    }
}
