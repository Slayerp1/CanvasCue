<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Canvases\Services\QuotaService;
use App\Models\Canvas;
use Illuminate\Support\Facades\DB;

class DeleteCanvas
{
    public function __construct(
        private readonly QuotaService $quotaService
    ) {}

    public function handle(Canvas $canvas): bool
    {
        return DB::transaction(function () use ($canvas) {
            $deleted = $canvas->delete();

            if ($deleted) {
                $this->quotaService->releaseCanvas($canvas->workspace);
            }

            return $deleted;
        });
    }
}
