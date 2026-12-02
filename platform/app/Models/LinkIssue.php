<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LinkIssue extends Model
{
    use HasUlids;

    protected $fillable = ['link_scan_id', 'canvas_id', 'page_path', 'url', 'text', 'selector', 'status_code', 'error', 'comment_thread_id', 'fixed_at'];

    protected function casts(): array
    {
        return ['fixed_at' => 'datetime'];
    }

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function scan(): BelongsTo
    {
        return $this->belongsTo(LinkScan::class, 'link_scan_id');
    }

    public function canvas(): BelongsTo
    {
        return $this->belongsTo(Canvas::class);
    }
}
