<?php

namespace App\Domain\Notifications\Services;

use App\Domain\Notifications\Enums\EmailDeliveryMode;
use App\Models\User;
use Carbon\CarbonInterface;

class ResolveEmailDeliveryPreference
{
    public function mode(User $user, bool $forClients = false): EmailDeliveryMode
    {
        $preferences = $user->notification_preferences ?? [];
        $prefix = $forClients ? 'client_email_notification' : 'email_notification';
        $enabled = (bool) ($preferences[$prefix.'s_enabled'] ?? true);

        if (! $enabled) {
            return EmailDeliveryMode::Muted;
        }

        return match ($preferences[$prefix.'_frequency'] ?? 'every_30_minutes') {
            'instantly' => EmailDeliveryMode::Immediate,
            'every_30_minutes', 'once_per_day' => EmailDeliveryMode::Digest,
            default => EmailDeliveryMode::Muted,
        };
    }

    public function digestIsDue(User $user, CarbonInterface $now): bool
    {
        if ($this->mode($user) !== EmailDeliveryMode::Digest) {
            return false;
        }

        $lastSentAt = $user->notification_digest_sent_at;
        if ($lastSentAt === null) {
            return true;
        }

        $frequency = ($user->notification_preferences ?? [])['email_notification_frequency'] ?? 'every_30_minutes';

        if ($frequency === 'once_per_day') {
            $timezone = $user->timezone ?: 'UTC';

            return ! $lastSentAt->copy()->timezone($timezone)->isSameDay($now->copy()->timezone($timezone));
        }

        return $lastSentAt->lte($now->copy()->subMinutes(30));
    }
}
