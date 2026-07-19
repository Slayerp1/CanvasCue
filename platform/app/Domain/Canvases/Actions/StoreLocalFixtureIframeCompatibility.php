<?php

namespace App\Domain\Canvases\Actions;

use App\Models\Canvas;

class StoreLocalFixtureIframeCompatibility
{
    public function __construct(
        private readonly StoreDirectIframeCompatibility $storeDirectIframeCompatibility,
    ) {}

    public function handle(Canvas $canvas, string $appOrigin): Canvas
    {
        return $this->storeDirectIframeCompatibility->handle($canvas, $appOrigin, localFixtureOnly: true);
    }
}
