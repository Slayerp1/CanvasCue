<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Actions\CreateWebsiteCanvas;
use App\Domain\Canvases\Services\UnsafeWebsiteUrlException;
use App\Domain\Canvases\Services\WebsiteUrlSafety;
use App\Http\Controllers\Controller;
use App\Http\Requests\Canvases\StoreCanvasRequest;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class CanvasController extends Controller
{
    public function store(
        StoreCanvasRequest $request,
        Project $project,
        WebsiteUrlSafety $websiteUrlSafety,
        CreateWebsiteCanvas $createWebsiteCanvas,
    ): RedirectResponse {
        try {
            $safeUrl = $websiteUrlSafety->validate($request->string('source_url')->toString());
        } catch (UnsafeWebsiteUrlException $exception) {
            throw ValidationException::withMessages([
                'source_url' => $this->messageForUnsafeUrl($exception->reason),
            ]);
        }

        $createWebsiteCanvas->handle($project, $request->user(), $safeUrl, $request->validated('title'));

        return to_route('dashboard')->with('status', 'canvas-created');
    }

    private function messageForUnsafeUrl(string $reason): string
    {
        return match ($reason) {
            'empty_url' => 'Enter a website URL.',
            'invalid_url' => 'Enter a valid absolute website URL.',
            'unsupported_scheme' => 'Only HTTP and HTTPS website URLs are supported.',
            'credentials_not_allowed' => 'Website URLs cannot contain usernames or passwords.',
            'unsupported_port' => 'Only standard HTTP and HTTPS ports are supported.',
            'host_not_resolved' => 'The website host could not be resolved.',
            'blocked_ip_range' => 'This website resolves to a private or reserved network address.',
            default => 'This website URL is not safe to review.',
        };
    }
}
