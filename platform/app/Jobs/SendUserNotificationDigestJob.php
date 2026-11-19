<?php

namespace App\Jobs;

use App\Domain\Notifications\Enums\EmailDeliveryMode;
use App\Domain\Notifications\Services\NotificationDeliveryTelemetry;
use App\Domain\Notifications\Services\ResolveEmailDeliveryPreference;
use App\Mail\DigestMailable;
use App\Models\Canvas;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendUserNotificationDigestJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 1800;

    public function __construct(public readonly int $userId) {}

    public function uniqueId(): string
    {
        return (string) $this->userId;
    }

    /** @return array<int, WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('notification-digest-'.$this->userId))->expireAfter(900)];
    }

    public function handle(
        ResolveEmailDeliveryPreference $preferences,
        NotificationDeliveryTelemetry $telemetry,
    ): void {
        $user = User::query()->find($this->userId);
        $cutoff = now();

        if (! $user || $preferences->mode($user) !== EmailDeliveryMode::Digest || ! $preferences->digestIsDue($user, $cutoff)) {
            return;
        }

        $notifications = $user->unreadNotifications()
            ->when($user->notification_digest_sent_at, fn ($query, $lastSentAt) => $query->where('created_at', '>', $lastSentAt))
            ->where('created_at', '<=', $cutoff)
            ->oldest('created_at')
            ->limit(100)
            ->get();

        $digests = $notifications
            ->filter(fn ($notification): bool => $this->isStillAuthorized($user, $notification->data))
            ->map(fn ($notification): string => $this->safeLabel($notification->data))
            ->filter()
            ->values()
            ->all();

        if ($digests !== []) {
            Mail::to($user->email)->send(new DigestMailable($user, $digests));
        }

        $user->forceFill(['notification_digest_sent_at' => $cutoff])->save();
        $telemetry->succeeded('digest', ['user_public_id' => $user->public_id], count($digests));
    }

    public function failed(Throwable $exception): void
    {
        $user = User::query()->find($this->userId);
        app(NotificationDeliveryTelemetry::class)->failed(
            'digest',
            ['user_public_id' => $user?->public_id],
            $exception,
        );
    }

    /** @param array<string, mixed> $data */
    private function isStillAuthorized(User $user, array $data): bool
    {
        $canvasPublicId = data_get($data, 'canvas_public_id');
        if (is_string($canvasPublicId)) {
            $canvas = Canvas::query()->with(['workspace', 'project'])->where('public_id', $canvasPublicId)->first();

            return $canvas !== null && $user->can('view', $canvas);
        }

        $workspacePublicId = data_get($data, 'workspace_public_id');
        if (is_string($workspacePublicId)) {
            $workspace = Workspace::query()->where('public_id', $workspacePublicId)->first();

            return $workspace !== null && $user->belongsToWorkspace($workspace);
        }

        return false;
    }

    /** @param array<string, mixed> $data */
    private function safeLabel(array $data): string
    {
        $label = trim((string) data_get($data, 'label', ''));
        $actor = trim((string) data_get($data, 'actor_name', ''));

        if ($label === '') {
            return '';
        }

        return $actor !== '' ? $actor.' — '.$label : $label;
    }
}
