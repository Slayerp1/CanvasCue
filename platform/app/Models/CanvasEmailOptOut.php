<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CanvasEmailOptOut extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['canvas_id', 'email_hash'];

    public function canvas(): BelongsTo
    {
        return $this->belongsTo(Canvas::class);
    }
}
