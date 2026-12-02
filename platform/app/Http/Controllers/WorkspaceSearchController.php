<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Search\Actions\SearchWorkspace;
use App\Http\Requests\SearchWorkspaceRequest;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class WorkspaceSearchController extends Controller
{
    public function __invoke(
        SearchWorkspaceRequest $request,
        Workspace $workspace,
        SearchWorkspace $searchWorkspace,
    ): JsonResponse {
        Gate::forUser($request->user())->authorize('view', $workspace);

        return response()->json($searchWorkspace->handle(
            $workspace,
            $request->user(),
            (string) $request->validated('q', ''),
            (int) $request->validated('page', 1),
            (int) $request->validated('per_page', 5),
        ));
    }
}
