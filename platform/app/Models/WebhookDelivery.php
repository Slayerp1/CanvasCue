<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One webhook delivery. Only metadata is stored, never the payload (it can contain comment text). */
class WebhookDelivery extends Model
{
    use HasUlids;

    protected $fillable = ['webhook_id', 'event', 'status', 'response_status', 'error', 'attempts', 'duration_ms', 'delivered_at'];

    protected function casts(): array
    {
        return ['delivered_at' => 'datetime'];
    }

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function webhook(): BelongsTo
    {
        return $this->belongsTo(Webhook::class);
    }
}
