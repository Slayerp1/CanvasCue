<?php

namespace App\Http\Controllers\Projects;

use App\Domain\Projects\Actions\CreateProject;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\StoreProjectRequest;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;

class ProjectController extends Controller
{
    public function store(StoreProjectRequest $request, Workspace $workspace, CreateProject $createProject): RedirectResponse
    {
        $createProject->handle($workspace, $request->user(), $request->validated());

        return to_route('dashboard')->with('status', 'project-created');
    }
}
