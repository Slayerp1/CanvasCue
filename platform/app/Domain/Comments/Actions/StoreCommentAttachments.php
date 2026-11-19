<?php

namespace App\Domain\Comments\Actions;

use App\Models\Asset;
use App\Models\Comment;
use App\Models\CommentAttachment;
use App\Models\GuestIdentity;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Stores validated uploads on the private disk and links them to a comment. Call inside the comment's
 * DB transaction; if anything fails, files written so far are removed before rethrowing.
 */
class StoreCommentAttachments
{
    private const DISK = 'local';

    /**
     * @param  list<UploadedFile>  $files  already validated (type, size, count)
     */
    public function handle(Comment $comment, User|GuestIdentity $uploader, array $files): void
    {
        $written = [];

        try {
            foreach ($files as $file) {
                $mime = (string) $file->getMimeType(); // detected from contents
                abort_unless(in_array($mime, CommentAttachment::ALLOWED_MIME_TYPES, true), 422, 'Unsupported file type.');

                $extension = strtolower((string) ($file->guessExtension() ?: 'bin'));
                $path = "workspaces/{$comment->workspace_id}/comment-attachments/".Str::ulid().'.'.$extension;
                Storage::disk(self::DISK)->putFileAs(dirname($path), $file, basename($path));
                $written[] = $path;

                $asset = Asset::query()->create([
                    'workspace_id' => $comment->workspace_id,
                    'uploaded_by_user_id' => $uploader instanceof User ? $uploader->id : null,
                    'disk' => self::DISK,
                    'path' => $path,
                    'original_name' => Str::limit($this->safeName($file->getClientOriginalName()), 200, ''),
                    'mime_type' => $mime,
                    'size_bytes' => $file->getSize(),
                    'checksum' => hash_file('sha256', $file->getRealPath()),
                    'metadata' => ['purpose' => 'comment_attachment'],
                ]);

                CommentAttachment::query()->create([
                    'workspace_id' => $comment->workspace_id,
                    'comment_id' => $comment->id,
                    'asset_id' => $asset->id,
                ]);
            }
        } catch (Throwable $exception) {
            foreach ($written as $path) {
                Storage::disk(self::DISK)->delete($path);
            }
            throw $exception;
        }

        // If the surrounding transaction rolls back later, remove the files too.
        if (DB::transactionLevel() > 0) {
            DB::afterRollBack(function () use ($written): void {
                foreach ($written as $path) {
                    Storage::disk(self::DISK)->delete($path);
                }
            });
        }
    }

    private function safeName(string $name): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\]+/', '', $name) ?? '';

        return trim($name) !== '' ? trim($name) : 'attachment';
    }
}
