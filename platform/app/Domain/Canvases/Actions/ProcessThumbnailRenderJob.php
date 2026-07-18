<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Canvases\Services\TargetHttpClient;
use App\Domain\Canvases\Services\UnsafeWebsiteUrlException;
use App\Models\RenderJob;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Str;
use Throwable;

class ProcessThumbnailRenderJob
{
    public function __construct(
        private readonly TargetHttpClient $targetHttpClient,
        private readonly MarkRenderJobRunning $markRunning,
        private readonly MarkRenderJobSucceeded $markSucceeded,
        private readonly MarkRenderJobFailed $markFailed,
    ) {}

    public function handle(RenderJob $renderJob): RenderJob
    {
        $this->markRunning->handle($renderJob);

        try {
            $startedAt = microtime(true);
            $fetchResult = $this->targetHttpClient->fetch($renderJob->target_url);

            if ($fetchResult->status < 200 || $fetchResult->status >= 400) {
                return $this->markFailed->handle(
                    $renderJob,
                    'TARGET_HTTP_'.$fetchResult->status,
                    'The target page returned HTTP '.$fetchResult->status.'.',
                    retryable: $fetchResult->status >= 500,
                );
            }

            return $this->markSucceeded->handle($renderJob, [
                'final_url' => $fetchResult->finalUrl->normalized,
                'title' => $this->extractTitle($fetchResult->body),
                'timing_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ]);
        } catch (UnsafeWebsiteUrlException $exception) {
            return $this->markFailed->handle(
                $renderJob,
                'TARGET_'.$exception->reason,
                $this->safeMessageForUnsafeReason($exception->reason),
                retryable: false,
            );
        } catch (ConnectionException) {
            return $this->markFailed->handle(
                $renderJob,
                'TARGET_CONNECTION_FAILED',
                'The target page could not be reached.',
                retryable: true,
            );
        } catch (Throwable) {
            return $this->markFailed->handle(
                $renderJob,
                'TARGET_RENDER_FAILED',
                'The target page could not be processed safely.',
                retryable: true,
            );
        }
    }

    private function extractTitle(string $html): ?string
    {
        if (! preg_match('/<title\b[^>]*>(.*?)<\/title>/is', $html, $matches)) {
            return null;
        }

        $title = html_entity_decode(strip_tags($matches[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $title = preg_replace('/\s+/', ' ', $title);

        if (! is_string($title)) {
            return null;
        }

        $title = trim($title);

        return $title === '' ? null : Str::limit($title, 255, '');
    }

    private function safeMessageForUnsafeReason(string $reason): string
    {
        return match ($reason) {
            'blocked_ip_range' => 'The target URL resolves to a blocked network range.',
            'too_many_redirects' => 'The target page redirected too many times.',
            'invalid_redirect' => 'The target page returned an invalid redirect.',
            'unsupported_scheme' => 'The target URL must use HTTP or HTTPS.',
            'unsupported_port' => 'The target URL uses an unsupported port.',
            'embedded_credentials' => 'The target URL cannot include credentials.',
            'unresolved_host' => 'The target host could not be resolved.',
            default => 'The target URL did not pass CanvasCue safety checks.',
        };
    }
}
