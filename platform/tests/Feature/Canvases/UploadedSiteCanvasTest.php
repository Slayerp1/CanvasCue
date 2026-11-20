<?php

use App\Domain\Canvases\Services\ReviewProxyOrigin;
use App\Models\Canvas;
use App\Models\CanvasShareLink;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/** ADR-011: uploaded static sites, unpacked safely and served only from the proxy origin. */
beforeEach(fn () => Storage::fake('local'));

/** @param  array<string, string>  $files  zip entry name => contents */
function siteZip(array $files, string $name = 'site.zip'): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'site').'.zip';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $entry => $contents) {
        $zip->addFromString($entry, $contents);
    }
    $zip->close();

    return new UploadedFile($path, $name, 'application/zip', null, true);
}

function defaultSite(string $heading = 'Hello site'): UploadedFile
{
    return siteZip([
        'build/index.html' => "<!doctype html><html><head><link rel=\"stylesheet\" href=\"style.css\"></head><body><h1>{$heading}</h1><script src=\"app.js\"></script></body></html>",
        'build/about.html' => '<html><body>About us</body></html>',
        'build/style.css' => 'h1{color:teal}',
        'build/app.js' => 'console.log(1)',
        'build/shell.php' => '<?php echo 1;',
        '__MACOSX/build/._index.html' => 'junk',
        'build/.env' => 'SECRET=1',
    ]);
}

function uploadSite($test, $user, $workspace, UploadedFile $file)
{
    return $test->actingAs($user)->post(route('workspaces.canvases.upload', $workspace->public_id), ['file' => $file]);
}

function siteHost(Canvas $canvas, string $kind = ReviewProxyOrigin::KIND_MEMBER): string
{
    return 'http://'.app(ReviewProxyOrigin::class)->hostLabel($canvas, $kind).'.proxy.test';
}

test('a zipped site becomes a site canvas; the top folder is flattened and only web files are kept', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();

    uploadSite($this, $owner, $workspace, defaultSite())->assertSessionHasNoErrors();

    $canvas = Canvas::query()->where('type', Canvas::TYPE_SITE)->sole();
    $site = $canvas->sourceAsset->metadata['site'];
    expect($canvas->title)->toBe('site')
        ->and($canvas->normalized_url)->toBe('')
        ->and($site['entry'])->toBe('index.html')
        ->and($site['files'])->toBe(4)
        ->and($site['skipped'])->toBe(3);
    $files = collect(Storage::disk('local')->allFiles($site['root']))->map(fn ($file) => substr($file, strlen($site['root']) + 1))->sort()->values()->all();
    expect($files)->toBe(['about.html', 'app.js', 'index.html', 'style.css']);
});

test('the proxy origin serves the files with the bridge, safe headers and no cookies', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();
    uploadSite($this, $owner, $workspace, defaultSite());
    $canvas = Canvas::query()->where('type', Canvas::TYPE_SITE)->sole();
    $frame = ['Sec-Fetch-Dest' => 'iframe'];

    $page = $this->get(siteHost($canvas).'/', $frame)->assertOk()
        ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
        ->assertHeader('Content-Security-Policy', "frame-ancestors http://localhost; worker-src 'none'")
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertSee('<h1>Hello site</h1>', false)
        ->assertSee('canvascue.target-bridge', false);
    expect($page->headers->getCookies())->toBe([]);

    $this->get(siteHost($canvas).'/style.css', ['Sec-Fetch-Dest' => 'style'])->assertOk()->assertHeader('Content-Type', 'text/css; charset=UTF-8')
        ->assertDontSee('canvascue.target-bridge', false);
    $this->get(siteHost($canvas).'/about', $frame)->assertOk()->assertSee('About us');
    // Unknown extension-less pages fall back to the entry page (single-page app routing).
    $this->get(siteHost($canvas).'/pricing/team', $frame)->assertOk()->assertSee('Hello site');
    $this->get(siteHost($canvas).'/missing.css', ['Sec-Fetch-Dest' => 'style'])->assertNotFound();
    $this->get(siteHost($canvas).'/shell.php', $frame)->assertNotFound();
    $this->get(siteHost($canvas).'/%2e%2e/%2e%2e/.env', $frame)->assertNotFound();
});

test('uploaded pages cannot be opened as a standalone page, only inside the review frame', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();
    uploadSite($this, $owner, $workspace, defaultSite());
    $canvas = Canvas::query()->where('type', Canvas::TYPE_SITE)->sole();

    $this->get(siteHost($canvas).'/', ['Sec-Fetch-Dest' => 'document'])->assertForbidden()->assertDontSee('Hello site');
    $this->post(siteHost($canvas).'/', [], ['Sec-Fetch-Dest' => 'iframe'])->assertStatus(405);
    $this->get('http://'.strtolower($canvas->public_id).'-m0-forged.proxy.test/', ['Sec-Fetch-Dest' => 'iframe'])->assertNotFound();
});

