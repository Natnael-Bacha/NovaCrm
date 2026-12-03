<?php

namespace App\Http\Controllers;

use App\Models\ImmutableActivity;
use App\Services\ActivityLogCryptography;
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
            ->whereIn('log_name', ['audit', 'role_changes'])
            ->with(['causer', 'subject']);

        if (! empty($filters['from_date'])) {
            $query->whereDate('created_at', '>=', $filters['from_date']);
        }

        if (! empty($filters['to_date'])) {
            $query->whereDate('created_at', '<=', $filters['to_date']);
        }

        if (! empty($filters['search'])) {
            $search = '%'.$filters['search'].'%';
            $searchHashes = app(ActivityLogCryptography::class)->searchHashes($filters['search']);

            $query->where(function ($query) use ($search, $searchHashes) {
                $query->where('event', 'like', $search)
                    ->orWhere('log_name', 'like', $search);

                if ($searchHashes !== []) {
                    $query->orWhere(function ($query) use ($searchHashes) {
                        foreach ($searchHashes as $hash) {
                            $query->where('search_index', 'like', '%'.$hash.'%');
                        }
                    });
                }
            });
        }

        $activities = $query->latest()->paginate(25)->withQueryString();

        return view('admin.activity-log', compact('activities'));
    }
}
