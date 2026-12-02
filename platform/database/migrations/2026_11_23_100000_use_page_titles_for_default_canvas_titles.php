<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Website canvases were named after their domain, and the page title the renderer read never
 * replaced it. Give canvases that still have that default name the title from their latest
 * successful thumbnail, (the page's own <title>) instead of "staging.screenroot.com".
 * Titles someone typed are left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('canvases')->orderBy('id')->select(['id', 'title', 'source_url'])->chunkById(200, function ($canvases): void {
            foreach ($canvases as $canvas) {
                $host = parse_url((string) $canvas->source_url, PHP_URL_HOST);
                if (! in_array($canvas->title, [null, '', $canvas->source_url, $host], true)) {
                    continue;
                }

                $result = DB::table('render_jobs')
                    ->where('canvas_id', $canvas->id)
                    ->where('type', 'thumbnail')
                    ->where('status', 'succeeded')
                    ->orderByDesc('id')
                    ->value('result');
                $title = is_string($result) ? (json_decode($result, true)['title'] ?? null) : null;

                if (is_string($title) && trim($title) !== '') {
                    DB::table('canvases')->where('id', $canvas->id)->update(['title' => mb_substr(trim($title), 0, 255)]);
                }
            }
        });
    }

    public function down(): void
    {
        // Not reversible: the previous titles were just the domain and are not kept.
    }
};
