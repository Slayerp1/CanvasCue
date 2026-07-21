<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UsageCounter extends Model
{
    protected $fillable = ['workspace_id', 'canvas_count', 'canvas_limit'];

    protected function casts(): array
    {
        return ['canvas_count' => 'integer', 'canvas_limit' => 'integer'];
    }

    /** @return BelongsTo<Workspace, UsageCounter> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