test('the review page frames the site from the proxy origin; guests only while guest access is open', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();
    uploadSite($this, $owner, $workspace, defaultSite());
    $canvas = Canvas::query()->where('type', Canvas::TYPE_SITE)->sole();

    $this->actingAs($owner)->get(route('canvases.review', $canvas->public_id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canvas.review.target.proxy.reason', 'uploaded_site')
            ->where('canvas.review.target.proxy.src', fn (string $src) => str_contains($src, '.proxy.test/') && str_contains($src, strtolower($canvas->public_id).'-m'))
            ->where('canvas.asset', null));

    $this->get(siteHost($canvas, ReviewProxyOrigin::KIND_GUEST).'/', ['Sec-Fetch-Dest' => 'iframe'])->assertNotFound();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK])->save();
    CanvasShareLink::query()->create(['canvas_id' => $canvas->id, 'token_hash' => hash('sha256', 'site-guest'), 'created_by_user_id' => $owner->id]);
    $this->get(siteHost($canvas, ReviewProxyOrigin::KIND_GUEST).'/', ['Sec-Fetch-Dest' => 'iframe'])->assertOk()->assertSee('Hello site');
});

test('unsafe or oversized archives are refused or cleaned', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();

    // Zip slip and absolute paths are never written; the rest of the site still imports.
    uploadSite($this, $owner, $workspace, siteZip([
        'index.html' => '<p>ok</p>',
        '../evil.html' => 'x',
        '/etc/evil.html' => 'x',
        'a/../../evil2.html' => 'x',
    ]))->assertSessionHasNoErrors();
    expect(collect(Storage::disk('local')->allFiles())->filter(fn ($file) => str_contains($file, 'evil'))->all())->toBe([]);

    uploadSite($this, $owner, $workspace, siteZip(['style.css' => 'a{}']))->assertSessionHasErrors('file');
    uploadSite($this, $owner, $workspace, siteZip(['index.html' => str_repeat('0', 25 * 1024 * 1024 + 1)]))->assertSessionHasErrors('file');
    $many = collect(range(1, 501))->mapWithKeys(fn ($i) => ["p{$i}.html" => 'x'])->all();
    uploadSite($this, $owner, $workspace, siteZip($many))->assertSessionHasErrors('file');

    expect(Canvas::query()->where('type', Canvas::TYPE_SITE)->count())->toBe(1);
    // Failed imports leave no unpacked files behind.
    $roots = collect(Storage::disk('local')->directories('workspaces/'.$workspace->id.'/sites'));
    expect($roots)->toHaveCount(1);
});

test('a single html file works, and a new version serves the new files', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();
    $html = UploadedFile::fake()->createWithContent('landing.html', '<html><body><h1>First draft</h1></body></html>');
    uploadSite($this, $owner, $workspace, $html)->assertSessionHasNoErrors();
    $canvas = Canvas::query()->where('type', Canvas::TYPE_SITE)->sole();
    expect($canvas->title)->toBe('landing');
    $this->get(siteHost($canvas).'/', ['Sec-Fetch-Dest' => 'iframe'])->assertSee('First draft');

    // Absolute app URL: after a request to the proxy host, route() and relative paths resolve on that host.
    $this->actingAs($owner)->post(rtrim(config('app.url'), '/').route('canvases.versions.store', $canvas->public_id, false), ['file' => defaultSite('Second draft')])
        ->assertRedirect();
    $this->get(siteHost($canvas->refresh()).'/', ['Sec-Fetch-Dest' => 'iframe'])->assertSee('Second draft');
});

test('without a proxy domain, sites are refused rather than served from the app origin', function () {
    config(['canvascue.proxy.domain' => null]);
    [$workspace, , , , $owner] = createCommentableCanvas();

    uploadSite($this, $owner, $workspace, defaultSite())->assertSessionHasErrors(['file' => 'Uploaded sites need the review proxy domain (CANVASCUE_PROXY_DOMAIN). Ask your administrator to set it up.']);
    expect(Canvas::query()->where('type', Canvas::TYPE_SITE)->count())->toBe(0);
});

test('people outside the workspace cannot upload sites into it, and the dashboard filters sites', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();
    uploadSite($this, createOutsider(), $workspace, defaultSite())->assertForbidden();
    uploadSite($this, $owner, $workspace, defaultSite());

    $this->actingAs($owner)->get(route('dashboard', ['canvas_type' => 'site']))
        ->assertInertia(fn (Assert $page) => $page->has('unassignedCanvases', 1)->where('unassignedCanvases.0.canvasType', 'site'));
});
