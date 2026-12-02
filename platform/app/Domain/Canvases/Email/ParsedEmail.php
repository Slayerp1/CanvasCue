<?php

namespace App\Domain\Canvases\Email;

use Carbon\CarbonImmutable;

/** What an email canvas keeps from an .eml file. Recipients are deliberately absent (ADR-010). */
final class ParsedEmail
{
    /**
     * @param  array<string, array{mime: string, data: string}>  $inlineImages  by Content-ID
     */
    public function __construct(
        public readonly string $subject,
        public readonly ?string $fromName,
        public readonly ?string $fromAddress,
        public readonly ?CarbonImmutable $date,
        public readonly ?string $html,
        public readonly ?string $text,
        public readonly array $inlineImages,
    ) {}
}
