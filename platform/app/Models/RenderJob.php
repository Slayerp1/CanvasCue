<?php

namespace App\Models;

use Database\Factories\RenderJobFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class RenderJob extends Model
{
    /** @use HasFactory<RenderJobFactory> */
    use HasFactory;

    public const TYPE_THUMBNAIL = 'thumbnail';

    public const TYPE_COMMENT_SCREENSHOT = 'comment_screenshot';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_RUNNING = 'running';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'public_id',
        'workspace_id',
        'canvas_id',
        'comment_thread_id',
        'type',
        'status',
        'target_url',
        'payload',
        'result',
        'error_code',
        'safe_message',
        'retryable',
        'attempts',
        'available_at',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'result' => 'array',
            'retryable' => 'boolean',
            'attempts' => 'integer',
            'available_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (RenderJob $renderJob): void {
            $renderJob->public_id ??= (string) Str::ulid();
            $renderJob->type ??= self::TYPE_THUMBNAIL;
            $renderJob->status ??= self::STATUS_QUEUED;
            $renderJob->payload ??= [];
            $renderJob->retryable ??= true;
            $renderJob->attempts ??= 0;
            $renderJob->available_at ??= now();
        });
    }

    /** @return BelongsTo<Workspace, RenderJob> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return BelongsTo<Canvas, RenderJob> */
    public function canvas(): BelongsTo
    {
        return $this->belongsTo(Canvas::class);
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [
            self::STATUS_SUCCEEDED,
            self::STATUS_FAILED,
            self::STATUS_CANCELLED,
        ], true);
    }

    /** @param  Builder<RenderJob>  $query */
    public function scopeReadyToRun(Builder $query): Builder
    {
        return $query
            ->where('status', self::STATUS_QUEUED)
            ->where('available_at', '<=', now());
    }

    public function commentThread(): BelongsTo
    {
        return $this->belongsTo(CommentThread::class);
    }
}
