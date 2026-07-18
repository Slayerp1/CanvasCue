<?php

namespace App\Http\Controllers\Projects;

use App\Domain\Projects\Actions\ArchiveProject;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Actions\RestoreProject;
use App\Domain\Projects\Actions\UpdateProject;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\StoreProjectRequest;
use App\Http\Requests\Projects\UpdateProjectRequest;
use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProjectController extends Controller
{
    public function store(StoreProjectRequest $request, Workspace $workspace, CreateProject $createProject): RedirectResponse
    {
        $createProject->handle($workspace, $request->user(), $request->validated());

        return to_route('dashboard')->with('status', 'project-created');
    }

    public function update(UpdateProjectRequest $request, Project $project, UpdateProject $updateProject): RedirectResponse
    {
        $updateProject->handle($project, $request->validated());

        return to_route('dashboard')->with('status', 'project-updated');
    }

    public function archive(Request $request, Project $project, ArchiveProject $archiveProject): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('archive', $project);

        $archiveProject->handle($project);

        return to_route('dashboard')->with('status', 'project-archived');
    }

    public function restore(Request $request, Project $project, RestoreProject $restoreProject): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('restore', $project);

        $restoreProject->handle($project);

        return to_route('dashboard')->with('status', 'project-restored');
    }
}
