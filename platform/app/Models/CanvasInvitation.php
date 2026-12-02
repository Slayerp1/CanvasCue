<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CanvasInvitation extends Model
{
    protected $fillable = [
        'public_id',
        'canvas_id',
        'email',
        'token_hash',
        'reminder_token_hash',
        'message',
        'invited_by_user_id',
        'expires_at',
        'accepted_at',
        'revoked_at',
    ];

    /** Token hashes never leave the server. */
    protected $hidden = ['token_hash', 'reminder_token_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CanvasInvitation $model): void {
            $model->public_id ??= (string) Str::ulid();
        });
    }

    /** @return BelongsTo<Canvas, CanvasInvitation> */
    public function canvas(): BelongsTo
    {
        return $this->belongsTo(Canvas::class);
    }

    /** @return BelongsTo<User, CanvasInvitation> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_user_id');
    }
}
