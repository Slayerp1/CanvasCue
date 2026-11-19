<?php

namespace App\Domain\Notifications\Enums;

enum EmailDeliveryMode: string
{
    case Immediate = 'immediate';
    case Digest = 'digest';
    case Muted = 'muted';
}
