<?php

use App\Domain\LinkScanner\ExtractPageLinks;
use App\Models\CommentThread;
use App\Models\LinkIssue;
use App\Models\LinkScan;
use App\Models\WorkspaceMember;
use Database\Factories\CommentThreadFactory;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    bindCanvasUrlSafety([
        'site.example' => ['93.184.216.34'],
        'down.example' => ['93.184.216.35'],
        'intranet.example' => ['10.0.0.5'],
    ]);
});

function scannableCanvas(string $role = WorkspaceMember::ROLE_OWNER): array
{
    $result = createCommentableCanvas($role);
    $result[2]->update(['type' => 'website', 'source_url' => 'https://site.example/', 'normalized_url' => 'https://site.example/']);

    return $result;
}

function fakeSite(): void
{
    $home = <<<'HTML'
        <html><body>
          <nav id="main-nav"><a href="/about">About</a> <a href="/old-pricing">Pricing</a></nav>
          <main><p><a href="https://down.example/report.pdf">Annual report</a></p>
            <a href="https://intranet.example/wiki">Wiki</a>
            <a href="mailto:hi@site.example">Email</a> <a href="#top">Top</a> <a href="javascript:void(0)">JS</a>
          </main>
        </body></html>
        HTML;

    Http::fake([
        'https://site.example/' => Http::response($home, 200, ['Content-Type' => 'text/html']),
        'https://site.example/about' => Http::response('<a href="/team">Team</a>', 200),
        'https://site.example/old-pricing' => Http::response('', 404),
        'https://site.example/team' => Http::response('', 200),
        'https://down.example/*' => Http::response('', 503),
        '*' => Http::response('', 200),
    ]);
}

test('extracts absolute http links with text and a selector, skipping non-web links', function () {
    $links = (new ExtractPageLinks)->handle(
        '<body><div id="hero"><p><a href="../a/b?x=1#frag">Go</a></p></div><a href="//cdn.example/x">CDN</a><a href="tel:1">Call</a></body>',
        'https://site.example/docs/page',
    );

    expect($links)->toHaveCount(2)
        ->and($links[0])->toBe(['url' => 'https://site.example/a/b?x=1', 'text' => 'Go', 'selector' => '#hero > p:nth-of-type(1) > a:nth-of-type(1)'])
        ->and($links[1]['url'])->toBe('https://cdn.example/x')
        ->and($links[1]['selector'])->toBe('body > a:nth-of-type(1)');
});

test('a scan finds 404s and server errors, and never requests private hosts', function () {
    [, , $canvas, , $owner] = scannableCanvas();
    fakeSite();

    $this->actingAs($owner)->postJson(route('canvases.link-scan.store', $canvas->public_id))
        ->assertStatus(202)
        ->assertJsonPath('scan.status', 'done')
        ->assertJsonPath('scan.pagesScanned', 1)
        ->assertJsonCount(2, 'issues')
        ->assertJsonPath('issues.0.url', 'https://site.example/old-pricing')
        ->assertJsonPath('issues.0.statusCode', 404)
        ->assertJsonPath('issues.0.text', 'Pricing')
        ->assertJsonPath('issues.0.selector', '#main-nav > a:nth-of-type(2)')
        ->assertJsonPath('issues.0.pagePath', '/')
        ->assertJsonPath('issues.1.url', 'https://down.example/report.pdf')
        ->assertJsonPath('issues.1.statusCode', 503);

    Http::assertNotSent(fn (ClientRequest $request) => str_contains($request->url(), 'intranet.example'));
    Http::assertNotSent(fn (ClientRequest $request) => str_starts_with($request->url(), 'mailto'));
});

test('pages with comments are scanned too', function () {
    [, , $canvas, , $owner] = scannableCanvas();
    fakeSite();
    CommentThread::factory()->create(['canvas_id' => $canvas->id, 'workspace_id' => $canvas->workspace_id, 'project_id' => $canvas->project_id, 'anchor' => ['route' => ['path' => '/about']]]);

    $this->actingAs($owner)->postJson(route('canvases.link-scan.store', $canvas->public_id))
        ->assertJsonPath('scan.pagesScanned', 2);

    Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://site.example/team');
})->skip(fn () => ! class_exists(CommentThreadFactory::class), 'No CommentThread factory');

test('fixing an issue creates a pinned comment with the suggested URL', function () {
    [, , $canvas, , $owner] = scannableCanvas();
    fakeSite();
    $this->actingAs($owner)->postJson(route('canvases.link-scan.store', $canvas->public_id));
    $issue = LinkIssue::query()->where('url', 'https://site.example/old-pricing')->sole();

    $response = $this->actingAs($owner)->postJson(route('link-issues.fix', $issue->public_id), ['suggested_url' => 'https://site.example/pricing'])
        ->assertOk()
        ->assertJsonCount(1, 'issues');

    $thread = CommentThread::query()->where('public_id', $response->json('threadId'))->sole();
    expect($thread->anchor['element']['selector'])->toBe('#main-nav > a:nth-of-type(2)')
        ->and($thread->anchor['route']['path'])->toBe('/')
        ->and($thread->labels)->toBe(['Broken link'])
        ->and($thread->comments()->first()->body)->toContain('https://site.example/old-pricing')
        ->toContain('HTTP 404')
        ->toContain('Suggested fix: change it to https://site.example/pricing')
        ->and($issue->fresh()->fixed_at)->not->toBeNull();

    $this->actingAs($owner)->postJson(route('link-issues.fix', $issue->public_id))->assertStatus(409);
});

test('dismissed issues disappear; only one scan runs at a time', function () {
    [, , $canvas, , $owner] = scannableCanvas();
    fakeSite();
    $this->actingAs($owner)->postJson(route('canvases.link-scan.store', $canvas->public_id));
    $issue = LinkIssue::query()->firstOrFail();

    $this->actingAs($owner)->postJson(route('link-issues.dismiss', $issue->public_id))->assertOk()->assertJsonCount(1, 'issues');

    $canvas->refresh();
    LinkScan::query()->create(['workspace_id' => $canvas->workspace_id, 'canvas_id' => $canvas->id, 'status' => 'running']);
    $this->actingAs($owner)->postJson(route('canvases.link-scan.store', $canvas->public_id))->assertStatus(409)->assertJsonPath('code', 'scan_in_progress');
});

test('outsiders cannot see, start or fix scans; extension-only canvases cannot be scanned', function () {
    [, , $canvas, , $owner] = scannableCanvas();
    fakeSite();
    $this->actingAs($owner)->postJson(route('canvases.link-scan.store', $canvas->public_id));
    $issue = LinkIssue::query()->firstOrFail();
    $outsider = createOutsider();

    $this->actingAs($outsider)->getJson(route('canvases.link-scan.show', $canvas->public_id))->assertForbidden();
    $this->actingAs($outsider)->postJson(route('canvases.link-scan.store', $canvas->public_id))->assertForbidden();
    $this->actingAs($outsider)->postJson(route('link-issues.fix', $issue->public_id))->assertForbidden();
    $this->actingAs($outsider)->postJson(route('link-issues.dismiss', $issue->public_id))->assertForbidden();
    $this->app['auth']->forgetGuards();
    $this->postJson(route('canvases.link-scan.store', $canvas->public_id))->assertUnauthorized();

    $canvas->update(['settings' => ['extension_only' => true]]);
    $this->actingAs($owner)->postJson(route('canvases.link-scan.store', $canvas->public_id))->assertNotFound();
});
