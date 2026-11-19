<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CanvasView extends Model
{
    protected $fillable = ['canvas_id', 'user_id', 'guest_identity_id', 'last_viewed_at', 'view_count'];

    protected function casts(): array
    {
        return ['last_viewed_at' => 'datetime', 'view_count' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function guestIdentity(): BelongsTo
    {
        return $this->belongsTo(GuestIdentity::class);
    }
}
