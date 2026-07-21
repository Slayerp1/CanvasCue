<?php

namespace App\Domain\Canvases\Services;

readonly class DirectIframeCompatibilityResult
{
    private function __construct(
        public string $state,
        public bool $canAttempt,
        public string $reason,
        public string $safeMessage,
    ) {}

    public static function candidate(string $safeMessage): self
    {
        return new self(
            state: 'candidate',
            canAttempt: true,
            reason: 'headers_allow_direct_iframe_candidate',
            safeMessage: $safeMessage,
        );
    }

    public static function blocked(string $reason, string $safeMessage): self
    {
        return new self(
            state: 'blocked',
            canAttempt: false,
            reason: $reason,
            safeMessage: $safeMessage,
        );
    }

    /** @return array{state: string, canAttempt: bool, reason: string, safeMessage: string} */
    public function toArray(): array
    {
        return [
            'state' => $this->state,
            'canAttempt' => $this->canAttempt,
            'reason' => $this->reason,
            'safeMessage' => $this->safeMessage,
        ];
    }
}
