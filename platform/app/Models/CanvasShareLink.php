<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CanvasShareLink extends Model
{
    protected $fillable = [
        'public_id',
        'canvas_id',
        'token_hash',
        'short_code_hash',
        'created_by_user_id',
        'expires_at',
        'revoked_at',
        'last_used_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CanvasShareLink $model): void {
            $model->public_id ??= (string) Str::ulid();
        });
    }

    /** @return BelongsTo<Canvas, CanvasShareLink> */
    public function canvas(): BelongsTo
    {
        return $this->belongsTo(Canvas::class);
    }

    /** @return BelongsTo<User, CanvasShareLink> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
