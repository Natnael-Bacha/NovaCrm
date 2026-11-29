<?php

namespace App\Http\Controllers;

use App\Models\ImmutableActivity;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $query = ImmutableActivity::query()
            ->inLog('role_changes')
            ->with(['causer', 'subject']);

        if (! empty($filters['from_date'])) {
            $query->whereDate('created_at', '>=', $filters['from_date']);
        }

        if (! empty($filters['to_date'])) {
            $query->whereDate('created_at', '<=', $filters['to_date']);
        }

        if (! empty($filters['search'])) {
            $search = '%'.$filters['search'].'%';

            $query->where(function ($query) use ($search) {
                $query->where('ip_address', 'like', $search)
                    ->orWhere('reason', 'like', $search)
                    ->orWhere('description', 'like', $search)
                    ->orWhere('properties->full_name', 'like', $search)
                    ->orWhere('properties->email', 'like', $search)
                    ->orWhere('properties->role', 'like', $search)
                    ->orWhere('properties->from', 'like', $search)
                    ->orWhere('properties->to', 'like', $search)
                    ->orWhereHas('causer', function ($query) use ($search) {
                        $query->where('full_name', 'like', $search)
                            ->orWhere('email', 'like', $search);
                    })
                    ->orWhereHas('subject', function ($query) use ($search) {
                        $query->where('full_name', 'like', $search)
                            ->orWhere('email', 'like', $search);
                    });
            });
        }

        $activities = $query->latest()->paginate(25)->withQueryString();

        return view('admin.activity-log', compact('activities'));
    }
}
