<?php

use App\Models\Canvas;
use App\Models\Project;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

/** Batch F item 5: quick create from /on?url=… or /on/<address> (bookmarklet). */
beforeEach(function () {
    Queue::fake();
    bindCanvasUrlSafety(['example.com' => ['93.184.216.34'], 'intranet.corp' => ['10.0.0.8']]);
});

test('the link only shows a confirmation; nothing is created by opening it', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();
    $before = Canvas::query()->count();

    $this->actingAs($owner)->get('/on?url='.urlencode('https://example.com/pricing'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('canvases/quick-create')
            ->where('normalizedUrl', 'https://example.com/pricing')
            ->where('error', null)
            ->where('canCreate', true));

    expect(Canvas::query()->count())->toBe($before);
});

test('the path form accepts bare domains, folded schemes and query strings', function (string $path, string $expected) {
    [, , , , $owner] = createCommentableCanvas();

    $this->actingAs($owner)->get($path)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('normalizedUrl', $expected));
})->with([
    'bare domain' => ['/on/example.com/pricing', 'https://example.com/pricing'],
    'folded scheme' => ['/on/https:/example.com/a', 'https://example.com/a'],
    'with query' => ['/on/example.com/search?q=shoes', 'https://example.com/search?q=shoes'],
    // PHP's built-in dev server rejects this path before Laravel; real web servers pass it through.
    'host with port' => ['/on/example.com:443/x', 'https://example.com/x'],
]);

test('unsafe or private addresses show a clear message and no create form', function () {
    [, , , , $owner] = createCommentableCanvas();

    $this->actingAs($owner)->get('/on?url='.urlencode('https://intranet.corp/'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('normalizedUrl', null)
            ->where('error', 'This website resolves to a private or reserved network address.'));

    $this->actingAs($owner)->get('/on')
        ->assertInertia(fn (Assert $page) => $page->where('error', 'Enter a website URL.'));

    foreach (['javascript:alert(1)', 'ftp://example.com/file', 'file:///etc/passwd'] as $bad) {
        $this->actingAs($owner)->get('/on?url='.urlencode($bad))
            ->assertInertia(fn (Assert $page) => $page->where('normalizedUrl', null)->where('error', fn ($error) => is_string($error) && $error !== ''));
    }
});

test('existing canvases for the address are offered, only from this workspace and only ones you may see', function () {
    [$workspace, $project, $canvas, $member, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $canvas->forceFill(['normalized_url' => 'https://example.com/pricing', 'title' => 'Pricing review'])->save();
    Canvas::factory()->create([
        'workspace_id' => $workspace->id, 'project_id' => null, 'created_by_user_id' => $owner->id,
        'normalized_url' => 'https://example.com/pricing', 'title' => 'Owner private', 'is_private' => true,
    ]);
    [, , $foreign] = createCommentableCanvas();
    $foreign->forceFill(['normalized_url' => 'https://example.com/pricing', 'title' => 'Other workspace'])->save();

    $this->actingAs($member)->get('/on?url='.urlencode('https://example.com/pricing'))
        ->assertInertia(fn (Assert $page) => $page->has('existing', 1)->where('existing.0.title', 'Pricing review'));
});

test('creating opens the new canvas, optionally inside a project', function () {
    [$workspace, $project, , , $owner] = createCommentableCanvas();

    $response = $this->actingAs($owner)->post(route('quick-create.store'), ['source_url' => 'https://example.com/landing', 'title' => 'Landing']);
    $created = Canvas::query()->where('title', 'Landing')->sole();
    $response->assertRedirect('/canvases/'.$created->public_id.'/review');
    expect($created->workspace_id)->toBe($workspace->id)->and($created->project_id)->toBeNull();

    $this->actingAs($owner)->post(route('quick-create.store'), ['source_url' => 'example.com/in-project', 'project_id' => $project->public_id])
        ->assertRedirect();
    expect(Canvas::query()->where('normalized_url', 'https://example.com/in-project')->sole()->project_id)->toBe($project->id);
});

test('creating refuses unsafe addresses and projects from another workspace or archived ones', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();
    [, $foreignProject] = createCommentableCanvas();
    $archived = Project::factory()->create(['workspace_id' => $workspace->id, 'created_by_user_id' => $owner->id, 'archived_at' => now()]);
    $before = Canvas::query()->count();

    $this->actingAs($owner)->post(route('quick-create.store'), ['source_url' => 'https://intranet.corp/'])->assertSessionHasErrors('source_url');
    $this->actingAs($owner)->post(route('quick-create.store'), ['source_url' => 'https://example.com/', 'project_id' => $foreignProject->public_id])
        ->assertSessionHasErrors('project_id');
    $this->actingAs($owner)->post(route('quick-create.store'), ['source_url' => 'https://example.com/', 'project_id' => $archived->public_id])
        ->assertSessionHasErrors('project_id');

    expect(Canvas::query()->count())->toBe($before);
});

test('signed-out visitors are sent to log in first', function () {
    $this->get('/on?url='.urlencode('https://example.com/'))->assertRedirect(route('login'));
    $this->post(route('quick-create.store'), ['source_url' => 'https://example.com/'])->assertRedirect(route('login'));
});
