<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Canvases\Services\ClientEmailPreferences;
use App\Domain\Canvases\Services\SafeWebsiteUrl;
use App\Models\Canvas;
use App\Models\CanvasUserNotification;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdateCanvasDetails
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    public function handle(
        Canvas $canvas,
        User $actor,
        User $owner,
        string $title,
        ?SafeWebsiteUrl $url,
        string $notificationPreference,
        ?bool $clientEmailsEnabled = null,
    ): void {
        DB::transaction(function () use ($canvas, $actor, $owner, $title, $url, $notificationPreference, $clientEmailsEnabled): void {
            $previousClientEmails = data_get($canvas->settings, ClientEmailPreferences::SETTING, true) !== false;
            $previousTitle = $canvas->title;
            $previousOwnerId = $canvas->created_by_user_id;
            $previousNormalizedUrl = $canvas->normalized_url;

            $canvas->update(array_filter([
                'title' => $title,
                // Null for image/PDF canvases, which keep their uploaded file.
                'source_url' => $url?->original,
                'normalized_url' => $url?->normalized,
                'created_by_user_id' => $owner->id,
                // Per-canvas switch for emails to people outside the workspace.
                'settings' => $clientEmailsEnabled === null ? null
                    : array_merge($canvas->settings ?? [], [ClientEmailPreferences::SETTING => $clientEmailsEnabled]),
            ], fn ($value) => $value !== null));

            CanvasUserNotification::updateOrCreate(
                ['canvas_id' => $canvas->id, 'user_id' => $actor->id],
                ['notification_preference' => $notificationPreference],
            );

            $events = array_filter([
                $previousTitle !== $title ? 'canvas.renamed' : null,
                $previousOwnerId !== $owner->id ? 'canvas.owner_changed' : null,
                $url !== null && $previousNormalizedUrl !== $url->normalized ? 'canvas.source_changed' : null,
                $clientEmailsEnabled !== null && $clientEmailsEnabled !== $previousClientEmails ? 'canvas.client_emails_changed' : null,
            ]);

            foreach ($events as $event) {
                $this->recordActivity->handle(
                    $canvas->workspace_id,
                    $actor,
                    $canvas,
                    $event,
                    ['canvas_public_id' => $canvas->public_id],
                );
            }
        });
    }
}
