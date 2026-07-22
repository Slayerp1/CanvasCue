<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CanvasUserNotification extends Model
{
    protected $table = 'canvas_user_notifications';

    protected $fillable = [
        'canvas_id',
        'user_id',
        'notification_preference',
    ];

    /** @return BelongsTo<Canvas, CanvasUserNotification> */
    public function canvas(): BelongsTo
    {
        return $this->belongsTo(Canvas::class);
    }

    /** @return BelongsTo<User, CanvasUserNotification> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
