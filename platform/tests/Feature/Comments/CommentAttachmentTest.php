<?php

use App\Models\Canvas;
use App\Models\CanvasShareLink;
use App\Models\Comment;
use App\Models\CommentAttachment;
use App\Models\CommentThread;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function attachmentAnchor(): array
{
    return ['normalized' => ['x' => 0.5, 'y' => 0.5], 'viewport' => ['width' => 1200, 'height' => 800]];
}

function postThreadWithFiles($test, $user, Canvas $canvas, array $files, string $visibility = 'public')
{
    return $test->actingAs($user)->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
        'body' => 'See attached.',
        'visibility' => $visibility,
        'anchor' => attachmentAnchor(),
        'attachments' => $files,
    ]);
}

beforeEach(fn () => Storage::fake('local'));

test('members attach files to a comment; they are stored privately and listed on the comment', function () {
    [, , $canvas, $member] = createCommentableCanvas();

    postThreadWithFiles($this, $member, $canvas, [UploadedFile::fake()->image('hero.png', 40, 40)])->assertSessionHasNoErrors();

    $attachment = CommentAttachment::query()->with('asset')->sole();
    Storage::disk('local')->assertExists($attachment->asset->path);
    expect($attachment->asset->path)->toStartWith("workspaces/{$canvas->workspace_id}/comment-attachments/")
        ->and($attachment->asset->mime_type)->toBe('image/png')
        ->and($attachment->asset->original_name)->toBe('hero.png');

    $thread = CommentThread::query()->sole();
    $this->actingAs($member)
        ->getJson(route('review.comment-threads.show', $thread->public_id))
        ->assertJsonPath('thread.comments.0.attachments.0.id', $attachment->public_id)
        ->assertJsonPath('thread.comments.0.attachments.0.isImage', true);
});

test('downloads are authorized and sent with defensive headers', function () {
    [, , $canvas, $member] = createCommentableCanvas();
    postThreadWithFiles($this, $member, $canvas, [UploadedFile::fake()->create('notes.pdf', 20, 'application/pdf')]);
    $attachment = CommentAttachment::query()->sole();

    $response = $this->actingAs($member)->get(route('review.attachments.show', $attachment->public_id));
    $response->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Type', 'application/pdf');
    expect($response->headers->get('Content-Disposition'))->toStartWith('attachment')
        ->and($response->headers->get('Content-Security-Policy'))->toContain('sandbox');

    $this->actingAs(createOutsider())->get(route('review.attachments.show', $attachment->public_id))->assertForbidden();
});

test('dangerous or disguised files are rejected', function (UploadedFile $file) {
    [, , $canvas, $member] = createCommentableCanvas();

    postThreadWithFiles($this, $member, $canvas, [$file])->assertSessionHasErrors('attachments.0');

    expect(CommentThread::query()->count())->toBe(0)
        ->and(CommentAttachment::query()->count())->toBe(0);
})->with([
    'svg' => fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
    // Built from a real temp file so the type is sniffed from its contents (fake files trust the extension).
    'html renamed to png' => function () {
        $path = tempnam(sys_get_temp_dir(), 'att');
        file_put_contents($path, '<!doctype html><html><body><script>alert(1)</script></body></html>');

        return new UploadedFile($path, 'photo.png', null, null, true);
    },
    'oversized' => fn () => UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf'),
]);

test('at most five files per comment', function () {
    [, , $canvas, $member] = createCommentableCanvas();
    $files = array_map(fn ($i) => UploadedFile::fake()->image("shot{$i}.png", 10, 10), range(1, 6));

    postThreadWithFiles($this, $member, $canvas, $files)->assertSessionHasErrors('attachments');
    expect(CommentAttachment::query()->count())->toBe(0);
});

test('guests download public attachments via their link, never team-only ones or other canvases', function () {
    [, , $canvas, $member, $owner] = createCommentableCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK])->save();
    CanvasShareLink::query()->create(['canvas_id' => $canvas->id, 'token_hash' => hash('sha256', 'att-guest'), 'created_by_user_id' => $owner->id]);

    postThreadWithFiles($this, $member, $canvas, [UploadedFile::fake()->image('public.png', 10, 10)]);
    postThreadWithFiles($this, $member, $canvas, [UploadedFile::fake()->image('internal.png', 10, 10)], 'team');
    $public = CommentAttachment::query()->whereHas('asset', fn ($q) => $q->where('original_name', 'public.png'))->sole();
    $internal = CommentAttachment::query()->whereHas('asset', fn ($q) => $q->where('original_name', 'internal.png'))->sole();

    [, , $otherCanvas, , $otherOwner] = createCommentableCanvas();
    $otherCanvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK])->save();
    CanvasShareLink::query()->create(['canvas_id' => $otherCanvas->id, 'token_hash' => hash('sha256', 'other-guest'), 'created_by_user_id' => $otherOwner->id]);

    auth()->logout();
    $this->get("/guest/c/att-guest/attachments/{$public->public_id}")->assertOk();
    $this->get("/guest/c/att-guest/attachments/{$internal->public_id}")->assertNotFound();
    $this->get("/guest/c/other-guest/attachments/{$public->public_id}")->assertNotFound();
});

test('attachments of deleted comments are no longer served', function () {
    [, , $canvas, $member] = createCommentableCanvas();
    postThreadWithFiles($this, $member, $canvas, [UploadedFile::fake()->image('gone.png', 10, 10)]);
    $attachment = CommentAttachment::query()->sole();
    Comment::query()->whereKey($attachment->comment_id)->update(['deleted_at' => now()]);

    $this->actingAs($member)->get(route('review.attachments.show', $attachment->public_id))->assertNotFound();
});
