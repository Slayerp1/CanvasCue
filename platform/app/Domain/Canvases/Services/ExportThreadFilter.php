<?php

namespace App\Domain\Canvases\Services;

use App\Models\CommentThread;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Which comments an export contains: everything, some statuses, or the threads selected in the
 * sidebar. Thread ids are matched inside the canvas being exported only.
 */
final class ExportThreadFilter
{
    public const MAX_THREADS = 200;

    /**
     * @param  list<string>  $statuses
     * @param  list<string>  $threadIds  public ids
     */
    public function __construct(
        public readonly array $statuses = [],
        public readonly array $threadIds = [],
    ) {}

    public static function fromRequest(Request $request): self
    {
        $statuses = self::list($request->query('status'));
        $threads = self::list($request->query('threads'));

        $unknown = array_diff($statuses, CommentThread::STATUSES);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['status' => 'Unknown comment status: '.implode(', ', $unknown).'.']);
        }
        if (count($threads) > self::MAX_THREADS) {
            throw ValidationException::withMessages(['threads' => 'Export at most '.self::MAX_THREADS.' selected comments at a time.']);
        }

        return new self($statuses, $threads);
    }

    /** @param  HasMany<CommentThread, *>|Builder<CommentThread>  $query */
    public function apply($query)
    {
        return $query
            ->when($this->statuses !== [], fn ($q) => $q->whereIn('status', $this->statuses))
            ->when($this->threadIds !== [], fn ($q) => $q->whereIn('public_id', $this->threadIds));
    }

    /** Short filename suffix, e.g. "resolved" or "selected". */
    public function suffix(): string
    {
        return match (true) {
            $this->threadIds !== [] => 'selected',
            $this->statuses !== [] => implode('-', $this->statuses),
            default => 'all',
        };
    }

    /** @return list<string> */
    private static function list(mixed $value): array
    {
        $items = is_array($value) ? $value : explode(',', (string) $value);

        return array_values(array_unique(array_filter(array_map(fn ($item) => trim((string) $item), $items), fn ($item) => $item !== '')));
    }
}
