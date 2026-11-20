<?php

namespace App\Domain\Activity;

/**
 * Human-readable labels for activity event types (shared by the Activity page and the Next Steps tab).
 */
final class ActivityLabels
{
    public static function for(string $eventType): string
    {
        return match ($eventType) {
            'canvas.created' => 'Created a canvas',
            'canvas.archived' => 'Archived a canvas',
            'canvas.restored' => 'Restored a canvas',
            'canvas.deleted' => 'Deleted a canvas',
            'canvas.access_settings_changed' => 'Updated canvas access settings',
            'canvas.share_link_created' => 'Created a canvas share link',
            'canvas.share_link_revoked' => 'Revoked a canvas share link',
            'canvas.invitation_sent' => 'Sent a canvas invitation',
            'canvas.invitation_revoked' => 'Revoked a canvas invitation',
            'canvas.invitation_accepted' => 'Accepted a canvas invitation',
            'canvas.feedback_deadline_changed' => 'Changed the feedback deadline',
            'canvas.reminders_scheduled' => 'Scheduled canvas reminders',
            'canvas.reminder_deleted' => 'Deleted a scheduled reminder',
            'canvas.version_created' => 'Created a canvas version',
            'canvas.renamed' => 'Renamed a canvas',
            'canvas.owner_changed' => 'Changed the canvas owner',
            'canvas.source_changed' => 'Changed the canvas source',
            'canvas.client_emails_changed' => 'Changed client email settings',
            'canvas.images_added' => 'Added images',
            'canvas.image_replaced' => 'Replaced an image',
            'canvas.images_reordered' => 'Reordered images',
            'canvas.image_deleted' => 'Removed an image',
            'canvas.moved' => 'Moved a canvas',
            'project.created' => 'Created a project',
            'project.updated' => 'Updated a project',
            'project.archived' => 'Archived a project',
            'project.restored' => 'Restored a project',
            'workspace.invitation_sent' => 'Sent a workspace invitation',
            'workspace.invitation_revoked' => 'Revoked a workspace invitation',
            'workspace_member_joined' => 'Joined the workspace',
            'comment_thread.created' => 'Created a comment thread',
            'comment.created' => 'Replied to a comment thread',
            'comment.updated' => 'Edited a comment',
            'comment.deleted' => 'Deleted a comment',
            'comment_thread.status_updated' => 'Updated thread status',
            'comment_thread.triage_updated' => 'Updated assignment or priority',
            'review.approved' => 'Approved the canvas review',
            'review.changes_requested' => 'Requested changes on the canvas review',
            'review.reopened' => 'Reopened the canvas review',
            default => 'Recorded activity',
        };
    }
}
