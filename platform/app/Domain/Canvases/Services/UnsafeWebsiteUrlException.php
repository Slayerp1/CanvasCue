<?php

namespace App\Domain\Canvases\Services;

use InvalidArgumentException;

class UnsafeWebsiteUrlException extends InvalidArgumentException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct("Unsafe website URL: {$reason}");
    }

    /** Message people see when an address can't be reviewed. */
    public function userMessage(): string
    {
        return match ($this->reason) {
            'empty_url' => 'Enter a website URL.',
            'invalid_url' => 'Enter a valid absolute website URL.',
            'unsupported_scheme' => 'Only HTTP and HTTPS website URLs are supported.',
            'credentials_not_allowed' => 'Website URLs cannot contain usernames or passwords.',
            'unsupported_port' => 'Only standard HTTP and HTTPS ports are supported.',
            'host_not_resolved' => 'The website host could not be resolved.',
            'blocked_ip_range' => 'This website resolves to a private or reserved network address.',
            default => 'This website URL is not safe to review.',
        };
    }
}
