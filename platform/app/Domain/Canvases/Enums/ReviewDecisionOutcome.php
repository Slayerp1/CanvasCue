<?php

namespace App\Domain\Canvases\Enums;

enum ReviewDecisionOutcome: string
{
    case Approved = 'approved';
    case ChangesRequested = 'changes_requested';
}
