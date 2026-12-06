<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Unit;
use Illuminate\View\View;

class UnitControllerGet extends Controller
{
    public function getUnits(): View
    {

        $this->authorize('viewAny', Unit::class);

        $units = Unit::paginate(5);
        $projects = Project::all();

        return view('admin.units', compact('units', 'projects'));
    }
}
