<?php

namespace App\Http\Controllers;

use App\Models\Deal;
use Illuminate\View\View;

class DealControllerGet extends Controller
{
    public function getDeals(): View
    {
        $this->authorize('viewAny', Deal::class);

        $deals = Deal::with([
            'lead',
            'project',
            'unit',
            'collector',
        ])
            ->orderBy('created_at', 'desc')
            ->paginate(5);

        return view('admin.deals', compact('deals'));
    }
}
