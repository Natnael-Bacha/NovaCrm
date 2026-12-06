<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class ProjectControllerGet extends Controller
{
    public function getProjects(): View
    {

        $this->authorize('viewAny', Project::class);

        $projects = Project::paginate(5);

        return view('admin.projects', compact('projects'));
    }

    public function edit(Project $project): JsonResponse
    {
        $this->authorize('view', $project);

        return response()->json($project);
    }
}
